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

/**
 * Привязка сотрудников к системным пользователям (admin-only).
 */
final class EmployeeUserMappingCest
{
    public function adminMapsAndUnmapsUser(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, 'Привязка Сотрудник');
        $userId = $this->makeUser($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT("/employees/{$employeeId}/user", ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $employeeId,
                'userId' => $userId,
                'userEmail' => $this->userEmail,
            ],
        ]);

        $I->sendGET("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'userId' => $userId,
                'userName' => 'Пользователь Тест',
                'userEmail' => $this->userEmail,
            ],
        ]);

        $I->sendGET('/employees?search=Привязка Сотрудник');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    [
                        'id' => $employeeId,
                        'userId' => $userId,
                        'userName' => 'Пользователь Тест',
                        'userEmail' => $this->userEmail,
                    ],
                ],
            ],
        ]);

        $I->sendPUT("/employees/{$employeeId}/user", ['userId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['userId' => null, 'userName' => null, 'userEmail' => null],
        ]);

        $this->cleanup($I, $employeeId, $userId);
    }

    public function accountantAndManagerCannotChangeMapping(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, 'Права Сотрудник');
        $userId = $this->makeUser($I);
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');

        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendPUT("/employees/{$employeeId}/user", ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendPUT("/employees/{$employeeId}/user", ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated($adminToken);
        $this->cleanup($I, $employeeId, $userId);
    }

    public function duplicateUserMappingIsRejected(ApiTester $I): void
    {
        $firstEmployeeId = $this->makeEmployee($I, 'Первый Сотрудник');
        $secondEmployeeId = $this->makeEmployee($I, 'Второй Сотрудник');
        $userId = $this->makeUser($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT("/employees/{$firstEmployeeId}/user", ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPUT("/employees/{$secondEmployeeId}/user", ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson([
            'error_data' => [
                'code' => 'EMPLOYEE_USER_ALREADY_MAPPED',
                'employee' => [
                    'id' => $firstEmployeeId,
                    'fullName' => 'Первый Сотрудник',
                ],
            ],
        ]);

        $this->cleanup($I, $firstEmployeeId, $userId);
        $I->sendDELETE("/employees/{$secondEmployeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function terminatedEmployeeAssignmentIsRejectedButUnassignAllowed(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, 'Уволенный Сотрудник');
        $userId = $this->makeUser($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/employees/{$employeeId}/terminate", ['terminationDate' => '2026-06-30']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPUT("/employees/{$employeeId}/user", ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson([
            'error_data' => ['code' => 'EMPLOYEE_TERMINATED'],
        ]);

        $I->sendPUT("/employees/{$employeeId}/user", ['userId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['userId' => null]]);

        $this->cleanup($I, $employeeId, $userId);
    }

    public function malformedBodyIsRejected(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, 'Валидация Сотрудник');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT("/employees/{$employeeId}/user", []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPUT("/employees/{$employeeId}/user", ['userId' => 'not-a-number']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPUT("/employees/{$employeeId}/user", ['userId' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPUT('/employees/999999999/user', ['userId' => 1]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPUT("/employees/{$employeeId}/user", ['userId' => 999999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->cleanup($I, $employeeId, null);
    }

    public function deletingUserUnassignsEmployee(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, 'Удаление Пользователя');
        $userId = $this->makeUser($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT("/employees/{$employeeId}/user", ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/users/{$userId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['userId' => null, 'userName' => null, 'userEmail' => null],
        ]);

        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private string $userEmail = '';

    private function makeEmployee(ApiTester $I, string $fullName): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employees', [
            'fullName' => $fullName,
            'position' => 'Специалист',
            'hireDate' => '2025-01-01',
            'salary' => 1000000,
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function makeUser(ApiTester $I): int
    {
        $this->userEmail = 'employee-user-' . bin2hex(random_bytes(4)) . '@example.com';

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/users', [
            'email' => $this->userEmail,
            'password' => 'secret123',
            'firstName' => 'Тест',
            'lastName' => 'Пользователь',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    private function cleanup(ApiTester $I, int $employeeId, ?int $userId): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        if ($userId !== null) {
            $I->sendDELETE("/users/{$userId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }
}
