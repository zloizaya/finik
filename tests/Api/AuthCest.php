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

use function bin2hex;
use function implode;
use function random_bytes;

final class AuthCest
{
    public function loginSuccess(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);
        $I->seeResponseJsonMatchesJsonPath('$.data.token');
    }

    public function loginSetsHttpOnlyAuthCookie(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $cookie = implode("\n", (array) $I->grabHttpHeader('Set-Cookie', false));
        Assert::assertStringContainsString('finik_auth_token=', $cookie);
        Assert::assertStringContainsString('HttpOnly', $cookie);
        Assert::assertStringContainsString('SameSite=Strict', $cookie);
        Assert::assertStringContainsString('Path=/', $cookie);
        // В test-окружении Secure не ставится (стенд по http).
        Assert::assertStringNotContainsString('Secure', $cookie);
    }

    public function cookieAuthenticatesWithoutBearerHeader(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = $I->grabDataFromResponseByJsonPath('$.data.token')[0];

        // Без Authorization — только cookie, как у браузера.
        $I->deleteHeader('Authorization');
        $I->haveHttpHeader('Cookie', 'finik_auth_token=' . $token);
        $I->sendGet('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);

        $I->deleteHeader('Cookie');
    }

    public function logoutClearsAuthCookie(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'manager@finik.local', 'password' => 'mng123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = $I->grabDataFromResponseByJsonPath('$.data.token')[0];

        $I->deleteHeader('Authorization');
        $I->haveHttpHeader('Cookie', 'finik_auth_token=' . $token);
        $I->sendPost('/auth/tokens/revoke');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertStringContainsString(
            'finik_auth_token=; Path=/; Max-Age=0',
            implode("\n", (array) $I->grabHttpHeader('Set-Cookie', false)),
        );

        // Токен отозван — cookie с тем же значением больше не работает.
        $I->sendGet('/auth/me');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);

        $I->deleteHeader('Cookie');
    }

    public function csrfRejectsCrossSitePost(ApiTester $I): void
    {
        $I->haveHttpHeader('Origin', 'https://evil.example');
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->deleteHeader('Origin');
    }

    public function csrfRejectsCrossSiteSecFetchSite(ApiTester $I): void
    {
        $I->haveHttpHeader('Sec-Fetch-Site', 'cross-site');
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->deleteHeader('Sec-Fetch-Site');
    }

    public function csrfAllowsSameOriginPost(ApiTester $I): void
    {
        // Host тестового сервера — 127.0.0.1:8080; Origin с тем же хостом проходит.
        $I->haveHttpHeader('Origin', 'http://127.0.0.1:8080');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->deleteHeader('Origin');
    }

    public function csrfHonorsXForwardedHostFromProxy(ApiTester $I): void
    {
        // Симуляция прокси Next.js: Host = app:80 (docker), браузерный Origin
        // localhost — совпадает с X-Forwarded-Host, проброшенным прокси.
        $I->haveHttpHeader('Host', 'app:80');
        $I->haveHttpHeader('X-Forwarded-Host', 'localhost');
        $I->haveHttpHeader('Origin', 'http://localhost');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->deleteHeader('Host');
        $I->deleteHeader('X-Forwarded-Host');
        $I->deleteHeader('Origin');
    }

    public function csrfAllowsRequestsWithoutOrigin(ApiTester $I): void
    {
        // API-клиенты (curl, Postman, Codeception) Origin не шлют — CSRF не мешает.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function csrfDoesNotApplyToGetRequests(ApiTester $I): void
    {
        $I->haveHttpHeader('Origin', 'https://evil.example');
        $I->sendGet('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->deleteHeader('Origin');
    }

    public function loginInvalidPasswordFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'wrong-password']);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function loginMissingCredentialsFail(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function meReturnsCurrentUser(ApiTester $I): void
    {
        $I->sendGet('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);
        $I->seeResponseJsonMatchesJsonPath('$.data.userId');
        $I->seeResponseJsonMatchesJsonPath('$.data.email');
    }

    public function updateProfileSuccess(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPatch('/auth/me', [
            'firstName' => 'Иван',
            'lastName' => 'Иванов',
            'middleName' => 'Иванович',
            'phone' => '+7 900 123-45-67',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'firstName' => 'Иван',
                'lastName' => 'Иванов',
                'middleName' => 'Иванович',
                'phone' => '+7 900 123-45-67',
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.data.email');

        $I->sendPatch('/auth/me', [
            'firstName' => null,
            'lastName' => null,
            'middleName' => null,
            'phone' => null,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateProfileInvalidEmailFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPatch('/auth/me', ['email' => 'not-an-email']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function updateProfileCannotClearEmail(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPatch('/auth/me', ['email' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function updateProfileClearsEmptyString(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPatch('/auth/me', ['firstName' => 'Петр']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPatch('/auth/me', ['firstName' => '']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['firstName' => null]]);
    }

    public function updateProfilePartialBodyAllowed(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPatch('/auth/me', ['phone' => '+7 111 222-33-44']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['phone' => '+7 111 222-33-44']]);

        $I->sendPatch('/auth/me', ['phone' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateProfileKeepsFieldsMissingFromBody(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPatch('/auth/me', [
            'firstName' => 'Анна',
            'lastName' => 'Аннова',
            'middleName' => 'Петровна',
            'phone' => '+7 900 555-66-77',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Меняем только телефон — ФИО обязано сохраниться (частичное обновление).
        $I->sendPatch('/auth/me', ['phone' => '+7 900 888-99-00']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'firstName' => 'Анна',
                'lastName' => 'Аннова',
                'middleName' => 'Петровна',
                'phone' => '+7 900 888-99-00',
            ],
        ]);

        // Явная пустая строка по-прежнему очищает поле.
        $I->sendPatch('/auth/me', [
            'firstName' => '',
            'lastName' => '',
            'middleName' => '',
            'phone' => '',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'firstName' => null,
                'lastName' => null,
                'middleName' => null,
                'phone' => null,
            ],
        ]);

        // Возвращаем профиль демо-админа (общая БД прогонов).
        $I->sendPatch('/auth/me', [
            'firstName' => 'Алексей',
            'lastName' => 'Абрамов',
            'middleName' => 'Викторович',
            'phone' => '+7 900 100-10-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function logoutInvalidatesToken(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'manager@finik.local', 'password' => 'mng123']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $token = $I->grabDataFromResponseByJsonPath("$.data.token")[0] ?? null;

        $I->amBearerAuthenticated($token);
        $I->sendGet('/wallets');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPost('/auth/tokens/revoke');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);

        $I->sendGet('/wallets');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function revokeInvalidTokenFails(ApiTester $I): void
    {
        $I->amBearerAuthenticated('non-existing-token');
        $I->sendPost('/auth/tokens/revoke');
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function protectedRouteWithoutTokenUnauthorized(ApiTester $I): void
    {
        $I->amBearerAuthenticated('invalid-token');
        $I->sendGet('/wallets');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function forbiddenForRoleWithoutPermission(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'accountant@finik.local', 'password' => 'acc123']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $token = $I->grabDataFromResponseByJsonPath("$.data.token")[0] ?? null;

        $I->amBearerAuthenticated($token);
        $I->sendGet('/wallets');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function usersListsAllUsers(ApiTester $I): void
    {
        $I->sendGet('/users');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);
        $I->seeResponseContainsJson([
            'data' => [
                ['userId' => '1', 'email' => 'admin@finik.local'],
                ['userId' => '2', 'email' => 'manager@finik.local'],
                ['userId' => '3', 'email' => 'accountant@finik.local'],
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.data[0].lastName');
    }

    public function usersListRequiresAuth(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGet('/users');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function rootRouteIsPublic(ApiTester $I): void
    {
        $I->sendGet('/');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    /**
     * Rate limiting входа: 5 неудач на пару email+ip за 15 минут → 429
     * с Retry-After. Используется одноразовый e-mail, чтобы не заблокировать
     * admin для остальных тестов общего БД.
     */
    public function loginRateLimitedAfterTooManyFailures(ApiTester $I): void
    {
        $email = 'rl-' . bin2hex(random_bytes(8)) . '@test.local';
        $I->haveHttpHeader('Content-Type', 'application/json');

        for ($i = 0; $i < 5; $i++) {
            $I->sendPost('/auth/tokens', ['email' => $email, 'password' => 'wrong-password']);
            $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        }

        $I->sendPost('/auth/tokens', ['email' => $email, 'password' => 'wrong-password']);
        $I->seeResponseCodeIs(HttpCode::TOO_MANY_REQUESTS);
        $I->seeResponseContainsJson(['status' => 'failed']);
        $I->seeHttpHeader('Retry-After');

        // Другая пара email+ip не затронута — admin логинится как обычно.
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);

        exec('php ' . dirname(__DIR__, 2) . '/yii login-attempts:purge --email=' . escapeshellarg($email) . ' 2>&1');
    }
    public function changePasswordRevokesSessionsAndAllowsRelogin(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $adminToken = $I->grabDataFromResponseByJsonPath('$.data.token')[0];

        $email = 'password-test-' . bin2hex(random_bytes(4)) . '@finik.local';
        $oldPassword = 'oldpass123';
        $newPassword = 'newpass456';

        $I->amBearerAuthenticated($adminToken);
        $I->sendPost('/users', ['email' => $email, 'password' => $oldPassword]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $userId = (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];

        // Вход новым пользователем.
        $I->deleteHeader('Authorization');
        $I->sendPost('/auth/tokens', ['email' => $email, 'password' => $oldPassword]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $userToken = $I->grabDataFromResponseByJsonPath('$.data.token')[0];

        // Неверный текущий пароль — 422 (не 401, чтобы не сбрасывать сессию), сессия жива.
        $I->amBearerAuthenticated($userToken);
        $I->sendPatch('/auth/me/password', [
            'currentPassword' => 'wrong-password',
            'newPassword' => $newPassword,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGet('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);

        // Короткий новый пароль — 422.
        $I->sendPatch('/auth/me/password', [
            'currentPassword' => $oldPassword,
            'newPassword' => '12345',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Успешная смена — все сессии отозваны.
        $I->sendPatch('/auth/me/password', [
            'currentPassword' => $oldPassword,
            'newPassword' => $newPassword,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['passwordChanged' => true]]);
        $I->sendGet('/auth/me');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);

        // Старый пароль больше не работает, новый — работает.
        $I->deleteHeader('Authorization');
        $I->sendPost('/auth/tokens', ['email' => $email, 'password' => $oldPassword]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->sendPost('/auth/tokens', ['email' => $email, 'password' => $newPassword]);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Чистим тестового пользователя.
        $I->deleteHeader('Authorization');
        $I->amBearerAuthenticated($adminToken);
        $I->sendDelete('/users/' . $userId);
        $I->seeResponseCodeIsSuccessful();
    }

    public function changePasswordRequiresAuthentication(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Authorization');
        $I->sendPatch('/auth/me/password', [
            'currentPassword' => 'secret123',
            'newPassword' => 'newpass456',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

}