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
use PHPUnit\Framework\Assert;

use function array_unique;
use function bin2hex;
use function ctype_digit;
use function dirname;
use function escapeshellarg;
use function exec;
use function is_array;
use function is_int;
use function is_string;
use function random_bytes;

/**
 * Передача согласованных заявок в банк (P3): каналы file_1c/webhook, отзыв,
 * статус, экспорт файла «Клиент-Банк», webhook банка (дедуп/секрет/переходы).
 *
 * Секрет webhook'а генерируется консольной командой `bank:webhook:secret`
 * с фиксированным значением — тест детерминирован. Утверждения идут по своим
 * id через JSONPath, а не по суммарным спискам (общая БД).
 */
final readonly class PaymentExecutionCest
{
    private const WEBHOOK_SECRET = 'finik-p3-webhook-secret';

    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $this->clearApprovalRoutes($I);
        $this->setWebhookSecret($I, 'modulbank', self::WEBHOOK_SECRET);
    }

    public function submitViaFile1cCreatesExport(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'file_1c']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'paymentRequestId' => $requestId,
                'channel' => 'file_1c',
                'status' => 'sent',
            ],
        ]);
        $submissionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $exportId = $I->grabDataFromResponseByJsonPath('$.data.exportId')[0];
        Assert::assertNotNull($exportId, 'file_1c должен создать PaymentExport');

        // Файл скачивается и содержит маркер Клиент-Банка.
        $I->sendGET('/payment-exports/' . (int) $exportId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContains('1CClientBankExchange');

        // Статус заявки виден через bank/status.
        $I->sendGET("/payment-requests/{$requestId}/bank/status");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $submissionId, 'status' => 'sent']]);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function submitViaWebhookCreatesPendingSignature(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'paymentRequestId' => $requestId,
                'channel' => 'webhook',
                'status' => 'pending_signature',
            ],
        ]);
        $externalId = (string) $I->grabDataFromResponseByJsonPath('$.data.externalId')[0];
        Assert::assertStringStartsWith('FINIK-', $externalId, 'webhook-канал должен дать платёжную ссылку');

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function submitNonApprovedReturnsConflict(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I, approve: false);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function submitTwiceReturnsConflict(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function submitUnknownRequestReturnsNotFound(ApiTester $I): void
    {
        $I->sendPOST('/payment-requests/99999999/bank/submit', ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function submitInvalidChannelReturnsUnprocessable(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'no-such-channel']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function submitMissingRecipientDetailsReturnsUnprocessable(ApiTester $I): void
    {
        // Контрагент без банковских реквизитов.
        $I->sendPOST('/counterparties', ['name' => 'Без реквизитов ' . $this->suffix()]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $legalEntityId = $this->createLegalEntity($I, 'Юрлицо P3-recipient ' . $this->suffix());
        $walletId = $this->createWallet($I, 'Кошелёк P3-recipient ' . $this->suffix(), $legalEntityId);
        $requestId = $this->createPaymentRequest($I, $walletId, $counterpartyId);
        $this->approveRequest($I, $requestId);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function submitMissingPayerDetailsReturnsUnprocessable(ApiTester $I): void
    {
        // Юрлицо без банковских реквизитов.
        $legalEntityId = $this->createLegalEntity($I, 'Юрлицо P3-payer ' . $this->suffix(), withBank: false);
        $counterpartyId = $this->createCounterparty($I, 'Контрагент P3-payer ' . $this->suffix());
        $walletId = $this->createWallet($I, 'Кошелёк P3-payer ' . $this->suffix(), $legalEntityId);
        $requestId = $this->createPaymentRequest($I, $walletId, $counterpartyId);
        $this->approveRequest($I, $requestId);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function unsubmitWithdrawableReturnsRejected(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/payment-requests/{$requestId}/bank/unsubmit");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'rejected']]);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function unsubmitFinalReturnsConflict(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $externalId = (string) $I->grabDataFromResponseByJsonPath('$.data.externalId')[0];

        // Банк подписывает платёж — статус signed (терминальный для отзыва).
        $this->postWebhook($I, 'modulbank', self::WEBHOOK_SECRET, [
            'externalId' => $externalId,
            'status' => 'signed',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['accepted' => true, 'status' => 'signed']]);

        $I->sendPOST("/payment-requests/{$requestId}/bank/unsubmit");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function unsubmitNotSubmittedReturnsConflict(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendPOST("/payment-requests/{$requestId}/bank/unsubmit");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function bankStatusReturnsNullBeforeSubmit(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendGET("/payment-requests/{$requestId}/bank/status");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => null]);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function indexFiltersByChannelAndStatus(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/payment-submissions?paymentRequestId=' . $requestId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    ['paymentRequestId' => $requestId, 'channel' => 'webhook', 'status' => 'pending_signature'],
                ],
            ],
        ]);

        $I->sendGET('/payment-submissions?channel=file_1c&paymentRequestId=' . $requestId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $count = (int) $I->grabDataFromResponseByJsonPath('$.data.total')[0];
        Assert::assertSame(0, $count, 'Фильтр по каналу file_1c не должен найти webhook-передачу');

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function webhookUpdatesStatusWithValidSecret(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $externalId = (string) $I->grabDataFromResponseByJsonPath('$.data.externalId')[0];

        // pending_signature → sent.
        $this->postWebhook($I, 'modulbank', self::WEBHOOK_SECRET, [
            'externalId' => $externalId,
            'status' => 'sent',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['accepted' => true, 'status' => 'sent']]);

        // Статус подтверждается bank/status.
        $I->sendGET("/payment-requests/{$requestId}/bank/status");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'sent']]);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function webhookInvalidSecretReturnsAcceptedFalse(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $externalId = (string) $I->grabDataFromResponseByJsonPath('$.data.externalId')[0];

        $this->postWebhook($I, 'modulbank', 'wrong-secret', [
            'externalId' => $externalId,
            'status' => 'signed',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['accepted' => false]]);

        // Статус не изменился.
        $I->sendGET("/payment-requests/{$requestId}/bank/status");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'pending_signature']]);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function webhookUnknownPaymentReturnsAcceptedFalse(ApiTester $I): void
    {
        $this->postWebhook($I, 'modulbank', self::WEBHOOK_SECRET, [
            'externalId' => 'FINIK-NO-SUCH-PAYMENT',
            'status' => 'signed',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['accepted' => false]]);
    }

    public function webhookInvalidTransitionReturnsAcceptedFalse(ApiTester $I): void
    {
        [$requestId, $walletId, $counterpartyId, $legalEntityId] = $this->createReadyRequest($I);

        $I->sendPOST("/payment-requests/{$requestId}/bank/submit", ['channel' => 'webhook']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $externalId = (string) $I->grabDataFromResponseByJsonPath('$.data.externalId')[0];

        // pending_signature → sent.
        $this->postWebhook($I, 'modulbank', self::WEBHOOK_SECRET, [
            'externalId' => $externalId,
            'status' => 'sent',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['accepted' => true]]);

        // sent → pending_signature (назад) нельзя.
        $this->postWebhook($I, 'modulbank', self::WEBHOOK_SECRET, [
            'externalId' => $externalId,
            'status' => 'pending_signature',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['accepted' => false]]);

        $this->cleanup($I, $walletId, $counterpartyId, $legalEntityId);
    }

    public function webhookInvalidBodyReturns400(ApiTester $I): void
    {
        $I->sendPOST('/bank/webhook/modulbank/' . self::WEBHOOK_SECRET, ['status' => 'signed']);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);

        $I->sendPOST('/bank/webhook/modulbank/' . self::WEBHOOK_SECRET, ['externalId' => 'x']);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
    }

    public function webhookUnknownProviderReturnsAcceptedFalse(ApiTester $I): void
    {
        // Секрет для провайдера не задан → accepted:false (контроллер не проверяет провайдера отдельно).
        $this->postWebhook($I, 'no-such-provider', self::WEBHOOK_SECRET, [
            'externalId' => 'FINIK-NO-SUCH-PAYMENT',
            'status' => 'signed',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['accepted' => false]]);
    }

    // ------------------------------------------------------------------
    // Хелперы
    // ------------------------------------------------------------------

    /**
     * @return array{0: int, 1: int, 2: int, 3: int} [requestId, walletId, counterpartyId, legalEntityId]
     */
    private function createReadyRequest(ApiTester $I, bool $approve = true): array
    {
        $suffix = $this->suffix();
        $legalEntityId = $this->createLegalEntity($I, 'Юрлицо P3 ' . $suffix);
        $counterpartyId = $this->createCounterparty($I, 'Контрагент P3 ' . $suffix);
        $walletId = $this->createWallet($I, 'Кошелёк P3 ' . $suffix, $legalEntityId);
        $requestId = $this->createPaymentRequest($I, $walletId, $counterpartyId);

        if ($approve) {
            $this->approveRequest($I, $requestId);
        }

        return [$requestId, $walletId, $counterpartyId, $legalEntityId];
    }

    private function createLegalEntity(ApiTester $I, string $name, bool $withBank = true): int
    {
        $body = ['name' => $name];
        if ($withBank) {
            $body['bankAccount'] = '40702810500000012345';
            $body['bankBik'] = '044525225';
            $body['bankName'] = 'АО «Росбанк»';
        }

        $I->sendPOST('/legal-entities', $body);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createCounterparty(ApiTester $I, string $name): int
    {
        $I->sendPOST('/counterparties', [
            'name' => $name,
            'accountNumber' => '40703810900000098765',
            'bankName' => 'ПАО «Сбербанк»',
            'bik' => '044525225',
            'correspondentAccount' => '30101810400000000225',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createWallet(ApiTester $I, string $name, int $legalEntityId): int
    {
        $I->sendPOST('/wallets', [
            'name' => $name,
            'currency' => 'RUB',
            'legalEntityId' => $legalEntityId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createPaymentRequest(ApiTester $I, int $walletId, int $counterpartyId): int
    {
        $I->sendPOST('/payment-requests', [
            'amount' => 150000,
            'currency' => 'RUB',
            'dueDate' => '2031-10-10',
            'walletId' => $walletId,
            'counterpartyId' => $counterpartyId,
            'description' => 'Оплата по заявке P3',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function approveRequest(ApiTester $I, int $requestId): void
    {
        // Без маршрутов согласования submit авто-поднимает заявку до approved.
        $I->sendPOST("/payment-requests/{$requestId}/submit");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved']]);
    }

    /**
     * @param array<string, string> $body
     */
    private function postWebhook(ApiTester $I, string $provider, string $secret, array $body): void
    {
        $I->sendPOST("/bank/webhook/{$provider}/{$secret}", $body);
    }

    private function setWebhookSecret(ApiTester $I, string $provider, string $secret): void
    {
        $binary = dirname(__DIR__, 2) . '/yii';
        $command = 'bank:webhook:secret ' . $provider . ' --secret=' . $secret;
        exec('php ' . escapeshellarg($binary) . ' ' . $command . ' 2>&1', $output);
    }

    private function clearApprovalRoutes(ApiTester $I): void
    {
        $I->sendGET('/approval-routes?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);

        $ids = [];
        $matches = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        foreach ((array) $matches as $match) {
            if (is_int($match) || (is_string($match) && ctype_digit($match))) {
                $ids[] = (int) $match;
            } elseif (is_array($match)) {
                foreach ($match as $id) {
                    if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                        $ids[] = (int) $id;
                    }
                }
            }
        }

        foreach (array_unique($ids) as $id) {
            $I->sendDELETE("/approval-routes/{$id}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    private function cleanup(ApiTester $I, int $walletId, int $counterpartyId, int $legalEntityId): void
    {
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/counterparties/{$counterpartyId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/legal-entities/{$legalEntityId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function suffix(): string
    {
        return bin2hex(random_bytes(4));
    }
}
