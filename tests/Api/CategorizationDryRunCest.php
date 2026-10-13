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

use function array_fill;
use function bin2hex;
use function random_bytes;
use function substr;

/**
 * Авторазнесение платежей: `POST /categorization/dry-run` (предпросмотр) и
 * `POST /categorization/apply` (батч-применение), плюс фильтры/условия правил.
 *
 * Все фикстуры уникальны на прогон (общая БД с остальными цестами), после
 * себя тесты удаляют кошельки/категории/правила/операции.
 */
final readonly class CategorizationDryRunCest
{
    public function dryRunReturnsSuggestions(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $categoryId = $this->createCategory($I, 'expense');
        [$value, $description] = $this->rentFixture();

        $ruleId = $this->createLegacyRule($I, $categoryId, 5, $value);
        $txId = $this->createTransaction($I, $walletId, $description);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/dry-run', ['transactionIds' => [$txId]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'suggestions' => [
                    [
                        'transactionId' => $txId,
                        'categoryId' => $categoryId,
                        'confidence' => 1.0,
                    ],
                ],
                'summary' => ['total' => 1, 'matched' => 1, 'unmatched' => 0],
            ],
        ]);

        // Dry-run ничего не пишет: операция осталась без категории.
        $I->sendGET("/transactions/{$txId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['categoryId' => null]]);

        $I->sendDELETE("/transactions/{$txId}");
        $this->deleteRule($I, $ruleId);
        $this->deleteCategory($I, $categoryId);
        $I->sendDELETE("/wallets/{$walletId}");
    }

    public function dryRunUnmatchedTransaction(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $txId = $this->createTransaction($I, $walletId, 'Операция без правила ' . bin2hex(random_bytes(4)));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/dry-run', ['transactionIds' => [$txId]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'suggestions' => [
                    ['transactionId' => $txId, 'categoryId' => null, 'confidence' => 0.0],
                ],
                'summary' => ['total' => 1, 'matched' => 0, 'unmatched' => 1],
            ],
        ]);

        $I->sendDELETE("/transactions/{$txId}");
        $I->sendDELETE("/wallets/{$walletId}");
    }

    public function dryRunPartialConditionsYieldsConfidence(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $categoryId = $this->createCategory($I, 'expense');
        $token = bin2hex(random_bytes(4));

        // 3 условия, из них 2 совпадают → confidence 0.6667.
        $ruleId = $this->createRule($I, [
            'priority' => 5,
            'condition' => ['field' => 'description', 'operator' => 'contains', 'value' => 'нет-такого-' . $token],
            'categoryId' => $categoryId,
            'conditions' => [
                ['field' => 'description', 'operator' => 'contains', 'value' => $token],
                ['field' => 'description', 'operator' => 'contains', 'value' => 'зарплата-' . $token],
                ['field' => 'description', 'operator' => 'startsWith', 'value' => 'Оплата'],
            ],
        ]);
        $txId = $this->createTransaction($I, $walletId, 'Оплата ' . $token . 'ы офиса');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/dry-run', ['transactionIds' => [$txId]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'suggestions' => [
                    [
                        'transactionId' => $txId,
                        'categoryId' => $categoryId,
                        'confidence' => 0.6667,
                        'matchedRules' => [
                            [
                                'ruleId' => $ruleId,
                                'matchedConditions' => ['description.contains', 'description.startsWith'],
                            ],
                        ],
                    ],
                ],
                'summary' => ['total' => 1, 'matched' => 1, 'unmatched' => 0],
            ],
        ]);

        $I->sendDELETE("/transactions/{$txId}");
        $this->deleteRule($I, $ruleId);
        $this->deleteCategory($I, $categoryId);
        $I->sendDELETE("/wallets/{$walletId}");
    }

    public function dryRunCategoryTypeMismatchSkipsRule(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $incomeCategoryId = $this->createCategory($I, 'income');
        [$value, $description] = $this->rentFixture();

        $ruleId = $this->createLegacyRule($I, $incomeCategoryId, 5, $value);
        $txId = $this->createTransaction($I, $walletId, $description, type: 'expense');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/dry-run', ['transactionIds' => [$txId]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'suggestions' => [
                    ['transactionId' => $txId, 'categoryId' => null, 'confidence' => 0.0],
                ],
                'summary' => ['total' => 1, 'matched' => 0, 'unmatched' => 1],
            ],
        ]);

        $I->sendDELETE("/transactions/{$txId}");
        $this->deleteRule($I, $ruleId);
        $this->deleteCategory($I, $incomeCategoryId);
        $I->sendDELETE("/wallets/{$walletId}");
    }

    public function dryRunRuleFiltersBlockSuggestion(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $otherWalletId = $this->createWallet($I);
        $categoryId = $this->createCategory($I, 'expense');
        [$value, $description] = $this->rentFixture();

        // Правило привязано к чужому кошельку и к диапазону сумм,
        // в который 500 ₽ не попадает — фильтры должны заблокировать матч.
        $ruleId = $this->createRule($I, [
            'priority' => 5,
            'condition' => ['field' => 'description', 'operator' => 'contains', 'value' => $value],
            'categoryId' => $categoryId,
            'walletId' => $otherWalletId,
            'minAmount' => 100000,
            'maxAmount' => 500000,
        ]);
        $txId = $this->createTransaction($I, $walletId, $description, amount: 50000);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/dry-run', ['transactionIds' => [$txId]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['summary' => ['total' => 1, 'matched' => 0, 'unmatched' => 1]],
        ]);

        $I->sendDELETE("/transactions/{$txId}");
        $this->deleteRule($I, $ruleId);
        $this->deleteCategory($I, $categoryId);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->sendDELETE("/wallets/{$otherWalletId}");
    }

    public function dryRunUnknownTransactionIdYieldsUnmatched(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/dry-run', ['transactionIds' => [99999999]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'suggestions' => [
                    ['transactionId' => 99999999, 'categoryId' => null, 'confidence' => 0.0],
                ],
                'summary' => ['total' => 1, 'matched' => 0, 'unmatched' => 1],
            ],
        ]);
    }

    public function dryRunValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/dry-run', ['transactionIds' => []]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/categorization/dry-run', ['transactionIds' => [0]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/categorization/dry-run', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function applyCategorizesUncategorizedTransaction(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $categoryId = $this->createCategory($I, 'expense');
        [$value, $description] = $this->rentFixture();

        $ruleId = $this->createLegacyRule($I, $categoryId, 5, $value);
        $txId = $this->createTransaction($I, $walletId, $description);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/apply', ['transactionIds' => [$txId]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['applied' => 1, 'skipped' => 0, 'errors' => []],
        ]);

        $I->sendGET("/transactions/{$txId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['categoryId' => $categoryId]]);

        $I->sendDELETE("/transactions/{$txId}");
        $this->deleteRule($I, $ruleId);
        $this->deleteCategory($I, $categoryId);
        $I->sendDELETE("/wallets/{$walletId}");
    }

    public function applyIsIdempotent(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $categoryId = $this->createCategory($I, 'expense');
        [$value, $description] = $this->rentFixture();

        $ruleId = $this->createLegacyRule($I, $categoryId, 5, $value);
        $txId = $this->createTransaction($I, $walletId, $description);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/apply', ['transactionIds' => [$txId]]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/categorization/apply', ['transactionIds' => [$txId]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 1, 'skipped' => 0]]);

        $I->sendGET("/transactions/{$txId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['categoryId' => $categoryId]]);

        $I->sendDELETE("/transactions/{$txId}");
        $this->deleteRule($I, $ruleId);
        $this->deleteCategory($I, $categoryId);
        $I->sendDELETE("/wallets/{$walletId}");
    }

    public function applySkipsUnmatched(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $txId = $this->createTransaction($I, $walletId, 'Покупка кофе ' . bin2hex(random_bytes(4)));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/apply', ['transactionIds' => [$txId]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 0, 'skipped' => 1]]);

        $I->sendGET("/transactions/{$txId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['categoryId' => null]]);

        $I->sendDELETE("/transactions/{$txId}");
        $I->sendDELETE("/wallets/{$walletId}");
    }

    public function applyReportsUnknownTransactionId(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/apply', ['transactionIds' => [99999999]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'applied' => 0,
                'skipped' => 0,
                'errors' => [['transactionId' => 99999999, 'message' => 'Transaction not found']],
            ],
        ]);
    }

    public function applyValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/apply', ['transactionIds' => []]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/categorization/apply', ['transactionIds' => [-1]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function dryRunAndApplyAvailableToManager(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($token);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization/dry-run', ['transactionIds' => [99999999]]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/categorization/apply', ['transactionIds' => [99999999]]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated('not-a-token');
        $I->sendPOST('/categorization/dry-run', ['transactionIds' => [1]]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    private function createCategory(ApiTester $I, string $type): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', [
            'name' => 'Категория DR-' . substr(bin2hex(random_bytes(4)), 0, 8),
            'type' => $type,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function deleteCategory(ApiTester $I, int $categoryId): void
    {
        $I->sendDELETE("/categories/{$categoryId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'Кошелёк DR-' . substr(bin2hex(random_bytes(4)), 0, 8),
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * Уникальное на прогон условие и текст операции под него.
     * Значение начинается с заглавной буквы, а в тексте она строчная —
     * так проверяется регистронезависимое сравнение.
     *
     * @return array{0: string, 1: string}
     */
    private function rentFixture(): array
    {
        $token = bin2hex(random_bytes(4));

        return [
            'Аренд' . $token,
            'Оплата аренд' . $token . 'ы офиса',
        ];
    }

    private function createLegacyRule(ApiTester $I, int $categoryId, int $priority, string $value): int
    {
        return $this->createRule($I, [
            'priority' => $priority,
            'condition' => ['field' => 'description', 'operator' => 'contains', 'value' => $value],
            'categoryId' => $categoryId,
            'isActive' => true,
        ]);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function createRule(ApiTester $I, array $body): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization-rules', $body);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function deleteRule(ApiTester $I, int $ruleId): void
    {
        $I->sendDELETE("/categorization-rules/{$ruleId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function createTransaction(
        ApiTester $I,
        int $walletId,
        string $description,
        ?int $categoryId = null,
        int $amount = 50000,
        string $type = 'expense',
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'walletId' => $walletId,
            'type' => $type,
            'amount' => $amount,
            'description' => $description,
            'date' => '2026-01-15',
        ] + ($categoryId === null ? [] : ['categoryId' => $categoryId]));
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];
    }
}
