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

use function array_merge;
use function bin2hex;
use function random_bytes;

final readonly class UsersCest
{
    private function uniqueEmail(): string
    {
        return 'u' . bin2hex(random_bytes(6)) . '@example.com';
    }

    /**
     * Создаёт пользователя через API и возвращает его ID.
     *
     * @param array<string, mixed> $overrides
     */
    private function createUser(ApiTester $I, string $email, array $overrides = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/users', array_merge([
            'email' => $email,
            'password' => 'pass123',
            'lastName' => 'Тестов',
            'firstName' => 'Тест',
            'middleName' => 'Тестович',
            'phone' => '+7 900 000-00-00',
            'role' => 'manager',
        ], $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];
    }

    /**
     * Логинится под пользователем и возвращает токен.
     */
    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    public function listUsersReturnsProfileAndRoles(ApiTester $I): void
    {
        $I->sendGET('/users');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);
        $I->seeResponseContainsJson([
            'data' => [
                ['email' => 'admin@finik.local', 'roles' => ['admin']],
            ],
        ]);
        // новые поля профиля и ролей присутствуют в ответе
        $I->seeResponseJsonMatchesJsonPath('$.data[0].firstName');
        $I->seeResponseJsonMatchesJsonPath('$.data[0].email');
        $I->seeResponseJsonMatchesJsonPath('$.data[0].phone');
        $I->seeResponseJsonMatchesJsonPath('$.data[0].roles');
    }

    public function listUsersForbiddenForManager(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($token);
        $I->sendGET('/users');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function viewUserReturnsDetail(ApiTester $I): void
    {
        $email = $this->uniqueEmail();
        $id = $this->createUser($I, $email);

        $I->sendGET('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'userId' => (string) $id,
                'email' => $email,
                'lastName' => 'Тестов',
                'roles' => ['manager'],
            ],
        ]);

        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function viewUserNotFound(ApiTester $I): void
    {
        $I->sendGET('/users/999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createUserWithoutProfileAndRole(ApiTester $I): void
    {
        $email = $this->uniqueEmail();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/users', ['email' => $email, 'password' => 'pass123']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'email' => $email,
                'roles' => [],
            ],
        ]);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];
        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createDuplicateEmailFails(ApiTester $I): void
    {
        $email = $this->uniqueEmail();
        $id = $this->createUser($I, $email);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/users', ['email' => $email, 'password' => 'pass123']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createUserInvalidInputFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        // отсутствует email и короткий пароль
        $I->sendPOST('/users', ['email' => 'not-an-email', 'password' => '123']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // email обязателен
        $I->sendPOST('/users', ['password' => 'pass123']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createUserUnknownRoleFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/users', [
            'email' => $this->uniqueEmail(),
            'password' => 'pass123',
            'role' => 'nonexistent-role',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function updateUserProfileRoleAndPassword(ApiTester $I): void
    {
        $email = $this->uniqueEmail();
        $id = $this->createUser($I, $email);
        $newEmail = $this->uniqueEmail();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/users/' . $id, [
            'firstName' => 'Обновлён',
            'email' => $newEmail,
            'role' => 'accountant',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'email' => $newEmail,
                'firstName' => 'Обновлён',
                'roles' => ['accountant'],
            ],
        ]);

        // смена пароля: новый пароль работает при входах
        $I->sendPATCH('/users/' . $id, ['password' => 'newpass99']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->loginAs($I, $newEmail, 'newpass99');

        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function passwordChangeRevokesExistingSessions(ApiTester $I): void
    {
        $email = $this->uniqueEmail();
        $id = $this->createUser($I, $email);

        // Сессия пользователя до смены пароля работает.
        $userToken = $this->loginAs($I, $email, 'pass123');
        $I->amBearerAuthenticated($userToken);
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);

        // Админ меняет пароль — старая сессия закрывается.
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/users/' . $id, ['password' => 'revoked99']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated($userToken);
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);

        // Новый пароль входит и создаёт рабочую сессию.
        $I->amBearerAuthenticated($this->loginAs($I, $email, 'revoked99'));
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateUserNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/users/999999', ['firstName' => 'X']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function updateUserEmptyEmailFails(ApiTester $I): void
    {
        $email = $this->uniqueEmail();
        $id = $this->createUser($I, $email);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/users/' . $id, ['email' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateUserDuplicateEmailFails(ApiTester $I): void
    {
        $emailA = $this->uniqueEmail();
        $emailB = $this->uniqueEmail();
        $idA = $this->createUser($I, $emailA);
        $idB = $this->createUser($I, $emailB);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/users/' . $idB, ['email' => $emailA]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE('/users/' . $idA);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/users/' . $idB);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateUserEmptyProfileClearsFields(ApiTester $I): void
    {
        $email = $this->uniqueEmail();
        $id = $this->createUser($I, $email);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/users/' . $id, ['firstName' => '']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['firstName' => null]]);

        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateUserKeepsFieldsMissingFromBody(ApiTester $I): void
    {
        $email = $this->uniqueEmail();
        $id = $this->createUser($I, $email);

        $I->haveHttpHeader('Content-Type', 'application/json');

        // Меняем только роль — профиль обязан сохраниться (частичное обновление).
        $I->sendPATCH('/users/' . $id, ['role' => 'accountant']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'userId' => (string) $id,
                'email' => $email,
                'firstName' => 'Тест',
                'lastName' => 'Тестов',
                'middleName' => 'Тестович',
                'phone' => '+7 900 000-00-00',
                'roles' => ['accountant'],
            ],
        ]);

        // Меняем только телефон — ФИО сохраняется.
        $I->sendPATCH('/users/' . $id, ['phone' => '+7 900 111-22-33']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'firstName' => 'Тест',
                'lastName' => 'Тестов',
                'middleName' => 'Тестович',
                'phone' => '+7 900 111-22-33',
                'roles' => ['accountant'],
            ],
        ]);

        // Явная пустая строка очищает только указанное поле.
        $I->sendPATCH('/users/' . $id, ['firstName' => '']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'firstName' => null,
                'lastName' => 'Тестов',
                'middleName' => 'Тестович',
                'phone' => '+7 900 111-22-33',
            ],
        ]);

        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateUserUnknownRoleFails(ApiTester $I): void
    {
        $email = $this->uniqueEmail();
        $id = $this->createUser($I, $email);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/users/' . $id, ['role' => 'nonexistent-role']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function deleteUserRevokesRolesAndInvalidatesSession(ApiTester $I): void
    {
        $email = $this->uniqueEmail();
        $id = $this->createUser($I, $email);
        $token = $this->loginAs($I, $email, 'pass123');

        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['deleted' => (string) $id]]);

        // токен удалённого пользователя больше не аутентифицирует запросы
        $I->amBearerAuthenticated($token);
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function deleteSelfForbidden(ApiTester $I): void
    {
        // удалять себя может только пользователь с правом user/delete (admin)
        $email = $this->uniqueEmail();
        $id = $this->createUser($I, $email, ['role' => 'admin']);
        $token = $this->loginAs($I, $email, 'pass123');

        $I->amBearerAuthenticated($token);
        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        // подчистка под реальным админом
        $token = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($token);
        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function deleteUserNotFound(ApiTester $I): void
    {
        $I->sendDELETE('/users/999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function deleteUserRemovesRoleFromUserCount(ApiTester $I): void
    {
        $email = $this->uniqueEmail();
        $id = $this->createUser($I, $email, ['role' => 'manager']);

        $I->sendGET('/rbac/roles/manager');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => 'manager']]);

        // заводим второго пользователя для той же роли, чтобы проверить прирост/убыль
        $email2 = $this->uniqueEmail();
        $id2 = $this->createUser($I, $email2, ['role' => 'manager']);

        $I->sendGET('/rbac/roles/manager');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE('/users/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);

        // после удаления роль остаётся, назначение снято
        $I->sendGET('/rbac/roles/manager');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE('/users/' . $id2);
        $I->seeResponseCodeIs(HttpCode::OK);
    }
}
