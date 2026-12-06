<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

use function bin2hex;
use function random_bytes;
use function random_int;
use function sprintf;

/**
 * Интеграция с amoCRM / Битрикс24 (этап P2): webhook сделки выиграна
 * создаёт плановый платёж, журнал событий и настройки провайдеров.
 *
 * Настройки CRM — глобальное состояние, поэтому каждый тест сам включает
 * нужного провайдера и в `_after` выключает его, чистит секрет и созданные
 * платежи/контрагентов. Настройки `defaultDueDays`/`handleStageChanged`
 * сбрасываются в дефолт.
 */
final class CrmCest
{
    /** @var list<int> */
    private array $scheduledPaymentIds = [];

    /** @var list<int> */
    private array $counterpartyIds = [];

    public function _after(ApiTester $I): void
    {
        foreach (['amocrm', 'bitrix24'] as $provider) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendPATCH('/crm/settings', [
                'provider' => $provider,
                'enabled' => false,
                'webhookSecret' => '',
            ]);
        }

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/crm/settings', [
            'defaultDueDays' => 0,
            'defaultWalletId' => null,
            'handleStageChanged' => false,
            'managersSeeOnlyOwnDeals' => false,
        ]);

        foreach ($this->scheduledPaymentIds as $id) {
            $I->sendDELETE('/scheduled-payments/' . $id);
        }
        $this->scheduledPaymentIds = [];

        foreach ($this->counterpartyIds as $id) {
            $I->sendDELETE('/counterparties/' . $id);
        }
        $this->counterpartyIds = [];
    }

    public function webhookUnknownProviderReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/webhook/monday/' . bin2hex(random_bytes(6)), ['event' => 'deal_won']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function webhookWrongSecretRejected(ApiTester $I): void
    {
        $this->enableProvider($I, 'amocrm', bin2hex(random_bytes(8)));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/webhook/amocrm/wrong-secret', ['event' => 'deal_won']);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function webhookDisabledProviderForbidden(ApiTester $I): void
    {
        $secret = bin2hex(random_bytes(8));
        // Секрет задан, но провайдер выключен.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/crm/settings', [
            'provider' => 'amocrm',
            'enabled' => false,
            'webhookSecret' => $secret,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/webhook/amocrm/' . $secret, [
            'event' => 'deal_won',
            'deal' => ['id' => $this->dealId(), 'amount' => 1000],
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function webhookWrongSignatureRejected(ApiTester $I): void
    {
        $secret = bin2hex(random_bytes(8));
        $this->enableProvider($I, 'amocrm', $secret);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('X-Signature', 'deadbeef');
        $I->sendPOST('/crm/webhook/amocrm/' . $secret, [
            'event' => 'deal_won',
            'deal' => ['id' => $this->dealId(), 'amount' => 1000],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->deleteHeader('X-Signature');
    }

    public function webhookInvalidPayloadRejected(ApiTester $I): void
    {
        $secret = bin2hex(random_bytes(8));
        $this->enableProvider($I, 'amocrm', $secret);

        // deal_won без суммы — провайдер отклоняет payload (422).
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/webhook/amocrm/' . $secret, [
            'event' => 'deal_won',
            'deal' => ['id' => $this->dealId()],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function dealWonCreatesScheduledPayment(ApiTester $I): void
    {
        $secret = $this->enableProvider($I, 'amocrm', bin2hex(random_bytes(8)));
        $dealId = $this->dealId();
        $inn = $this->inn();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/webhook/amocrm/' . $secret, [
            'event' => 'deal_won',
            'deal' => [
                'id' => $dealId,
                'name' => 'Поставка ромашек',
                'amount' => '1 000,00',
                'currency' => 'RUB',
                'closes_at' => '2026-10-20',
            ],
            'counterparty' => ['name' => 'ООО Ромашка CRM ' . bin2hex(random_bytes(3)), 'inn' => $inn],
        ]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $I->seeResponseContainsJson([
            'data' => ['accepted' => true, 'duplicate' => false, 'status' => 'processed'],
        ]);

        $paymentId = (int) $I->grabDataFromResponseByJsonPath('$.data.scheduledPaymentId')[0];
        $counterpartyId = (int) $I->grabDataFromResponseByJsonPath('$.data.counterpartyId')[0];
        $I->assertGreaterThan(0, $paymentId);
        $I->assertGreaterThan(0, $counterpartyId);
        $this->scheduledPaymentIds[] = $paymentId;
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendGET('/scheduled-payments/' . $paymentId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'amount' => 100000,
                'direction' => 'in',
                'status' => 'planned',
                'counterpartyId' => $counterpartyId,
                'dueDate' => '2026-10-20',
            ],
        ]);
    }

    public function duplicateDealWonIsIdempotent(ApiTester $I): void
    {
        $secret = $this->enableProvider($I, 'amocrm', bin2hex(random_bytes(8)));
        $dealId = $this->dealId();
        $payload = [
            'event' => 'deal_won',
            'deal' => ['id' => $dealId, 'amount' => 5000, 'closes_at' => '2026-10-20'],
            'counterparty' => ['name' => 'ООО Дубль ' . bin2hex(random_bytes(3)), 'inn' => $this->inn()],
        ];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/webhook/amocrm/' . $secret, $payload);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $firstPayment = (int) $I->grabDataFromResponseByJsonPath('$.data.scheduledPaymentId')[0];
        $this->scheduledPaymentIds[] = $firstPayment;
        $this->counterpartyIds[] = (int) $I->grabDataFromResponseByJsonPath('$.data.counterpartyId')[0];

        // Повторная доставка того же события не создаёт второй платёж.
        $I->sendPOST('/crm/webhook/amocrm/' . $secret, $payload);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $I->seeResponseContainsJson([
            'data' => ['duplicate' => true],
        ]);
        $duplicatePayment = (int) $I->grabDataFromResponseByJsonPath('$.data.scheduledPaymentId')[0];
        $I->assertSame($firstPayment, $duplicatePayment);
    }

    public function dealLostCancelsScheduledPayment(ApiTester $I): void
    {
        $secret = $this->enableProvider($I, 'amocrm', bin2hex(random_bytes(8)));
        $dealId = $this->dealId();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/webhook/amocrm/' . $secret, [
            'event' => 'deal_won',
            'deal' => ['id' => $dealId, 'amount' => 7000, 'closes_at' => '2026-10-20'],
            'counterparty' => ['name' => 'ООО Отказ ' . bin2hex(random_bytes(3)), 'inn' => $this->inn()],
        ]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $paymentId = (int) $I->grabDataFromResponseByJsonPath('$.data.scheduledPaymentId')[0];
        $this->scheduledPaymentIds[] = $paymentId;
        $this->counterpartyIds[] = (int) $I->grabDataFromResponseByJsonPath('$.data.counterpartyId')[0];

        $I->sendPOST('/crm/webhook/amocrm/' . $secret, [
            'event' => 'deal_lost',
            'deal' => ['id' => $dealId],
        ]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $I->seeResponseContainsJson(['data' => ['status' => 'processed']]);

        $I->sendGET('/scheduled-payments/' . $paymentId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'cancelled']]);
    }

    public function bitrixWonDealCreatesScheduledPayment(ApiTester $I): void
    {
        $secret = $this->enableProvider($I, 'bitrix24', bin2hex(random_bytes(8)));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/webhook/bitrix24/' . $secret, [
            'event' => 'ONCRMDEALUPDATE',
            'data' => [
                'FIELDS' => [
                    'ID' => $this->dealId(),
                    'STATUS_ID' => 'WON',
                    'OPPORTUNITY' => 2500,
                    'CURRENCY_ID' => 'RUB',
                    'CLOSEDATE' => '2026-11-01',
                    'TITLE' => 'Годовой контракт',
                    'COMPANY_TITLE' => 'АО СтройМатериалы ' . bin2hex(random_bytes(3)),
                ],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $I->seeResponseContainsJson(['data' => ['status' => 'processed']]);

        $paymentId = (int) $I->grabDataFromResponseByJsonPath('$.data.scheduledPaymentId')[0];
        $this->scheduledPaymentIds[] = $paymentId;
        $this->counterpartyIds[] = (int) $I->grabDataFromResponseByJsonPath('$.data.counterpartyId')[0];

        $I->sendGET('/scheduled-payments/' . $paymentId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['amount' => 250000, 'status' => 'planned']]);
    }

    public function stageChangedSkippedWhenTrackingDisabled(ApiTester $I): void
    {
        $secret = $this->enableProvider($I, 'amocrm', bin2hex(random_bytes(8)));

        // handleStageChanged по умолчанию выключен.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/webhook/amocrm/' . $secret, [
            'event' => 'deal_stage_changed',
            'deal' => ['id' => $this->dealId(), 'amount' => 1000],
        ]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $I->seeResponseContainsJson(['data' => ['status' => 'skipped']]);
    }

    public function settingsCanBeUpdated(ApiTester $I): void
    {
        $secret = bin2hex(random_bytes(8));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/crm/settings', [
            'provider' => 'amocrm',
            'enabled' => true,
            'webhookSecret' => $secret,
            'defaultDueDays' => 14,
            'handleStageChanged' => true,
            'managersSeeOnlyOwnDeals' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'defaultDueDays' => 14,
                'handleStageChanged' => true,
                'managersSeeOnlyOwnDeals' => true,
            ],
        ]);
        $state = $I->grabDataFromResponseByJsonPath('$.data.providers')[0];
        $amo = null;
        foreach ($state as $provider) {
            if ($provider['code'] === 'amocrm') {
                $amo = $provider;
            }
        }
        $I->assertNotNull($amo);
        $I->assertTrue($amo['enabled']);
        $I->assertTrue($amo['webhookConfigured']);
    }

    public function settingsValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/crm/settings', ['provider' => 'unknown-crm', 'enabled' => true]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/crm/settings', ['defaultDueDays' => 99999]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function providersListing(ApiTester $I): void
    {
        $I->sendGET('/crm/providers');
        $I->seeResponseCodeIs(HttpCode::OK);

        $providers = $I->grabDataFromResponseByJsonPath('$.data.providers')[0];
        $codes = [];
        foreach ($providers as $provider) {
            $codes[] = $provider['code'];
        }
        $I->assertContains('amocrm', $codes);
        $I->assertContains('bitrix24', $codes);
    }

    public function webhookUrlReturnsPath(ApiTester $I): void
    {
        $I->sendGET('/crm/webhook-url/amocrm');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['provider' => 'amocrm', 'path' => '/crm/webhook/amocrm/{secret}']]);

        $I->sendGET('/crm/webhook-url/unknown');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function eventJournalListsEvents(ApiTester $I): void
    {
        $secret = $this->enableProvider($I, 'amocrm', bin2hex(random_bytes(8)));
        $dealId = $this->dealId();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/webhook/amocrm/' . $secret, [
            'event' => 'deal_won',
            'deal' => ['id' => $dealId, 'amount' => 3000, 'closes_at' => '2026-10-20'],
            'counterparty' => ['name' => 'ООО Журнал ' . bin2hex(random_bytes(3)), 'inn' => $this->inn()],
        ]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $this->scheduledPaymentIds[] = (int) $I->grabDataFromResponseByJsonPath('$.data.scheduledPaymentId')[0];
        $this->counterpartyIds[] = (int) $I->grabDataFromResponseByJsonPath('$.data.counterpartyId')[0];

        $I->sendGET('/crm/events', ['provider' => 'amocrm', 'status' => 'processed', 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $found = false;
        foreach ($items as $item) {
            if ($item['externalId'] === $dealId && $item['eventType'] === 'deal_won') {
                $found = true;
                $I->assertSame('processed', $item['status']);
                $I->assertSame(300000, $item['amount']);
                $I->assertSame('RUB', $item['currency']);
            }
        }
        $I->assertTrue($found, 'CRM event must appear in the journal');
    }

    public function counterpartyCrmEvents(ApiTester $I): void
    {
        $secret = $this->enableProvider($I, 'amocrm', bin2hex(random_bytes(8)));
        $dealId = $this->dealId();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/webhook/amocrm/' . $secret, [
            'event' => 'deal_won',
            'deal' => ['id' => $dealId, 'amount' => 1000, 'closes_at' => '2026-10-20'],
            'counterparty' => ['name' => 'ООО Контрагент CRM ' . bin2hex(random_bytes(3)), 'inn' => $this->inn()],
        ]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $paymentId = (int) $I->grabDataFromResponseByJsonPath('$.data.scheduledPaymentId')[0];
        $counterpartyId = (int) $I->grabDataFromResponseByJsonPath('$.data.counterpartyId')[0];
        $this->scheduledPaymentIds[] = $paymentId;
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendGET('/counterparties/' . $counterpartyId . '/crm-events');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'total' => 1,
                'items' => [
                    ['externalId' => $dealId, 'eventType' => 'deal_won', 'counterpartyId' => $counterpartyId],
                ],
            ],
        ]);

        $I->sendGET('/counterparties/99999999/crm-events');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function adminEndpointsForbiddenForManager(ApiTester $I): void
    {
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);

        $I->sendGET('/crm/events');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendGET('/crm/providers');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Возвращаем admin-токен, чтобы `_after` смог почистить настройки.
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
    }

    /**
     * Включить провайдера и вернуть секрет webhook'а.
     */
    private function enableProvider(ApiTester $I, string $provider, string $secret): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/crm/settings', [
            'provider' => $provider,
            'enabled' => true,
            'webhookSecret' => $secret,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return $secret;
    }

    private function dealId(): string
    {
        return 'deal-' . bin2hex(random_bytes(6));
    }

    private function inn(): string
    {
        // Префикс 99 — чтобы не столкнуться с ИНН сид-контрагентов (77…/78…).
        return sprintf('99%08d', random_int(0, 99_999_999));
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}
