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

namespace App\Tests\Unit\Auth;

use App\Module\Auth\Application\Service\AuthService;
use App\Module\Auth\Domain\Entity\ApiToken;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Exception\InvalidCredentialsException;
use App\Module\Auth\Domain\Exception\InvalidCurrentPasswordException;
use App\Tests\Unit\Auth\Stub\InMemoryApiTokenRepository;
use App\Tests\Unit\Auth\Stub\InMemoryUserRepository;
use App\Tests\Unit\Auth\Stub\NoopAuditService;
use Codeception\Test\Unit;
use ReflectionProperty;

use function hash;
use function password_verify;
use function str_repeat;
use function strlen;

/**
 * AuthService: токены хранятся sha256-хешем (plaintext в БД не остаётся),
 * просроченные сессии не авторизуют и удаляются, отзыв по userId чистит
 * все сессии. API-уровень (логин/логаут через HTTP) покрыт AuthCest.
 */
final class AuthServiceTest extends Unit
{
    private const EMAIL = 'user@finik.local';
    private const PASSWORD = 'secret123';

    private InMemoryUserRepository $users;

    private InMemoryApiTokenRepository $tokens;

    private AuthService $service;

    protected function _before(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryApiTokenRepository();
        $this->service = new AuthService($this->users, $this->tokens, new NoopAuditService());
    }

    public function testLoginStoresOnlyHashNotPlaintext(): void
    {
        $this->registerUser();
        $plain = $this->login();

        $this->assertCount(1, $this->tokens->tokens);
        $stored = $this->tokens->tokens[0];

        $this->assertSame(hash('sha256', $plain), $stored->getTokenHash());
        $this->assertNotSame($plain, $stored->getTokenHash());
        $this->assertSame(64, strlen($stored->getTokenHash()));
    }

    public function testAuthenticateWithValidTokenReturnsUser(): void
    {
        $user = $this->registerUser();
        $plain = $this->login();

        $authenticated = $this->service->authenticate($plain);

        $this->assertNotNull($authenticated);
        $this->assertSame($user->getEmail(), $authenticated->getEmail());
    }

    public function testAuthenticateWithUnknownTokenReturnsNull(): void
    {
        $this->registerUser();
        $this->login();

        $this->assertNull($this->service->authenticate(str_repeat('ab', 32)));
    }

    public function testAuthenticateWithExpiredTokenReturnsNullAndDeletesRow(): void
    {
        $this->registerUser();
        $plain = $this->login();

        (new ReflectionProperty(ApiToken::class, 'expiresAt'))
            ->setValue($this->tokens->tokens[0], new \DateTimeImmutable('-1 day'));

        $this->assertNull($this->service->authenticate($plain));
        $this->assertSame([], $this->tokens->tokens, 'Просроченный токен должен удаляться за собой.');
    }

    public function testLogoutRemovesToken(): void
    {
        $this->registerUser();
        $plain = $this->login();

        $this->service->logout($plain);

        $this->assertSame([], $this->tokens->tokens);
        $this->assertNull($this->service->authenticate($plain));
    }

    public function testRevokeTokensForUserDeletesAllSessions(): void
    {
        $user = $this->registerUser();
        $first = $this->login();
        $second = $this->login();

        /** @var int $userId */
        $userId = $user->getId();
        $this->service->revokeTokensForUser($userId);

        $this->assertSame([], $this->tokens->tokens);
        $this->assertNull($this->service->authenticate($first));
        $this->assertNull($this->service->authenticate($second));
    }

    public function testChangePasswordRehashesPasswordAndRevokesSessions(): void
    {
        $user = $this->registerUser();
        $token = $this->login();
        /** @var int $userId */
        $userId = $user->getId();

        $this->service->changePassword($userId, self::PASSWORD, 'newpass456');

        $this->assertNull($this->service->authenticate($token), 'Старый токен должен быть отозван.');
        $this->assertTrue(password_verify('newpass456', $user->getPasswordHash()));
        $this->assertFalse(password_verify(self::PASSWORD, $user->getPasswordHash()));
        $this->assertNotSame('', $this->service->login(self::EMAIL, 'newpass456'));
    }

    public function testChangePasswordRejectsWrongCurrentPassword(): void
    {
        $user = $this->registerUser();
        $token = $this->login();
        /** @var int $userId */
        $userId = $user->getId();

        try {
            $this->service->changePassword($userId, 'wrong-password', 'newpass456');
            $this->fail('Ожидалось InvalidCurrentPasswordException.');
        } catch (InvalidCurrentPasswordException) {
            // ok
        }

        $this->assertNotNull($this->service->authenticate($token), 'Сессия не должна отзываться при ошибке.');
        $this->assertTrue(password_verify(self::PASSWORD, $user->getPasswordHash()));
    }

    public function testChangePasswordOldPasswordNoLongerLogsIn(): void
    {
        $user = $this->registerUser();
        /** @var int $userId */
        $userId = $user->getId();
        $this->service->changePassword($userId, self::PASSWORD, 'newpass456');

        $this->expectException(InvalidCredentialsException::class);
        $this->service->login(self::EMAIL, self::PASSWORD);
    }

    private function registerUser(): User
    {
        return $this->service->createUser(self::EMAIL, self::PASSWORD);
    }

    private function login(): string
    {
        return $this->service->login(self::EMAIL, self::PASSWORD);
    }
}
