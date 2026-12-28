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

use PHPUnit\Framework\Assert;
use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use DateTimeImmutable;

use function bin2hex;
use function dirname;
use function exec;
use function json_decode;
use function random_bytes;
use function sprintf;

final class PayrollCest
{
    /**
     * Начисления нельзя удалить после выплаты (409), а расчёт по всем сотрудникам
     * считает по всей таблице — чистим общую тестовую БД.
     */
    public function _after(ApiTester $I): void
    {
        exec(
            'php ' . dirname(__DIR__, 2) . '/yii payroll:clear 2>&1',
        );
    }

    public function createEmployee(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employees', [
            'fullName' => 'Иванов Иван Иванович',
            'position' => 'Менеджер по продажам',
            'hireDate' => '2025-01-15',
            'salary' => 8000000,
            'currency' => 'RUB',
            'paymentDay' => 10,
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'fullName' => 'Иванов Иван Иванович',
                'position' => 'Менеджер по продажам',
                'hireDate' => '2025-01-15',
                'salary' => 8000000,
                'currency' => 'RUB',
                'paymentDay' => 10,
                'status' => 'active',
                'terminationDate' => null,
            ],
        ]);
    }

    public function createEmployeeWithoutOptionalFieldsUsesDefaults(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employees', [
            'fullName' => 'Сидоров Пётр Петрович',
            'position' => 'Кладовщик',
            'hireDate' => '2025-03-01',
            'salary' => 5000000,
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        // Валюта по умолчанию — из настройки currency.default (RUB)
        $I->seeResponseContainsJson(['currency' => 'RUB', 'paymentDay' => 10]);
    }

    public function createEmployeeValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/employees', ['position' => 'Без ФИО', 'hireDate' => '2025-01-01', 'salary' => 100]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/employees', [
            'fullName' => 'Тест Тест Тестович',
            'position' => 'Тест',
            'hireDate' => 'не дата',
            'salary' => 100,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/employees', [
            'fullName' => 'Тест Тест Тестович',
            'position' => 'Тест',
            'hireDate' => '2025-01-01',
            'salary' => 0,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/employees', [
            'fullName' => 'Тест Тест Тестович',
            'position' => 'Тест',
            'hireDate' => '2025-01-01',
            'salary' => 5000000,
            'currency' => 'РУБ',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listEmployeesIsPaginated(ApiTester $I): void
    {
        $first = $this->makeEmployee($I, ['fullName' => 'Первый Сотрудник']);
        $second = $this->makeEmployee($I, ['fullName' => 'Второй Сотрудник', 'position' => 'Водитель']);

        $I->sendGET('/employees?perPage=1&page=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $total = (int) $I->grabDataFromResponseByJsonPath('$.data.total')[0];
        $I->assertGreaterThanOrEqual(2, $total);
        $I->seeResponseContainsJson(['perPage' => 1, 'page' => 1]);

        $I->sendGET('/employees?search=Водитель');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['fullName' => 'Второй Сотрудник', 'position' => 'Водитель']]]]);
        $I->assertSame(1, (int) $I->grabDataFromResponseByJsonPath('$.data.total')[0]);

        $this->purgeEmployee($I, $first);
        $this->purgeEmployee($I, $second);
    }

    public function listEmployeesInvalidFilterFails(ApiTester $I): void
    {
        $I->sendGET('/employees?status=fired');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function viewEmployee(ApiTester $I): void
    {
        $id = $this->makeEmployee($I, ['fullName' => 'Просмотр Сотрудник']);

        $I->sendGET("/employees/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'fullName' => 'Просмотр Сотрудник']]);

        $this->purgeEmployee($I, $id);
    }

    public function viewUnknownEmployeeReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/employees/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function updateEmployee(ApiTester $I): void
    {
        $id = $this->makeEmployee($I, ['fullName' => 'Обновляемый Сотрудник']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/employees/{$id}", [
            'fullName' => 'Обновлённый Сотрудник',
            'salary' => 9500000,
            'status' => 'on_leave',
        ]);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'fullName' => 'Обновлённый Сотрудник',
            'salary' => 9500000,
            'status' => 'on_leave',
        ]]);

        $this->purgeEmployee($I, $id);
    }

    public function updateEmployeeWithoutFieldsFails(ApiTester $I): void
    {
        $id = $this->makeEmployee($I, ['fullName' => 'Пустой PATCH']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/employees/{$id}", []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->purgeEmployee($I, $id);
    }

    public function employeeProfileFieldsAndManager(ApiTester $I): void
    {
        $managerId = $this->makeEmployee($I, ['fullName' => 'Петров Пётр Петрович']);
        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Иванов Иван Иванович',
            'phone' => '+79991234567',
            'email' => 'ivanov@example.com',
            'birthDate' => '1990-05-01',
            'managerId' => $managerId,
            'employmentType' => 'full-time',
            'schedule' => '5/2',
            'probationEndDate' => '2026-01-31',
            'address' => 'Москва, ул. Тверская, 1',
        ]);

        $I->sendGET("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'phone' => '+79991234567',
            'email' => 'ivanov@example.com',
            'birthDate' => '1990-05-01',
            'managerId' => $managerId,
            'managerName' => 'Петров Пётр Петрович',
            'employmentType' => 'full-time',
            'schedule' => '5/2',
            'probationEndDate' => '2026-01-31',
            'address' => 'Москва, ул. Тверская, 1',
        ]]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/employees/{$employeeId}", [
            'phone' => null,
            'managerId' => null,
            'email' => 'ivanov-new@example.com',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'phone' => null,
            'managerId' => null,
            'managerName' => null,
            'email' => 'ivanov-new@example.com',
        ]]);

        $this->purgeEmployee($I, $employeeId);
        $this->purgeEmployee($I, $managerId);
    }

    public function employeeProfileValidationFails(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Валидация Профиля']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/employees/{$employeeId}", ['phone' => '8 999 123-45-67']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH("/employees/{$employeeId}", ['email' => 'not-an-email']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH("/employees/{$employeeId}", ['birthDate' => '2999-01-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH("/employees/{$employeeId}", ['managerId' => $employeeId]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH("/employees/{$employeeId}", ['managerId' => 999999999]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->purgeEmployee($I, $employeeId);
    }

    public function terminateEmployee(ApiTester $I): void
    {
        $id = $this->makeEmployee($I, ['fullName' => 'Уволенный Сотрудник']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/employees/{$id}/terminate", ['terminationDate' => '2026-06-30']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'terminated', 'terminationDate' => '2026-06-30']]);

        $I->sendGET("/employees?status=terminated");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $id]]]]);

        $this->purgeEmployee($I, $id);
    }

    public function terminateBeforeHireDateFails(ApiTester $I): void
    {
        $id = $this->makeEmployee($I, ['fullName' => 'Сотрудник С Датой', 'hireDate' => '2026-01-10']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/employees/{$id}/terminate", ['terminationDate' => '2025-12-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->purgeEmployee($I, $id);
    }

    public function deleteEmployee(ApiTester $I): void
    {
        $id = $this->makeEmployee($I, ['fullName' => 'Удаляемый Сотрудник']);

        $I->sendDELETE("/employees/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/employees/{$id}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function deleteEmployeeWithPaidPayrollKeepsCard(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'С Выплатой']);
        $paymentId = $this->createPayroll($I, $employeeId, '2028-03-01', '2028-03-31');
        $walletId = $this->createWallet($I, 'Выплата ' . $this->token());

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/payroll/{$paymentId}/pay", ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);

        // выплаченное начисление удалить нельзя (409) → сотрудник тоже остаётся
        $I->sendDELETE("/payroll/{$paymentId}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->purgeEmployee($I, $employeeId);
        $this->deleteWallet($I, $walletId);
    }

    public function createPayrollCalculatesTaxes(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Бухгалтер Тестовый', 'salary' => 1000000]);
        $this->ensureStatutory($I, '2026-02-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-02-01',
            'periodEnd' => '2026-02-28',
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        // Оклад (гросс) 1 000 000 → НДФЛ 13% = 130 000,
        // взносы 30% = 300 000, к выплате 870 000
        $I->seeResponseContainsJson(['data' => [
            'employeeId' => $employeeId,
            'periodStart' => '2026-02-01',
            'periodEnd' => '2026-02-28',
            'grossAmount' => 1000000,
            'ndfl' => 130000,
            'contributions' => 300000,
            'netAmount' => 870000,
            'currency' => 'RUB',
            'status' => 'calculated',
        ]]);

        $this->purgeEmployee($I, $employeeId);
    }

    public function createPayrollDuplicatePeriodFails(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Двойное Начисление']);
        $this->ensureStatutory($I, '2026-03-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-03-01',
            'periodEnd' => '2026-03-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-03-01',
            'periodEnd' => '2026-03-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->purgeEmployee($I, $employeeId);
    }

    public function createPayrollValidationFails(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Валидация Начисления']);

        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/payroll', ['employeeId' => $employeeId, 'periodStart' => '2026-04-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Период вне одного месяца
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-04-01',
            'periodEnd' => '2026-05-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Сотрудник не работал в периоде (принят позже)
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2020-01-01',
            'periodEnd' => '2020-01-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->purgeEmployee($I, $employeeId);
    }

    public function createPayrollForUnknownEmployeeReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll', [
            'employeeId' => 999999999,
            'periodStart' => '2026-05-01',
            'periodEnd' => '2026-05-31',
        ]);

        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function payrollProratesByHireDate(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Новичок Сотрудник',
            'hireDate' => '2026-06-15',
            'salary' => 500000,
        ]);

        $this->ensureStatutory($I, '2026-06-01');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-06-01',
            'periodEnd' => '2026-06-30',
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        // Принят 15 июня: 16 рабочих дней из 30 (календарь теста — все дни рабочие)
        // 500 000 × 16/30 = 266 667 gross; НДФЛ = 34 667; к выплате 232 000
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 266667,
            'ndfl' => 34667,
            'netAmount' => 232000,
            'breakdown' => ['days' => ['workedWorkingDays' => 16, 'totalWorkingDaysInMonth' => 30]],
        ]]);

        $this->purgeEmployee($I, $employeeId);
    }

    public function bulkCalculatePeriod(ApiTester $I): void
    {
        // Массовый расчёт идёт по всей таблице сотрудников — очищаем демо-сиды,
        // чтобы результат не зависел от порядка перемешанных тестов.
        exec('php ' . dirname(__DIR__, 2) . '/yii payroll:clear 2>&1');

        $first = $this->makeEmployee($I, ['fullName' => 'Массовый Первый', 'salary' => 300000]);
        $second = $this->makeEmployee($I, ['fullName' => 'Массовый Второй', 'salary' => 700000]);
        $this->ensureStatutory($I, '2026-07-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/calculate', ['periodStart' => '2026-07-01', 'periodEnd' => '2026-07-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['employeesProcessed' => 2, 'created' => 2, 'skipped' => 0, 'totalGross' => 1000000]);

        // Повторный расчёт идемпотентен
        $I->sendPOST('/payroll/calculate', ['periodStart' => '2026-07-01', 'periodEnd' => '2026-07-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['employeesProcessed' => 2, 'created' => 0, 'skipped' => 2]);

        $I->sendGET('/payroll?from=2026-07-01&to=2026-07-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['items' => [
                ['employeeId' => $first, 'grossAmount' => 300000, 'ndfl' => 39000, 'netAmount' => 261000],
                ['employeeId' => $second, 'grossAmount' => 700000, 'ndfl' => 91000, 'netAmount' => 609000],
            ]],
        ]);

        $this->purgeEmployee($I, $first);
        $this->purgeEmployee($I, $second);
    }

    public function listPayrollIsPaginated(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Пагинация ФОТ']);
        $this->createPayroll($I, $employeeId, '2026-08-01', '2026-08-31');

        $I->sendGET('/payroll?perPage=1&page=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['perPage' => 1, 'page' => 1]);
        $I->assertCount(1, $I->grabDataFromResponseByJsonPath('$.data.items'));

        $I->sendGET('/payroll?employeeId=' . $employeeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['employeeId' => $employeeId]]]]);

        $I->sendGET('/payroll?status=paid');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => []]]);

        $I->sendGET('/payroll?from=не дата');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->purgeEmployee($I, $employeeId);
    }

    public function updatePayrollPeriod(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Смена Периода', 'salary' => 400000]);
        $paymentId = $this->createPayroll($I, $employeeId, '2026-09-01', '2026-09-30');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/payroll/{$paymentId}", ['periodStart' => '2026-08-01', 'periodEnd' => '2026-08-31']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['periodStart' => '2026-08-01', 'grossAmount' => 400000]);

        $I->sendPATCH("/payroll/{$paymentId}", ['periodStart' => '2026-08-01', 'periodEnd' => '2026-10-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->purgeEmployee($I, $employeeId);
    }

    public function payPayrollCreatesExpense(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Получатель Зарплаты', 'salary' => 1000000]);
        $paymentId = $this->createPayroll($I, $employeeId, '2026-10-01', '2026-10-31');
        $walletId = $this->createWallet($I, 'Зарплатный ' . $this->token());

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/payroll/{$paymentId}/pay", ['walletId' => $walletId, 'date' => '2026-10-31']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'paid',
            'paidAt' => '2026-10-31',
            'walletId' => $walletId,
            'netAmount' => 870000,
        ]]);

        $transactionId = (int) $I->grabDataFromResponseByJsonPath('$.data.transactionId')[0];
        $I->assertGreaterThan(0, $transactionId);

        $I->sendGET("/transactions/{$transactionId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'type' => 'expense',
            'amount' => 870000,
            'walletId' => $walletId,
            'date' => '2026-10-31',
        ]);

        $this->purgeEmployee($I, $employeeId);
        $this->deleteWallet($I, $walletId);
    }

    public function payTwiceFails(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Двойная Выплата', 'salary' => 600000]);
        $paymentId = $this->createPayroll($I, $employeeId, '2026-11-01', '2026-11-30');
        $walletId = $this->createWallet($I, 'Зарплатный ' . $this->token());

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/payroll/{$paymentId}/pay", ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'paid']]);

        $I->sendPOST("/payroll/{$paymentId}/pay", ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $this->purgeEmployee($I, $employeeId);
        $this->deleteWallet($I, $walletId);
    }

    public function payWithUnknownWalletReturnsNotFound(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Без Кошелька', 'salary' => 200000]);
        $paymentId = $this->createPayroll($I, $employeeId, '2026-12-01', '2026-12-31');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/payroll/{$paymentId}/pay", ['walletId' => 999999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->purgeEmployee($I, $employeeId);
    }

    public function payWithDifferentCurrencyFails(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Валютный Сотрудник',
            'salary' => 1000000,
            'currency' => 'USD',
        ]);
        $paymentId = $this->createPayroll($I, $employeeId, '2027-01-01', '2027-01-31');
        $walletId = $this->createWallet($I, 'Рублёвый ' . $this->token(), 'RUB');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/payroll/{$paymentId}/pay", ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->purgeEmployee($I, $employeeId);
        $this->deleteWallet($I, $walletId);
    }

    public function payWithIncomeCategoryFails(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Неверная Категория']);
        $paymentId = $this->createPayroll($I, $employeeId, '2027-02-01', '2027-02-28');
        $categoryId = $this->createCategory($I, 'income', 'Доход ' . $this->token());
        $walletId = $this->createWallet($I, 'Кат ' . $this->token());

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/payroll/{$paymentId}/pay", ['walletId' => $walletId, 'categoryId' => $categoryId]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->purgeEmployee($I, $employeeId);
        $this->deleteWallet($I, $walletId);
    }

    public function cancelAndDeletePayroll(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Отменяемый', 'salary' => 300000]);
        $paymentId = $this->createPayroll($I, $employeeId, '2027-03-01', '2027-03-31');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/payroll/{$paymentId}/cancel");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'cancelled']]);

        $I->sendDELETE("/payroll/{$paymentId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/payroll/{$paymentId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->purgeEmployee($I, $employeeId);
    }

    public function deleteEmployeeWithPayrollFails(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'С Начислением']);
        $this->createPayroll($I, $employeeId, '2027-04-01', '2027-04-30');

        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Начисление можно удалить — после этого удаляется и сотрудник
        $I->sendGET('/payroll?employeeId=' . $employeeId);
        $paymentId = (int) $I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0];

        $I->sendDELETE("/payroll/{$paymentId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->purgeEmployee($I, $employeeId);
    }

    public function payrollReportAggregates(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Отчётный Сотрудник',
            'salary' => 1000000,
            'hireDate' => '2019-01-01',
        ]);
        $this->createPayroll($I, $employeeId, '2019-01-01', '2019-01-31');

        $I->sendGET('/reports/payroll?from=2019-01-01&to=2019-01-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'from' => '2019-01-01',
            'to' => '2019-01-31',
            'baseCurrency' => 'RUB',
            'gross' => 1000000,
            'ndfl' => 130000,
            'contributions' => 300000,
            'net' => 870000,
            'deduction' => 0,
            'payable' => 870000,
            'total' => 1300000,
            'totalCost' => 1300000,
        ]);
        $I->seeResponseContainsJson(['data' => ['byEmployee' => [[
            'employeeId' => $employeeId,
            'gross' => 1000000,
            'net' => 870000,
            'deduction' => 0,
            'payable' => 870000,
            'total' => 1300000,
        ]]]]);

        $this->purgeEmployee($I, $employeeId);
    }

    public function payrollReportExcludesCancelled(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Аннулированный ФОТ',
            'salary' => 1000000,
            'hireDate' => '2019-02-01',
        ]);
        $paymentId = $this->createPayroll($I, $employeeId, '2019-02-01', '2019-02-28');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/payroll/{$paymentId}/cancel");

        $I->sendGET('/reports/payroll?from=2019-02-01&to=2019-02-28');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'gross' => 0,
            'net' => 0,
            'deduction' => 0,
            'payable' => 0,
            'total' => 0,
            'paymentsCount' => 0,
        ]);

        $this->purgeEmployee($I, $employeeId);
    }

    public function payrollReportValidationFails(ApiTester $I): void
    {
        $I->sendGET('/reports/payroll');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/payroll?from=2026-05-01&to=2026-04-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function payrollRequiresManagerIsForbidden(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'manager@finik.local', 'mng123');

        $I->amBearerAuthenticated($token);
        $I->sendGET('/payroll');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendGET('/payroll/policies');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendGET('/payroll/calendars/2026');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendGET('/employees');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function payrollAvailableForAccountant(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'accountant@finik.local', 'acc123');

        $I->amBearerAuthenticated($token);
        $I->sendGET('/payroll');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/payroll/policies');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/payroll/calendars/2026');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/policies', [
            'name' => 'Недоступно бухгалтеру',
            'effectiveFrom' => '2099-01-01',
            'config' => $this->basePolicyConfig(),
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendPUT('/payroll/calendars/2099', ['days' => []]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendGET('/employees');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createPayrollMissingPolicyReturnsClearCode(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Без Политики',
            'hireDate' => '2000-01-01',
            'salary' => 1000000,
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2010-01-01',
            'periodEnd' => '2010-01-31',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'payroll_policy_missing']]);

        $this->purgeEmployee($I, $employeeId);
    }

    public function createPayrollMissingCalendarReturnsClearCode(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Без Календаря',
            'hireDate' => '2000-01-01',
            'salary' => 1000000,
        ]);
        $this->ensurePolicyForDate($I, '2088-01-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2088-01-01',
            'periodEnd' => '2088-01-31',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'production_calendar_missing', 'year' => 2088]]);

        $this->purgeEmployee($I, $employeeId);
    }

    public function payrollSettingsCrudAndValidation(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $policyPayload = [
            'name' => 'Тестовая политика 2095',
            'effectiveFrom' => '2095-01-15',
            'config' => $this->basePolicyConfig(),
        ];
        $I->sendPOST('/payroll/policies', $policyPayload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $policyId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => [
            'effectiveFrom' => '2095-01-15',
            'name' => 'Тестовая политика 2095',
            'status' => 'active',
        ]]);

        $I->sendPOST('/payroll/policies', $policyPayload);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/payroll/policies', [
            'name' => 'Плохая политика',
            'effectiveFrom' => '2095-02-01',
            'config' => ['ndflBrackets' => []],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/payroll/policies');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $policyId]]]);

        $I->sendGET('/payroll/policies/current?date=2095-02-01');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $policyId]]);

        $I->sendGET('/payroll/policies/current?date=1990-01-01');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'payroll_policy_missing']]);

        $I->sendPATCH("/payroll/policies/{$policyId}", [
            'name' => 'Обновлённая политика 2095',
            'status' => 'archived',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => 'Обновлённая политика 2095', 'status' => 'archived']]);

        $I->sendGET('/payroll/policies/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendGET('/payroll/calendars/2094');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['year' => 2094, 'days' => []]]);

        $days = [];
        $cursor = new DateTimeImmutable('2094-01-01');
        while ($cursor->format('Y') === '2094') {
            $days[] = [
                'date' => $cursor->format('Y-m-d'),
                'isWorking' => (int) $cursor->format('N') <= 5,
                'note' => null,
            ];
            $cursor = $cursor->modify('+1 day');
        }
        $I->sendPUT('/payroll/calendars/2094', ['days' => $days]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['year' => 2094, 'totalDays' => 365]]);

        $I->sendPUT('/payroll/calendars/2094', ['days' => [
            ['date' => '2094-01-01', 'isWorking' => true],
            ['date' => '2094-01-01', 'isWorking' => false],
        ]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPUT('/payroll/calendars/2094', ['days' => [
            ['date' => '2093-12-31', 'isWorking' => true],
        ]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function payrollProfileAdjustmentAndRecalculation(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Профиль И Корректировка', 'salary' => 1000000]);
        $this->ensureStatutory($I, '2026-08-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET("/payroll/profiles/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'employeeId' => $employeeId,
            'isDefault' => true,
            'taxResidency' => 'resident',
            'contributionTariffCode' => 'default',
            'monthlyNdflDeduction' => 0,
        ]]);

        $I->sendPUT("/payroll/profiles/{$employeeId}", [
            'taxResidency' => 'resident',
            'insuranceExperienceMonths' => 12,
            'districtCoefficientBps' => 11000,
            'contributionTariffCode' => 'default',
            'monthlyNdflDeduction' => 100000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'isDefault' => false,
            'insuranceExperienceMonths' => 12,
            'districtCoefficientBps' => 11000,
            'monthlyNdflDeduction' => 100000,
        ]]);

        $I->sendPUT("/payroll/profiles/{$employeeId}", ['taxResidency' => 'invalid']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPUT("/payroll/profiles/{$employeeId}", ['dealKpiRateBps' => 10001]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/payroll/profiles/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/payroll/adjustments', [
            'employeeId' => $employeeId,
            'period' => '2026-08-15',
            'kind' => 'bonus',
            'amount' => 200000,
            'taxable' => true,
            'contributionBase' => true,
            'comment' => 'Премия',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $adjustmentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => [
            'employeeId' => $employeeId,
            'kind' => 'bonus',
            'amount' => 200000,
            'taxable' => true,
            'contributionBase' => true,
        ]]);

        $I->sendPATCH("/payroll/adjustments/{$adjustmentId}", [
            'amount' => 250000,
            'comment' => 'Премия уточнена',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['amount' => 250000, 'comment' => 'Премия уточнена']]);

        $I->sendGET('/payroll/adjustments?employeeId=' . $employeeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $adjustmentId]]]]);

        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-08-01',
            'periodEnd' => '2026-08-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $paymentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        // Оклад (гросс) 1 000 000 × 1.1 = 1 100 000;
        // + премия 250 000 = 1 350 000; НДФЛ: (1 350 000 − 100 000) × 13 % = 162 500;
        // взносы 30 % = 405 000; к выплате 1 187 500.
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1350000,
            'ndfl' => 162500,
            'contributions' => 405000,
            'netAmount' => 1187500,
            'breakdown' => [
                'salarySource' => ['type' => 'employee.salary'],
                'districtCoefficient' => ['bps' => 11000],
                'ndfl' => ['monthlyDeductionKopecks' => 100000],
            ],
        ]]);
        $createdPayment = json_decode($I->grabResponse(), true)['data'] ?? [];
        $I->assertNotNull($createdPayment['policyId'] ?? null);
        $I->assertNull($createdPayment['recalculatedAt'] ?? null);

        $I->sendPOST("/payroll/{$paymentId}/recalculate");
        $I->seeResponseCodeIs(HttpCode::OK);
        $recalculated = json_decode($I->grabResponse(), true)['data'] ?? [];
        $I->assertSame(1350000, $recalculated['grossAmount'] ?? null);
        $I->assertNotNull($recalculated['recalculatedAt'] ?? null);

        // Премия входит в «Начислено» (gross) и ИТОГО отчёта по ФОТ.
        $I->sendGET('/reports/payroll?from=2026-08-01&to=2026-08-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $report = json_decode($I->grabResponse(), true)['data'] ?? [];
        $employeeRow = null;
        foreach ($report['byEmployee'] ?? [] as $row) {
            if (($row['employeeId'] ?? null) === $employeeId) {
                $employeeRow = $row;
                break;
            }
        }
        $I->assertNotNull($employeeRow);
        $I->assertSame(1350000, $employeeRow['gross'] ?? null);
        $I->assertSame(1187500, $employeeRow['net'] ?? null);
        $I->assertSame(0, $employeeRow['deduction'] ?? null);
        $I->assertSame(1187500, $employeeRow['payable'] ?? null);
        $I->assertSame(1755000, $employeeRow['total'] ?? null);
    }

    public function payrollProgressiveNdflAndContributionsAcrossMonths(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Прогрессивный НДФЛ', 'salary' => 2000000]);
        $this->ensurePolicyForDate($I, '2085-01-01', [
            'ndflBrackets' => [
                ['upToKopecks' => 1000000, 'rateBps' => 1300],
                ['upToKopecks' => null, 'rateBps' => 1500],
            ],
            'contributionBaseLimitKopecks' => 1500000,
            'contributionTariffs' => [
                ['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510],
            ],
            'mrotKopecks' => 0,
            'districtCoefficientBps' => 10000,
        ]);
        $this->ensureCalendar($I, 2085);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2085-01-01',
            'periodEnd' => '2085-01-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        // 2 000 000 gross: НДФЛ 13% от 1 000 000 + 15% от 1 000 000 = 280 000;
        // взносы: 1 500 000×30% + 500 000×15.1% = 525 500; к выплате 1 720 000.
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 2000000,
            'ndfl' => 280000,
            'contributions' => 525500,
            'netAmount' => 1720000,
        ]]);

        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2085-02-01',
            'periodEnd' => '2085-02-28',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        // Месяц 2: YTD база 4 000 000; НДФЛ к доплате 300 000;
        // взносы YTD 1 500 000×30% + 2 500 000×15.1% = 827 500 → к доплате 302 000.
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 2000000,
            'ndfl' => 300000,
            'contributions' => 302000,
            'netAmount' => 1700000,
        ]]);

        $I->sendDELETE("/payroll/adjustments/999999999");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->purgeEmployee($I, $employeeId);
    }

    public function payrollRecalculatePaidAndCancelledReturnsConflict(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Пересчёт Статусы', 'salary' => 500000]);
        $this->ensureStatutory($I, '2026-09-01');
        $paymentId = $this->createPayroll($I, $employeeId, '2026-09-01', '2026-09-30');
        $cancelledId = $this->createPayroll($I, $employeeId, '2026-09-01', '2026-09-15');
        $walletId = $this->createWallet($I, 'Реколк ' . $this->token());

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/payroll/{$paymentId}/pay", ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $transactionId = (int) ($I->grabDataFromResponseByJsonPath('$.data.transactionId')[0] ?? 0);

        $I->sendPOST("/payroll/{$paymentId}/recalculate");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST("/payroll/{$cancelledId}/cancel");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/payroll/{$cancelledId}/recalculate");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/payroll/999999999/recalculate');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->assertGreaterThan(0, $transactionId);
        $this->purgeEmployee($I, $employeeId);
        $this->deleteWallet($I, $walletId);
    }

    public function legacyDemoPayrollIsPreservedUntilManualRecalculation(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii db:seed 2>&1');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/payroll?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $items = json_decode($I->grabResponse(), true)['data']['items'] ?? [];
        $legacy = null;
        foreach ($items as $item) {
            if (($item['employeeName'] ?? null) === 'Смирнова Анна Сергеевна') {
                $legacy = $item;
                break;
            }
        }
        $I->assertNotNull($legacy, 'Seeded legacy payroll payment must exist.');
        $I->assertNull($legacy['policyId']);
        $I->assertNull($legacy['breakdown']);
        $legacyId = (int) $legacy['id'];

        // Чтение не пересчитывает legacy-строку.
        $I->sendGET("/payroll/{$legacyId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['policyId' => null, 'breakdown' => null]]);

        // Ручной пересчёт calculated legacy-строки сохраняет снимок.
        $this->ensureCalendar($I, (int) substr((string) $legacy['periodEnd'], 0, 4));
        $this->ensurePolicyForDate($I, (string) $legacy['periodEnd']);
        $I->sendPOST("/payroll/{$legacyId}/recalculate");
        $I->seeResponseCodeIs(HttpCode::OK);
        $recalculated = json_decode($I->grabResponse(), true)['data'] ?? [];
        $I->assertNotNull($recalculated['policyId'] ?? null);
        $I->assertNotNull($recalculated['breakdown'] ?? null);
    }

    public function payrollAdjustmentsAreValidationProtected(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Валидация Корректировок']);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/adjustments', [
            'employeeId' => $employeeId,
            'period' => '2026-09-10',
            'kind' => 'bad',
            'amount' => 0,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/payroll/adjustments', [
            'employeeId' => 999999999,
            'period' => '2026-09-10',
            'kind' => 'bonus',
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->purgeEmployee($I, $employeeId);
    }

    public function salary150kHireNov2026DecemberAccrualAndDebtAre150k(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Оклад 150 тысяч',
            'salary' => 15000000,
            'hireDate' => '2026-11-01',
            'currency' => 'RUB',
        ]);

        $november = $this->createPayroll($I, $employeeId, '2026-11-01', '2026-11-30');
        $december = $this->createPayroll($I, $employeeId, '2026-12-01', '2026-12-31');

        $I->sendGET('/payroll/' . $november);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 15000000,
            'ndfl' => 1950000,
            'netAmount' => 13050000,
            'payableAmount' => 13050000,
            'paidAmount' => 0,
            'remainingAmount' => 13050000,
        ]]);

        $I->sendGET('/payroll/' . $december);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'periodStart' => '2026-12-01',
            'periodEnd' => '2026-12-31',
            'grossAmount' => 15000000,
            'ndfl' => 1950000,
            'netAmount' => 13050000,
            'payableAmount' => 13050000,
            'paidAmount' => 0,
            'remainingAmount' => 13050000,
        ]]);

        $I->sendGET('/payroll/debts', [
            'employeeId' => $employeeId,
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'total' => 1,
            'totalsByCurrency' => [[
                'currency' => 'RUB',
                'accrued' => 13050000,
                'paid' => 0,
                'remaining' => 13050000,
                'grossAccrued' => 15000000,
                'grossPaid' => 0,
                'grossRemaining' => 15000000,
            ]],
        ]]);
        $decemberDebt = $I->grabDataFromResponseByJsonPath('$.data.items[0]')[0] ?? [];
        Assert::assertSame('2026-12-01', $decemberDebt['periodStart'] ?? null);
        Assert::assertSame(13050000, $decemberDebt['accruedAmount'] ?? null);
        Assert::assertSame(13050000, $decemberDebt['remainingAmount'] ?? null);
        Assert::assertSame(15000000, $decemberDebt['grossAmount'] ?? null);
        Assert::assertSame(15000000, $decemberDebt['grossRemainingAmount'] ?? null);

        $I->sendGET('/payroll/employees/' . $employeeId . '/history');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'totalsByCurrency' => [[
                'currency' => 'RUB',
                'accrued' => 26100000,
                'paid' => 0,
                'remaining' => 26100000,
                'grossAccrued' => 30000000,
                'grossPaid' => 0,
                'grossRemaining' => 30000000,
            ]],
            'total' => 2,
        ]]);

        $this->purgeEmployee($I, $employeeId);
    }

    public function partialPayrollPayoutsFifoAndDebtReport(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Частичная Выплата', 'salary' => 1000000]);
        $january = $this->createPayroll($I, $employeeId, '2026-01-01', '2026-01-31');
        $february = $this->createPayroll($I, $employeeId, '2026-02-01', '2026-02-28');
        $walletId = $this->createWallet($I, 'Зарплатный ' . $this->token());

        $I->sendGET('/payroll/debts?employeeId=' . $employeeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 2]]);
        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0] ?? [];
        Assert::assertCount(2, $items);
        Assert::assertSame(1740000, array_sum(array_column($items, 'remainingAmount')));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/' . $january . '/pay', [
            'walletId' => $walletId,
            'date' => '2026-01-31',
            'amount' => 400000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'partially_paid',
            'paidAmount' => 400000,
            'remainingAmount' => 470000,
        ]]);

        // Выплата 1 200 000 закрывает остаток января и часть февраля по FIFO.
        $I->sendPOST('/payroll/' . $february . '/pay', [
            'walletId' => $walletId,
            'date' => '2026-02-28',
            'amount' => 1200000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'partially_paid',
            'paidAmount' => 730000,
            'remainingAmount' => 140000,
        ]]);

        $I->sendGET('/payroll/' . $january);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'paid',
            'paidAmount' => 870000,
            'remainingAmount' => 0,
        ]]);

        $I->sendGET('/payroll/debts?employeeId=' . $employeeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);
        $debtItems = $I->grabDataFromResponseByJsonPath('$.data.items')[0] ?? [];
        Assert::assertSame(140000, array_sum(array_column($debtItems, 'remainingAmount')));

        // Переплата сверх общего долга отклоняется.
        $I->sendPOST('/payroll/' . $february . '/pay', [
            'walletId' => $walletId,
            'amount' => 140001,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Полное погашение остатка.
        $I->sendPOST('/payroll/' . $february . '/pay', [
            'walletId' => $walletId,
            'date' => '2026-03-01',
            'amount' => 140000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'paid',
            'paidAmount' => 870000,
            'remainingAmount' => 0,
        ]]);

        $I->sendGET('/payroll/debts?employeeId=' . $employeeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 0, 'items' => []]]);

        $this->purgeEmployee($I, $employeeId);
    }

    public function employeePayrollHistoryShowsAccrualsPaymentsAndTotals(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'История Выплат', 'salary' => 1000000]);
        $payrollId = $this->createPayroll($I, $employeeId, '2026-01-01', '2026-01-31');
        $walletId = $this->createWallet($I, 'История ' . $this->token());

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/' . $payrollId . '/pay', [
            'walletId' => $walletId,
            'date' => '2026-01-31',
            'amount' => 400000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/payroll/employees/' . $employeeId . '/history?perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'employee' => ['id' => $employeeId, 'fullName' => 'История Выплат'],
                'totalsByCurrency' => [['currency' => 'RUB', 'accrued' => 870000, 'paid' => 400000, 'remaining' => 470000]],
                'total' => 2,
                'page' => 1,
                'perPage' => 1,
                'pages' => 2,
            ],
        ]);
        $firstItems = $I->grabDataFromResponseByJsonPath('$.data.items')[0] ?? [];
        Assert::assertCount(1, $firstItems);
        Assert::assertSame('payment', $firstItems[0]['type'] ?? null);
        Assert::assertSame(400000, $firstItems[0]['amount'] ?? null);

        $I->sendGET('/payroll/employees/' . $employeeId . '/history?page=2&perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $secondItems = $I->grabDataFromResponseByJsonPath('$.data.items')[0] ?? [];
        Assert::assertCount(1, $secondItems);
        Assert::assertSame('accrual', $secondItems[0]['type'] ?? null);
        Assert::assertSame('payroll', $secondItems[0]['sourceType'] ?? null);
        Assert::assertSame('Начисление', $secondItems[0]['sourceLabel'] ?? null);

        $I->sendGET('/payroll/employees/' . $employeeId . '/history?perPage=0');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/payroll/employees/999999999/history');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendGET('/payroll/employees/' . $employeeId . '/history');
        $I->seeResponseCodeIs(HttpCode::OK);

        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendGET('/payroll/employees/' . $employeeId . '/history');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/' . $payrollId . '/pay', [
            'walletId' => $walletId,
            'date' => '2026-02-01',
            'amount' => 470000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->purgeEmployee($I, $employeeId);
    }

    public function employeePayrollSettingsAndSelfPaidNdfl(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($admin);

        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Самозанятый НДФЛ',
            'salary' => 3500000,
            'hireDate' => '2026-12-01',
            'ndflPayer' => 'employee',
            'payoutFrequency' => 'twice_monthly',
            'paymentDay' => 10,
            'paymentDay2' => 25,
        ]);

        $I->sendGET('/employees/' . $employeeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'ndflPayer' => 'employee',
            'payoutFrequency' => 'twice_monthly',
            'paymentDay' => 10,
            'paymentDay2' => 25,
            'paymentWeekday' => null,
        ]]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/employees/' . $employeeId, [
            'payoutFrequency' => 'weekly',
            'paymentWeekday' => 3,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'payoutFrequency' => 'weekly',
            'paymentWeekday' => 3,
            'paymentDay2' => null,
        ]]);

        $I->sendPATCH('/employees/' . $employeeId, [
            'payoutFrequency' => 'twice_monthly',
            'paymentDay' => 15,
            'paymentDay2' => 15,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $payrollId = $this->createPayroll($I, $employeeId, '2026-12-01', '2026-12-31');
        $I->sendGET('/payroll/' . $payrollId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 3500000,
            'ndfl' => 0,
            'netAmount' => 3500000,
            'payableAmount' => 3500000,
        ]]);

        $this->purgeEmployee($I, $employeeId);
    }

    public function salaryChangeSyncsActiveMainContractAndReport(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($admin);

        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Синхронизация Оклада',
            'salary' => 6000000,
            'hireDate' => '2026-12-01',
            'currency' => 'RUB',
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/employees/{$employeeId}/contracts", [
            'number' => 'ТД-СИНХ-1',
            'type' => 'main',
            'startDate' => '2026-12-01',
            'position' => 'Специалист',
            'salaryKopecks' => 6000000,
            'status' => 'active',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $mainContractId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        // Дополнительный договор не должен меняться при синхронизации оклада.
        $I->sendPOST("/employees/{$employeeId}/contracts", [
            'number' => 'ТД-СИНХ-2',
            'type' => 'part_time',
            'startDate' => '2026-12-01',
            'position' => 'Специалист',
            'salaryKopecks' => 500000,
            'status' => 'draft',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $extraContractId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $payrollId = $this->createPayroll($I, $employeeId, '2026-12-01', '2026-12-31');
        $I->sendGET('/payroll/' . $payrollId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['grossAmount' => 6000000, 'ndfl' => 780000, 'netAmount' => 5220000, 'payableAmount' => 5220000]]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/employees/' . $employeeId, ['salary' => 3500000]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['salary' => 3500000]]);

        $I->sendGET('/payroll/' . $payrollId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 3500000,
            'ndfl' => 455000,
            'netAmount' => 3045000,
            'payableAmount' => 3045000,
            'salaryStale' => false,
            'breakdown' => ['salarySource' => ['type' => 'contract', 'baseMonthlyKopecks' => 3500000]],
        ]]);

        $I->sendGET("/employees/{$employeeId}/contracts");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            ['id' => $mainContractId, 'type' => 'main', 'status' => 'active', 'salaryKopecks' => 3500000],
            ['id' => $extraContractId, 'type' => 'part_time', 'status' => 'draft', 'salaryKopecks' => 500000],
        ]]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/' . $payrollId . '/recalculate');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 3500000,
            'ndfl' => 455000,
            'netAmount' => 3045000,
            'payableAmount' => 3045000,
            'breakdown' => ['salarySource' => ['type' => 'contract', 'baseMonthlyKopecks' => 3500000]],
        ]]);

        $I->sendGET('/reports/payroll?from=2026-12-01&to=2026-12-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'paymentsCount' => 1,
            'gross' => 3500000,
            'net' => 3045000,
            'payable' => 3045000,
            'byEmployee' => [[
                'employeeId' => $employeeId,
                'gross' => 3500000,
                'net' => 3045000,
                'payable' => 3045000,
            ]],
        ]);

        $this->purgeEmployee($I, $employeeId);
    }

    public function payrollConsiderAbsencesFlagPersistsAndRecalculates(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');

        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Флаг отсутствий',
            'salary' => 1000000,
            'hireDate' => '2026-12-01',
            'currency' => 'RUB',
        ]);
        $this->ensureStatutory($I, '2026-12-01');

        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-12-01',
            'periodEnd' => '2026-12-31',
            'considerAbsences' => false,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $paymentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => [
            'breakdown' => ['absenceAccounting' => 'ignore'],
        ]]);

        // PATCH флага пересчитывает начисление и сохраняет режим «учитывать».
        $I->sendPATCH('/payroll/' . $paymentId, ['considerAbsences' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'breakdown' => ['absenceAccounting' => 'consider'],
        ]]);

        // Пересчёт без явного флага сохраняет ранее выбранный режим.
        $I->sendPOST('/payroll/' . $paymentId . '/recalculate', ['considerAbsences' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'breakdown' => ['absenceAccounting' => 'ignore'],
        ]]);
        $I->sendPOST('/payroll/' . $paymentId . '/recalculate');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'breakdown' => ['absenceAccounting' => 'ignore'],
        ]]);

        $this->purgeEmployee($I, $employeeId);
    }


    public function recalculateWithoutBodySucceeds(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($token);

        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Пересчёт без тела',
            'salary' => 1000000,
            'hireDate' => '2026-12-01',
            'currency' => 'RUB',
        ]);
        $paymentId = $this->createPayroll($I, $employeeId, '2026-12-01', '2026-12-31');

        // Браузерный POST без тела и без Content-Type: getParsedBody() возвращает null.
        $I->deleteHeader('Content-Type');
        $I->sendPOST('/payroll/' . $paymentId . '/recalculate');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['id' => $paymentId]]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $this->purgeEmployee($I, $employeeId);
    }

    public function payrollDealKpiNoUserLinkWarning(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');

        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'KPI без пользователя',
            'salary' => 1000000,
            'hireDate' => '2026-12-01',
            'currency' => 'RUB',
        ]);

        $I->sendPUT("/payroll/profiles/{$employeeId}", ['dealKpiRateBps' => 500]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['dealKpiRateBps' => 500]]);

        $this->ensureStatutory($I, '2026-12-01');
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-12-01',
            'periodEnd' => '2026-12-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $paymentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/payroll/' . $paymentId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1000000,
            'breakdown' => ['dealKpi' => [
                'rateBps' => 500,
                'noUserLink' => true,
                'amountKopecks' => 0,
                'dealsCount' => 0,
            ]],
        ]]);
        $response = json_decode($I->grabResponse(), true);
        $I->assertContains('deal_kpi_no_user_link', $response['data']['breakdown']['warnings'] ?? []);

        $this->purgeEmployee($I, $employeeId);
    }

    public function payrollDebtsEmployeesAggregationAndDetail(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');

        $fullName = 'Долги по сотруднику ' . $this->token();
        $employeeId = $this->makeEmployee($I, [
            'fullName' => $fullName,
            'salary' => 1000000,
            'hireDate' => '2026-12-01',
            'currency' => 'RUB',
        ]);
        $this->createPayroll($I, $employeeId, '2026-12-01', '2026-12-31');

        $I->sendGET('/payroll/debts/employees?employeeId=' . $employeeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'total' => 1,
                'documentsTotal' => 1,
                'items' => [[
                    'employeeId' => $employeeId,
                    'documentsCount' => 1,
                    'remainingAmount' => 870000,
                    'grossAccruedAmount' => 1000000,
                    'grossPaidAmount' => 0,
                    'grossRemainingAmount' => 1000000,
                    'currency' => 'RUB',
                ]],
                'totalsByCurrency' => [[
                    'currency' => 'RUB',
                    'accrued' => 870000,
                    'paid' => 0,
                    'remaining' => 870000,
                    'grossAccrued' => 1000000,
                    'grossPaid' => 0,
                    'grossRemaining' => 1000000,
                ]],
            ],
        ]);

        $I->sendGET('/payroll/debts/employees?employeeId=' . $employeeId . '&display=gross&sort=accrued&order=desc');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/payroll/debts/employees/' . $employeeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'employee' => ['id' => $employeeId, 'fullName' => $fullName],
                'summary' => [
                    'documentsCount' => 1,
                    'remainingAmount' => 870000,
                    'grossAccruedAmount' => 1000000,
                    'grossRemainingAmount' => 1000000,
                ],
            ],
        ]);
        $I->seeResponseContainsJson(['data' => ['documents' => [[
            'grossAmount' => 1000000,
            'accruedAmount' => 870000,
            'grossRemainingAmount' => 1000000,
        ]]]]);
        $I->seeResponseJsonMatchesJsonPath('$.data.documents[0]');
        $I->assertSame([], json_decode($I->grabResponse(), true)['data']['payments'] ?? null);

        $this->purgeEmployee($I, $employeeId);
    }

    public function defaultNdflPayerChangeUpdatesExistingEmployeesAndRecalculates(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');

        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Смена плательщика ' . $this->token(),
            'salary' => 1000000,
            'hireDate' => '2026-12-01',
            'currency' => 'RUB',
        ]);
        $paymentId = $this->createPayroll($I, $employeeId, '2026-12-01', '2026-12-31');

        $I->sendPATCH('/settings/payroll.default_ndfl_payer', ['value' => 'employee']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/employees/' . $employeeId);
        $I->seeResponseContainsJson(['data' => ['ndflPayer' => 'employee']]);

        $I->sendGET('/payroll/' . $paymentId);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1000000,
            'ndfl' => 0,
            'netAmount' => 1000000,
            'payableAmount' => 1000000,
            'remainingAmount' => 1000000,
        ]]);

        $I->sendDELETE('/settings/payroll.default_ndfl_payer');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/employees/' . $employeeId);
        $I->seeResponseContainsJson(['data' => ['ndflPayer' => 'company']]);

        $I->sendGET('/payroll/' . $paymentId);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1000000,
            'ndfl' => 130000,
            'netAmount' => 870000,
            'payableAmount' => 870000,
            'remainingAmount' => 870000,
        ]]);

        $this->purgeEmployee($I, $employeeId);
    }

    /**
         * @param array<string, mixed> $fields
         */
    private function makeEmployee(ApiTester $I, array $fields = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employees', $fields + [
            'fullName' => 'Сотрудник ' . $this->token(),
            'position' => 'Специалист',
            'hireDate' => '2025-01-01',
            'salary' => 1000000,
            'currency' => 'RUB',
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createPayroll(ApiTester $I, int $employeeId, string $from, string $to): int
    {
        $this->ensureStatutory($I, $from);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => $from,
            'periodEnd' => $to,
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createWallet(ApiTester $I, string $name, string $currency = 'RUB'): int
    {
        $I->sendPOST('/wallets', ['name' => $name, 'currency' => $currency]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createCategory(ApiTester $I, string $type, string $name): int
    {
        $I->sendPOST('/categories', ['name' => $name, 'type' => $type]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * Подчистка начислений сотрудника: операции выплат и неначисленные/аннулированные
     * начисления удаляются через API, выплаченные начисления и карточка сотрудника —
     * консольной командой payroll:clear (вызывается в `_after`).
     */
    private function purgeEmployee(ApiTester $I, int $id): void
    {
        $I->sendGET('/payroll?employeeId=' . $id . '&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);

        foreach ($I->grabDataFromResponseByJsonPath('$.data.items[*].id') as $paymentId) {
            $payment = (int) $paymentId;
            $I->sendGET("/payroll/{$payment}");

            $status = (string) ($I->grabDataFromResponseByJsonPath('$.data.status')[0] ?? '');
            $transactionId = (int) ($I->grabDataFromResponseByJsonPath('$.data.transactionId')[0] ?? 0);

            if ($transactionId > 0) {
                $this->deletePayrollTransaction($I, $transactionId);
            }

            if ($status === 'paid') {
                continue;
            }

            $I->sendDELETE("/payroll/{$payment}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    private function deletePayrollTransaction(ApiTester $I, int $transactionId): void
    {
        $I->sendDELETE("/transactions/{$transactionId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function ensureStatutory(ApiTester $I, string $date): void
    {
        $year = (int) substr($date, 0, 4);
        $this->ensurePolicyForDate($I, $date);
        $this->ensureCalendar($I, $year);
    }

    /** @var array<int, bool> */
    private static array $ensuredCalendars = [];

    private function ensureCalendar(ApiTester $I, int $year): void
    {
        if (isset(self::$ensuredCalendars[$year])) {
            return;
        }

        $days = [];
        $cursor = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        while ($cursor <= $end) {
            $days[] = [
                'date' => $cursor->format('Y-m-d'),
                'isWorking' => true,
                'note' => null,
            ];
            $cursor = $cursor->modify('+1 day');
        }

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT("/payroll/calendars/{$year}", ['days' => $days]);
        $I->seeResponseCodeIs(HttpCode::OK);
        self::$ensuredCalendars[$year] = true;
    }

    private function ensurePolicyForDate(ApiTester $I, string $date, ?array $config = null): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/payroll/policies');
        $I->seeResponseCodeIs(HttpCode::OK);
        $items = json_decode($I->grabResponse(), true)['data'] ?? [];

        $effective = substr($date, 0, 4) . '-01-01';
        $activeExists = false;
        $sameDateId = null;
        foreach ($items as $policy) {
            if (($policy['status'] ?? '') === 'active' && (string) ($policy['effectiveFrom'] ?? '') <= $date) {
                $activeExists = true;
            }
            if (($policy['effectiveFrom'] ?? '') === $effective) {
                $sameDateId = (int) $policy['id'];
            }
        }

        if ($config === null && $activeExists) {
            return;
        }

        $payload = [
            'name' => 'Тестовая политика ' . substr($date, 0, 4),
            'effectiveFrom' => $effective,
            'status' => 'active',
            'config' => $config ?? $this->basePolicyConfig(),
        ];
        if ($sameDateId !== null) {
            $I->sendPATCH("/payroll/policies/{$sameDateId}", $payload);
            $I->seeResponseCodeIs(HttpCode::OK);
        } else {
            $I->sendPOST('/payroll/policies', $payload);
            $I->seeResponseCodeIs(HttpCode::CREATED);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function basePolicyConfig(): array
    {
        return [
            'ndflBrackets' => [
                ['upToKopecks' => 240000000, 'rateBps' => 1300],
                ['upToKopecks' => 500000000, 'rateBps' => 1500],
                ['upToKopecks' => 2000000000, 'rateBps' => 1800],
                ['upToKopecks' => null, 'rateBps' => 2200],
            ],
            'contributionBaseLimitKopecks' => 222500000,
            'contributionTariffs' => [
                ['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510],
            ],
            'mrotKopecks' => 0,
            'districtCoefficientBps' => 10000,
            'nonResidentNdflBps' => 3000,
        ];
    }

    private function deleteWallet(ApiTester $I, int $id): void
    {
        $I->sendDELETE("/wallets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function token(): string
    {
        return bin2hex(random_bytes(4));
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
    public function salaryChangeRecalculatesOpenAccrualsAndIgnoresStaffUnit(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');

        $employeeId = $this->makeEmployee($I, [
            'fullName' => 'Штатная Ставка',
            'salary' => 3500000,
            'hireDate' => '2026-01-01',
            'currency' => 'RUB',
        ]);

        $I->sendPOST('/staff-positions', [
            'name' => 'Инженер',
            'code' => 'SP-' . bin2hex(random_bytes(4)),
            'salaryMinKopecks' => 12000000,
            'salaryMaxKopecks' => 12000000,
            'rate' => '1.00',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $positionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/staff-units', [
            'positionId' => $positionId,
            'employeeId' => $employeeId,
            'rate' => '0.25',
            'startDate' => '2026-01-01',
            'salaryKopecks' => 12000000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $unitId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $januaryId = $this->createPayroll($I, $employeeId, '2026-01-01', '2026-01-31');
        $februaryId = $this->createPayroll($I, $employeeId, '2026-02-01', '2026-02-28');

        $I->sendGET('/payroll/' . $januaryId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 3500000,
            'ndfl' => 455000,
            'netAmount' => 3045000,
            'payableAmount' => 3045000,
            'salaryStale' => false,
            'breakdown' => ['salarySource' => [
                'type' => 'employee.salary',
                'baseMonthlyKopecks' => 3500000,
            ]],
        ]]);

        $walletId = $this->createWallet($I, 'Штатная ставка ' . $this->token());
        $I->sendPOST('/payroll/' . $januaryId . '/pay', [
            'walletId' => $walletId,
            'date' => '2026-01-31',
            'amount' => 3045000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPATCH('/employees/' . $employeeId, ['salary' => 5000000]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/payroll/' . $januaryId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'paid',
            'grossAmount' => 3500000,
            'ndfl' => 455000,
            'netAmount' => 3045000,
            'payableAmount' => 3045000,
            'paidAmount' => 3045000,
        ]]);

        $I->sendGET('/payroll/' . $februaryId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'calculated',
            'grossAmount' => 5000000,
            'ndfl' => 650000,
            'netAmount' => 4350000,
            'payableAmount' => 4350000,
            'salaryStale' => false,
            'breakdown' => ['salarySource' => [
                'type' => 'employee.salary',
                'baseMonthlyKopecks' => 5000000,
            ]],
        ]]);

        $I->sendDELETE('/staff-units/' . $unitId);
        $this->purgeEmployee($I, $employeeId);
    }

}
