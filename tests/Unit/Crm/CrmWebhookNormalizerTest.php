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

namespace App\Tests\Unit\Crm;

use App\Module\Crm\Domain\Enum\CrmEventType;
use App\Module\Crm\Domain\Enum\CrmProvider;
use App\Module\Crm\Domain\Exception\CrmInvalidWebhookException;
use App\Module\Crm\Infrastructure\Provider\AmoCrmProvider;
use App\Module\CrmBitrix24\Infrastructure\Provider\Bitrix24Provider;
use Codeception\Test\Unit;
use HttpSoft\Message\ServerRequest;

use function hash_hmac;

final class CrmWebhookNormalizerTest extends Unit
{
    public function testVerifySignatureAcceptsValidHmac(): void
    {
        $provider = new AmoCrmProvider();
        $body = '{"event":"deal_won"}';
        $request = new ServerRequest(headers: ['X-Signature' => hash_hmac('sha256', $body, 'top-secret')]);

        $this->assertTrue($provider->verifySignature($request, $body, 'top-secret'));
    }

    public function testVerifySignatureRejectsWrongHmac(): void
    {
        $provider = new AmoCrmProvider();
        $body = '{"event":"deal_won"}';
        $request = new ServerRequest(headers: ['X-Signature' => hash_hmac('sha256', $body, 'other-secret')]);

        $this->assertFalse($provider->verifySignature($request, $body, 'top-secret'));
    }

    public function testVerifySignatureSkipsWhenHeaderAbsent(): void
    {
        $provider = new AmoCrmProvider();

        $this->assertTrue($provider->verifySignature(new ServerRequest(), '{}', 'top-secret'));
    }

    public function testAmoCanonicalPayloadNormalized(): void
    {
        $provider = new AmoCrmProvider();

        $event = $provider->normalizeWebhook([
            'event' => 'deal_won',
            'deal' => [
                'id' => '42',
                'name' => 'Поставка ромашек',
                'amount' => '1 500,50',
                'currency' => 'usd',
                'closes_at' => '2026-10-01',
            ],
            'counterparty' => [
                'name' => 'ООО Ромашка',
                'email' => 'buh@romashka.ru',
                'phone' => '+7 999 000-00-00',
                'inn' => '7701000001',
            ],
        ]);

        $this->assertSame(CrmProvider::AMO_CRM, $event->getProvider());
        $this->assertSame(CrmEventType::DEAL_WON, $event->getType());
        $this->assertSame('42', $event->getExternalId());
        $this->assertSame(150050, $event->getAmount());
        $this->assertSame('USD', $event->getCurrency());
        $this->assertSame('ООО Ромашка', $event->getCounterpartyName());
        $this->assertSame('buh@romashka.ru', $event->getCounterpartyEmail());
        $this->assertSame('+7 999 000-00-00', $event->getCounterpartyPhone());
        $this->assertSame('7701000001', $event->getCounterpartyInn());
        $this->assertSame('Поставка ромашек', $event->getDealName());
        $this->assertSame('2026-10-01', $event->getClosesAt()?->format('Y-m-d'));
    }

    public function testAmoTypeAliasesResolved(): void
    {
        $provider = new AmoCrmProvider();

        foreach (['won', 'lead_won', 'success'] as $alias) {
            $event = $provider->normalizeWebhook([
                'deal' => ['id' => '1'],
                'amount' => 100,
                'event' => $alias,
            ]);
            $this->assertSame(CrmEventType::DEAL_WON, $event->getType());
        }

        foreach (['lost', 'refuse'] as $alias) {
            $event = $provider->normalizeWebhook(['deal' => ['id' => '1'], 'event' => $alias]);
            $this->assertSame(CrmEventType::DEAL_LOST, $event->getType());
        }
    }

    public function testAmoDealWonWithoutAmountThrows(): void
    {
        $provider = new AmoCrmProvider();

        $this->expectException(CrmInvalidWebhookException::class);
        $provider->normalizeWebhook(['event' => 'deal_won', 'deal.id' => '1']);
    }

    public function testAmoMissingEventThrows(): void
    {
        $provider = new AmoCrmProvider();

        $this->expectException(CrmInvalidWebhookException::class);
        $provider->normalizeWebhook(['deal.id' => '1', 'amount' => 100]);
    }

    public function testAmoUnknownEventTypeThrows(): void
    {
        $provider = new AmoCrmProvider();

        $this->expectException(CrmInvalidWebhookException::class);
        $provider->normalizeWebhook(['event' => 'deal_renamed', 'deal.id' => '1']);
    }

    public function testBitrixWonDealNormalized(): void
    {
        $provider = new Bitrix24Provider();

        $event = $provider->normalizeWebhook([
            'event' => 'ONCRMDEALUPDATE',
            'data' => [
                'FIELDS' => [
                    'ID' => '777',
                    'STATUS_ID' => 'WON',
                    'OPPORTUNITY' => 9999.99,
                    'CURRENCY_ID' => 'RUB',
                    'CLOSEDATE' => '2026-11-05',
                    'TITLE' => 'Годовой контракт',
                    'COMPANY_TITLE' => 'АО СтройМатериалы',
                ],
            ],
        ]);

        $this->assertSame(CrmProvider::BITRIX24, $event->getProvider());
        $this->assertSame(CrmEventType::DEAL_WON, $event->getType());
        $this->assertSame('777', $event->getExternalId());
        $this->assertSame(999999, $event->getAmount());
        $this->assertSame('RUB', $event->getCurrency());
        $this->assertSame('АО СтройМатериалы', $event->getCounterpartyName());
        $this->assertSame('Годовой контракт', $event->getDealName());
        $this->assertSame('2026-11-05', $event->getClosesAt()?->format('Y-m-d'));
    }

    public function testBitrixLostStatusResolved(): void
    {
        $provider = new Bitrix24Provider();

        $event = $provider->normalizeWebhook([
            'data' => ['FIELDS' => ['ID' => '5', 'STATUS_ID' => 'LOSE']],
        ]);

        $this->assertSame(CrmEventType::DEAL_LOST, $event->getType());
        $this->assertNull($event->getAmount());
    }

    public function testBitrixOtherStatusIsStageChanged(): void
    {
        $provider = new Bitrix24Provider();

        $event = $provider->normalizeWebhook([
            'data' => ['FIELDS' => ['ID' => '5', 'STATUS_ID' => 'PREPARATION', 'OPPORTUNITY' => 10]],
        ]);

        $this->assertSame(CrmEventType::DEAL_STAGE_CHANGED, $event->getType());
        $this->assertSame(1000, $event->getAmount());
    }

    public function testBitrixWonWithoutAmountThrows(): void
    {
        $provider = new Bitrix24Provider();

        $this->expectException(CrmInvalidWebhookException::class);
        $provider->normalizeWebhook(['data' => ['FIELDS' => ['ID' => '5', 'STATUS_ID' => 'WON']]]);
    }

    public function testBitrixMissingDealIdThrows(): void
    {
        $provider = new Bitrix24Provider();

        $this->expectException(CrmInvalidWebhookException::class);
        $provider->normalizeWebhook(['data' => ['FIELDS' => ['STATUS_ID' => 'WON', 'OPPORTUNITY' => 10]]]);
    }
}
