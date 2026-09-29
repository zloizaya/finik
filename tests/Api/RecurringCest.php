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

final readonly class RecurringCest
{
    public function createDailyRecurringRule(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк повторов', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/recurring-rules', [
            'name' => 'Ежедневные расходы',
            'frequency' => 'daily',
            'interval' => 1,
            'startDate' => '2026-10-01',
            'autoCreate' => true,
            'template' => [
                'type' => 'expense',
                'amount' => 10000,
                'walletId' => $walletId,
                'description' => 'Ежедневно',
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'name' => 'Ежедневные расходы',
                'frequency' => 'daily',
                'interval' => 1,
                'startDate' => '2026-10-01',
                'nextRunAt' => '2026-10-01',
                'autoCreate' => true,
                'isActive' => true,
                'template' => [
                    'type' => 'expense',
                    'amount' => 10000,
                    'walletId' => $walletId,
                    'description' => 'Ежедневно',
                ],
            ],
        ]);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendDELETE("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createWeeklyRuleWithDayOfWeek(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк недельных', 'currency' => 'RUB']);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/recurring-rules', [
            'name' => 'Еженедельные',
            'frequency' => 'weekly',
            'interval' => 2,
            'dayOfWeek' => 1,
            'startDate' => '2026-10-05',
            'template' => [
                'type' => 'income',
                'amount' => 50000,
                'walletId' => $walletId,
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'frequency' => 'weekly',
                'interval' => 2,
                'dayOfWeek' => 1,
            ],
        ]);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendDELETE("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createRecurringRuleValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/recurring-rules', ['name' => 'Без шаблона', 'frequency' => 'daily']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createRecurringRuleInvalidFrequencyFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/recurring-rules', [
            'name' => 'Неверная частота',
            'frequency' => 'hourly',
            'startDate' => '2026-10-01',
            'template' => ['type' => 'expense', 'amount' => 100, 'walletId' => 1],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createRecurringRuleUnknownWalletFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/recurring-rules', [
            'name' => 'Чужой кошелёк',
            'frequency' => 'daily',
            'startDate' => '2026-10-01',
            'template' => ['type' => 'expense', 'amount' => 100, 'walletId' => 999999999],
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function listRecurringRules(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк списка', 'currency' => 'RUB']);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/recurring-rules', [
            'name' => 'Правило списка',
            'frequency' => 'monthly',
            'interval' => 1,
            'startDate' => '2026-10-01',
            'template' => ['type' => 'expense', 'amount' => 20000, 'walletId' => $walletId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/recurring-rules', ['frequency' => 'monthly']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [['id' => $id, 'name' => 'Правило списка', 'frequency' => 'monthly']],
        ]);

        $I->sendGET('/recurring-rules', ['isActive' => '0']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseContainsJson(['data' => [['id' => $id]]]);

        $I->sendDELETE("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function listRecurringRulesInvalidFilterFails(ApiTester $I): void
    {
        $I->sendGET('/recurring-rules', ['frequency' => 'zzz']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function viewRecurringRule(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк просмотра', 'currency' => 'RUB']);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/recurring-rules', [
            'name' => 'Правило просмотра',
            'frequency' => 'monthly',
            'startDate' => '2026-10-01',
            'template' => ['type' => 'expense', 'amount' => 30000, 'walletId' => $walletId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['id' => $id, 'name' => 'Правило просмотра']]);

        $I->sendDELETE("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function viewUnknownRecurringRuleReturns404(ApiTester $I): void
    {
        $I->sendGET('/recurring-rules/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function updateRecurringRule(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк правки', 'currency' => 'RUB']);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/recurring-rules', [
            'name' => 'До правки',
            'frequency' => 'monthly',
            'interval' => 1,
            'startDate' => '2026-10-01',
            'template' => ['type' => 'expense', 'amount' => 30000, 'walletId' => $walletId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH("/recurring-rules/{$id}", [
            'name' => 'После правки',
            'interval' => 3,
            'dayOfMonth' => 10,
            'endDate' => '2027-01-10',
            'autoCreate' => false,
            'template' => [
                'type' => 'expense',
                'amount' => 45000,
                'walletId' => $walletId,
                'description' => 'Изменён',
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'name' => 'После правки',
                'interval' => 3,
                'dayOfMonth' => 10,
                'endDate' => '2027-01-10',
                'autoCreate' => false,
                'template' => ['amount' => 45000, 'description' => 'Изменён'],
            ],
        ]);

        $I->sendDELETE("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateRecurringRuleClearsEndDate(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк очистки', 'currency' => 'RUB']);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/recurring-rules', [
            'name' => 'С датой окончания',
            'frequency' => 'monthly',
            'startDate' => '2026-10-01',
            'endDate' => '2027-01-01',
            'template' => ['type' => 'expense', 'amount' => 1000, 'walletId' => $walletId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH("/recurring-rules/{$id}", ['endDate' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['endDate' => null]]);

        $I->sendDELETE("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateUnknownRecurringRuleReturns404(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/recurring-rules/999999999', ['name' => 'Нет']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function deleteRecurringRule(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк удаления', 'currency' => 'RUB']);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/recurring-rules', [
            'name' => 'Удаляемое',
            'frequency' => 'daily',
            'startDate' => '2026-10-01',
            'template' => ['type' => 'expense', 'amount' => 100, 'walletId' => $walletId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function deleteUnknownRecurringRuleReturns404(ApiTester $I): void
    {
        $I->sendDELETE('/recurring-rules/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function toggleRecurringRule(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк тогла', 'currency' => 'RUB']);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/recurring-rules', [
            'name' => 'Тогла',
            'frequency' => 'monthly',
            'startDate' => '2026-10-01',
            'template' => ['type' => 'expense', 'amount' => 1000, 'walletId' => $walletId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/recurring-rules/{$id}/toggle", ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['isActive' => false, 'autoCreate' => false]]);

        $I->sendPOST("/recurring-rules/{$id}/toggle", ['isActive' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['isActive' => true]]);

        $I->sendDELETE("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function toggleRecurringRuleMissingBodyFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/recurring-rules/1/toggle');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function toggleUnknownRecurringRuleReturns404(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/recurring-rules/999999999/toggle', ['isActive' => true]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function runNowCreatesTransaction(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк run-now', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/recurring-rules', [
            'name' => 'Ручной запуск',
            'frequency' => 'monthly',
            'startDate' => '2026-10-01',
            'autoCreate' => false,
            'template' => ['type' => 'expense', 'amount' => 70000, 'walletId' => $walletId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/recurring-rules/{$id}/run-now", ['date' => '2026-09-28']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);

        $I->sendGET('/transactions', ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['items' => [['date' => '2026-09-28', 'amount' => 70000, 'type' => 'expense']]],
        ]);

        $txId = (int) $I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0];
        $I->sendDELETE("/transactions/{$txId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function runNowUnknownRecurringRuleReturns404(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/recurring-rules/999999999/run-now', ['date' => '2026-09-28']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function runNowInvalidDateFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/recurring-rules/1/run-now', ['date' => 'not-a-date']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function runDueCreatesMonthlyTransactions(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк DoD', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/recurring-rules', [
            'name' => 'Месячный DoD',
            'frequency' => 'monthly',
            'interval' => 1,
            'dayOfMonth' => 5,
            'startDate' => '2026-01-05',
            'autoCreate' => true,
            'template' => [
                'type' => 'expense',
                'amount' => 150000,
                'walletId' => $walletId,
                'description' => 'Аренда',
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $output = $this->runRecurring($I, '2026-06-30', $id);
        $I->assertStringContainsString('due=1 created=6 deactivated=0', $output);

        $output = $this->runRecurring($I, '2026-06-30', $id);
        $I->assertStringContainsString('due=0 created=0 deactivated=0', $output);

        $I->sendGET('/transactions', ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertEquals(6, count($I->grabDataFromResponseByJsonPath('$.data.items[*].id')));

        $txIds = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        foreach ($txIds as $txId) {
            $I->sendDELETE("/transactions/{$txId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
        $I->sendDELETE("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function runDueRespectsEndDateAndDeactivates(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк endDate', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/recurring-rules', [
            'name' => 'С концом',
            'frequency' => 'daily',
            'startDate' => '2026-03-10',
            'endDate' => '2026-03-13',
            'autoCreate' => true,
            'template' => ['type' => 'income', 'amount' => 12345, 'walletId' => $walletId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $output = $this->runRecurring($I, '2026-04-01', $id);
        $I->assertStringContainsString('due=1 created=4 deactivated=1', $output);

        $I->sendGET("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['isActive' => false]]);

        $I->sendGET('/transactions', ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertEquals(4, count($I->grabDataFromResponseByJsonPath('$.data.items[*].id')));

        $txIds = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        foreach ($txIds as $txId) {
            $I->sendDELETE("/transactions/{$txId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
        $I->sendDELETE("/recurring-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function listRequiresAuth(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGET('/recurring-rules');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    /**
     * Прогон ограничен одним правилом: общая тестовая БД содержит повторы
     * от других сценариев, а счётчики команды суммируются по всем правилам.
     */
    private function runRecurring(ApiTester $I, string $asOf, int $ruleId): string
    {
        $output = [];
        exec(
            'php ' . dirname(__DIR__, 2) . '/yii recurring:run --as-of=' . $asOf
            . ' --rule=' . $ruleId . ' 2>&1',
            $output,
        );
        return implode("\n", $output);
    }
}