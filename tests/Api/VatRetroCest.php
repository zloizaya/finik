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
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Assert;

use function array_fill;
use function bin2hex;
use function json_encode;
use function random_bytes;

/**
 * Ретро-разбор НДС: `POST /vat/retro-analyze` (dry-run) и
 * `POST /vat/retro-apply` (точечное применение).
 *
 * Правила по умолчанию глобальны, поэтому тесты работают на СОБСТВЕННЫХ
 * операциях (проверка по конкретному id в suggestions), а правило категории
 * включается точечно через PATCH /settings и сразу снимается.
 */
final class VatRetroCest
{
    /** @var list<int> */
    private array $walletIds = [];

    /** @var list<int> */
    private array $categoryIds = [];

    public function _before(ApiTester $I): void
    {
        // Правила из упавших прогонов не должны влиять на dry-run.
        $I->sendDELETE('/settings/vat.retro_rules');
    }

    public function _after(ApiTester $I): void
    {
        $I->sendDELETE('/settings/vat.retro_rules');

        foreach ($this->walletIds as $id) {
            $this->deleteTransactions($I, $id);
            $I->sendDELETE("/wallets/{$id}");
        }
        $this->walletIds = [];

        foreach ($this->categoryIds as $id) {
            $I->sendDELETE("/categories/{$id}");
        }
        $this->categoryIds = [];
    }

    public function analyzeSuggestsRateFromDescriptionPattern(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I);
        $walletId = $this->createWallet($I);
        // 123456 коп. не кратно 120/118/110/122/105 — сработает только описание.
        $txId = $this->createExpense(
            $I,
            $walletId,
            $categoryId,
            $this->today(),
            123456,
            'Оплата услуг, НДС 20% ' . bin2hex(random_bytes(3)),
        );

        $suggestion = $this->findSuggestion($I, $txId);

