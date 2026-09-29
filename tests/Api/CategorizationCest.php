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
use function substr;

/**
 * Тесты модуля категоризации: правила автоподстановки категорий импортируемым операциям.
 */
final readonly class CategorizationCest
{
    public function createRuleSucceeds(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I, 'expense');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization-rules', [
            'priority' => 10,
            'condition' => ['field' => 'description', 'operator' => 'contains', 'value' => 'Аренд'],
            'categoryId' => $categoryId,
            'isActive' => true,
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'priority' => 10,
                'categoryId' => $categoryId,
                'counterpartyId' => null,
                'isActive' => true,
                'condition' => ['field' => 'description', 'operator' => 'contains', 'value' => 'Аренд'],
            ],
        ]);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET("/categorization-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'categoryId' => $categoryId]]);

        $this->deleteRule($I, $id);
        $this->deleteCategory($I, $categoryId);
    }

    public function listFiltersByCategoryAndActivity(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I, 'expense');
        $activeId = $this->createRule($I, $categoryId, 5, 'Кофе', true);
        $inactiveId = $this->createRule($I, $categoryId, 6, 'Такси', false);

        $I->sendGET("/categorization-rules?categoryId={$categoryId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $activeId], ['id' => $inactiveId]]]]);

        $I->sendGET("/categorization-rules?categoryId={$categoryId}&isActive=1");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $activeId]]]]);
        $I->dontSeeResponseContainsJson(['data' => ['items' => [['id' => $inactiveId]]]]);

        $I->sendGET('/categorization-rules?isActive=0&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $inactiveId]]]]);

        $this->deleteRule($I, $activeId);
        $this->deleteRule($I, $inactiveId);
        $this->deleteCategory($I, $categoryId);
    }

    public function updateRule(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I, 'expense');
        $otherCategoryId = $this->createCategory($I, 'expense');
        $counterpartyId = $this->createCounterparty($I);
        $ruleId = $this->createRule($I, $categoryId, 10, 'Аренд', true);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/categorization-rules/{$ruleId}", [
            'priority' => 20,
            'condition' => ['field' => 'counterpartyInn', 'operator' => 'equals', 'value' => '7707083893'],
            'categoryId' => $otherCategoryId,
            'counterpartyId' => $counterpartyId,
        ]);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'priority' => 20,
                'categoryId' => $otherCategoryId,
                'counterpartyId' => $counterpartyId,
                'condition' => ['field' => 'counterpartyInn', 'operator' => 'equals', 'value' => '7707083893'],
            ],
        ]);

        // `counterpartyId: null` снимает ограничение.
        $I->sendPATCH("/categorization-rules/{$ruleId}", ['counterpartyId' => null, 'isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['counterpartyId' => null, 'isActive' => false]]);

        $this->deleteRule($I, $ruleId);
        $this->deleteCategory($I, $categoryId);
        $this->deleteCategory($I, $otherCategoryId);
        $I->sendDELETE("/counterparties/{$counterpartyId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateWithoutFieldsFails(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I, 'expense');
        $ruleId = $this->createRule($I, $categoryId, 10, 'Аренд', true);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/categorization-rules/{$ruleId}", ['unknownField' => 1]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/categorization-rules/99999999', ['priority' => 3]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->deleteRule($I, $ruleId);
        $this->deleteCategory($I, $categoryId);
    }

    public function createValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        // Неизвестный оператор.
        $I->sendPOST('/categorization-rules', [
            'priority' => 1,
            'condition' => ['field' => 'description', 'operator' => 'like', 'value' => 'Аренд'],
            'categoryId' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Неизвестное поле условия.
        $I->sendPOST('/categorization-rules', [
            'priority' => 1,
            'condition' => ['field' => 'amount', 'operator' => 'contains', 'value' => '100'],
            'categoryId' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Некорректный регулярный表达式.
        $I->sendPOST('/categorization-rules', [
            'priority' => 1,
            'condition' => ['field' => 'description', 'operator' => 'regex', 'value' => '(['],
            'categoryId' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Категории нет.
        $I->sendPOST('/categorization-rules', [
            'priority' => 1,
            'condition' => ['field' => 'description', 'operator' => 'contains', 'value' => 'Аренд'],
            'categoryId' => 99999999,
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // Обязательные поля отсутствуют.
        $I->sendPOST('/categorization-rules', ['priority' => 1]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function dryRunMatchesRule(ApiTester $I): void
    {
        $rent = $this->rentFixture();
        $categoryId = $this->createCategory($I, 'expense');
        $ruleId = $this->createRule($I, $categoryId, 10, $rent['value'], true);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $before = $this->ruleCount($I);

        $I->sendPOST('/categorization-rules/test', [
            'description' => $rent['description'],
            'type' => 'expense',
        ]);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['matched' => true, 'ruleId' => $ruleId, 'categoryId' => $categoryId],
        ]);

        // Ничего не сохранилось: количество правил не изменилось (dry-run только читает).
        $I->assertSame($before, $this->ruleCount($I));

        $I->sendPOST('/categorization-rules/test', ['description' => 'Покупка кофе', 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['matched' => false]]);

        $I->sendPOST('/categorization-rules/test', ['description' => $rent['description'], 'type' => 'income']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['matched' => false]]);

        $this->deleteRule($I, $ruleId);
        $this->deleteCategory($I, $categoryId);
    }

    public function higherPriorityWins(ApiTester $I): void
    {
        $firstCategoryId = $this->createCategory($I, 'expense');
        $secondCategoryId = $this->createCategory($I, 'expense');

        $token = bin2hex(random_bytes(4));
        $firstRuleId = $this->createRule($I, $firstCategoryId, 5, $token, true);
        $secondRuleId = $this->createRule($I, $secondCategoryId, 50, $token . '-точен', true);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization-rules/test', [
            'description' => 'Оплата в пользу ' . $token,
            'type' => 'expense',
        ]);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['matched' => true, 'ruleId' => $firstRuleId]]);

        $this->deleteRule($I, $firstRuleId);
        $this->deleteRule($I, $secondRuleId);
        $this->deleteCategory($I, $firstCategoryId);
        $this->deleteCategory($I, $secondCategoryId);
    }

    public function inactiveRuleIsSkipped(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I, 'expense');
        $ruleId = $this->createRule($I, $categoryId, 10, 'Аренд', false);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization-rules/test', ['description' => 'Аренда офиса', 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['matched' => false]]);

        $this->deleteRule($I, $ruleId);
        $this->deleteCategory($I, $categoryId);
    }

    public function deleteRuleSucceeds(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I, 'expense');
        $ruleId = $this->createRule($I, $categoryId, 10, 'Аренд', true);

        $I->sendDELETE("/categorization-rules/{$ruleId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['deleted' => true]]);

        $I->sendGET("/categorization-rules/{$ruleId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE("/categorization-rules/{$ruleId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->deleteCategory($I, $categoryId);
    }

    public function rulesAvailableToManager(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));

        $I->sendGET('/categorization-rules');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated('not-a-token');
        $I->sendGET('/categorization-rules');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    private function createCategory(ApiTester $I, string $type): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', [
            'name' => 'Категория J1-' . substr(bin2hex(random_bytes(4)), 0, 8),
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

    private function createCounterparty(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'ООО J1 ' . substr(bin2hex(random_bytes(5)), 0, 10)]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * Уникальное на прогон условие и текст операции под него.
     * Значение начинается с заглавной буквы, а в тексте она строчная —
     * так проверяется регистронезависимое сравнение.
     *
     * @return array{value: string, description: string}
     */
    private function rentFixture(): array
    {
        $token = bin2hex(random_bytes(4));

        return [
            'value' => 'Аренд' . $token,
            'description' => 'Оплата аренд' . $token . 'ы офиса',
        ];
    }

    private function createRule(ApiTester $I, int $categoryId, int $priority, string $value, bool $isActive): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categorization-rules', [
            'priority' => $priority,
            'condition' => ['field' => 'description', 'operator' => 'contains', 'value' => $value],
            'categoryId' => $categoryId,
            'isActive' => $isActive,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function ruleCount(ApiTester $I): int
    {
        $I->sendGET('/categorization-rules?perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.total')[0];
    }

    private function deleteRule(ApiTester $I, int $ruleId): void
    {
        $I->sendDELETE("/categorization-rules/{$ruleId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];
    }
}