        Assert::assertNotNull($suggestion, 'Операция с «НДС 20%» в описании должна получить предложение');
        $I->assertSame('description', $suggestion['matchedRule']);
        $I->assertSame(20, $suggestion['suggestedRate']);
        $I->assertTrue($suggestion['suggestedIncluded']);
        Assert::assertNull($suggestion['currentRate']);
        $I->assertSame(0.9, $suggestion['confidence']);
        $I->assertSame(123456, $suggestion['amount']);
        $I->assertStringContainsString('НДС 20%', $suggestion['reason']);
    }

    public function analyzeKeepsAlreadyCorrectRate(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I);
        $walletId = $this->createWallet($I);
        $txId = $this->createExpense(
            $I,
            $walletId,
            $categoryId,
            $this->today(),
            119000,
            'Консалтинг, НДС 20% ' . bin2hex(random_bytes(3)),
            20,
            true,
        );

        Assert::assertNull(
            $this->findSuggestion($I, $txId),
            'Операция с уже верной ставкой не должна попадать в suggestions',
        );
    }

    public function analyzeUsesCategoryRuleFromSettings(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I);
        $walletId = $this->createWallet($I);
        $txId = $this->createExpense(
            $I,
            $walletId,
            $categoryId,
            $this->today(),
            100000,
            'Оплата по договору, НДС 20% ' . bin2hex(random_bytes(3)),
        );

        // Правило категории важнее описания (приоритет по умолчанию).
        $this->setRetroRules($I, [
            'categoryRules' => [['categoryId' => $categoryId, 'rate' => 0]],
        ]);

        $suggestion = $this->findSuggestion($I, $txId);

        Assert::assertNotNull($suggestion, 'Правило категории из настроек должно сработать');
        $I->assertSame('category', $suggestion['matchedRule']);
        $I->assertSame(0, $suggestion['suggestedRate']);

        $I->sendDELETE('/settings/vat.retro_rules');
    }

    public function applyUpdatesVatRateAndRecalculates(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I);
        $walletId = $this->createWallet($I);
        $txId = $this->createExpense(
            $I,
            $walletId,
            $categoryId,
            $this->today(),
            123456,
            'Услуги, НДС 20% ' . bin2hex(random_bytes(3)),
        );

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat/retro-apply', ['transactionIds' => [$txId]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 1, 'skipped' => 0, 'errors' => []]]);

        $I->sendGET("/transactions/{$txId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'vatRate' => 20,
                'vatIncluded' => true,
                // 123456 × 20/120 = 20576 — НДС пересчитан при обновлении.
                'vatAmount' => 20576,
            ],
        ]);
    }

    public function applySkipsCorrectAndReportsUnknown(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I);
        $walletId = $this->createWallet($I);
        $correctId = $this->createExpense(
            $I,
            $walletId,
            $categoryId,
            $this->today(),
            119000,
            'Аудит, НДС 20% ' . bin2hex(random_bytes(3)),
            20,
            true,
        );

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat/retro-apply', ['transactionIds' => [$correctId, 999999999]]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertSame(0, $data['applied']);
        $I->assertSame(1, $data['skipped']);
        $I->assertCount(1, $data['errors']);
        $I->assertSame(999999999, $data['errors'][0]['transactionId']);
        $I->assertSame('Transaction not found.', $data['errors'][0]['message']);
    }

    public function applyRejectsTransferLeg(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $targetWalletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $walletId,
            'toWalletId' => $targetWalletId,
            'amount' => 40000,
            'date' => $this->today(),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $outgoingId = (int) $I->grabDataFromResponseByJsonPath('$.data[0].id')[0];

        $I->sendPOST('/vat/retro-apply', ['transactionIds' => [$outgoingId]]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertSame(0, $data['applied']);
        $I->assertSame(0, $data['skipped']);
        $I->assertCount(1, $data['errors']);
        $I->assertSame('Transfer cannot have VAT.', $data['errors'][0]['message']);
    }

    public function analyzeValidationRejectsBadPeriods(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/vat/retro-analyze', ['from' => '2026-10-10', 'to' => '2026-09-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Длиннее MAX_PERIOD_DAYS (1825) → 422.
        $I->sendPOST('/vat/retro-analyze', ['from' => '2019-01-01', 'to' => $this->today()]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Невалидный формат даты → 422 из правил валидации.
        $I->sendPOST('/vat/retro-analyze', ['from' => '10.09.2026']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Пустые строки Postman (from=) не должны падать — дефолтный период.
        $I->sendPOST('/vat/retro-analyze', ['from' => '', 'to' => '']);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function applyValidationRejectsBadPayload(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/vat/retro-apply', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/vat/retro-apply', ['transactionIds' => [0]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/vat/retro-apply', ['transactionIds' => ['abc']]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Больше APPLY_LIMIT (500) id → 422 из сервиса.
        $I->sendPOST('/vat/retro-apply', ['transactionIds' => array_fill(0, 501, 1)]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function retroEndpointsRequireAuthentication(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');

        $I->sendPOST('/vat/retro-analyze', []);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);

        $I->sendPOST('/vat/retro-apply', ['transactionIds' => [1]]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);

        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
    }

    public function managerForbiddenAccountantAllowed(ApiTester $I): void
    {
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);

        $I->sendPOST('/vat/retro-analyze', ['from' => $this->today(), 'to' => $this->today()]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendPOST('/vat/retro-apply', ['transactionIds' => [1]]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);

        $I->sendPOST('/vat/retro-analyze', ['from' => $this->today(), 'to' => $this->today()]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findSuggestion(ApiTester $I, int $transactionId): ?array
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat/retro-analyze', [
            'from' => $this->daysAgo(7),
            'to' => $this->today(),
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $suggestions = $I->grabDataFromResponseByJsonPath('$.data.suggestions')[0];
        foreach ($suggestions as $suggestion) {
            if ($suggestion['transactionId'] === $transactionId) {
                /** @var array<string, mixed> $suggestion */
                return $suggestion;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $rules
     */
    private function setRetroRules(ApiTester $I, array $rules): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/vat.retro_rules', [
            'value' => json_encode($rules, JSON_UNESCAPED_UNICODE),
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function createCategory(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', [
            'name' => 'Ретро НДС ' . bin2hex(random_bytes(4)),
            'type' => 'expense',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->categoryIds[] = $id;

        return $id;
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'VatRetro-' . bin2hex(random_bytes(4)),
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->walletIds[] = $id;

        return $id;
    }

    private function createExpense(
        ApiTester $I,
        int $walletId,
        int $categoryId,
        string $date,
        int $amount,
        string $description,
        ?int $vatRate = null,
        ?bool $vatIncluded = null,
    ): int {
        $payload = [
            'type' => 'expense',
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'amount' => $amount,
            'date' => $date,
            'description' => $description,
        ];
        if ($vatRate !== null) {
            $payload['vatRate'] = $vatRate;
        }
        if ($vatIncluded !== null) {
            $payload['vatIncluded'] = $vatIncluded;
        }

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function deleteTransactions(ApiTester $I, int $walletId): void
    {
        $I->sendGET('/transactions', ['walletId' => $walletId, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        foreach ($items as $item) {
            $I->sendDELETE('/transactions/' . $item['id']);
        }
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    private function today(): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone('UTC')))->format('Y-m-d');
    }

    private function daysAgo(int $days): string
    {
        return (new DateTimeImmutable("-{$days} days", new DateTimeZone('UTC')))->format('Y-m-d');
    }
}
