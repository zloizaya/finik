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

namespace App\Module\Auth\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Auth\Domain\Entity\ApiToken;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Exception\InvalidCredentialsException;
use App\Module\Auth\Domain\Exception\InvalidCurrentPasswordException;
use App\Module\Auth\Domain\Exception\TokenNotFoundException;
use App\Module\Auth\Domain\Exception\UserAlreadyExistsException;
use App\Module\Auth\Domain\Exception\UserNotFoundException;
use App\Module\Auth\Domain\Repository\ApiTokenRepositoryInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Auth\Domain\Service\AuthServiceInterface;

use function array_filter;
use function bin2hex;
use function hash;
use function implode;
use function max;
use function password_hash;
use function password_verify;
use function random_bytes;
use function strcasecmp;
use function trim;
use function usort;

final class AuthService implements AuthServiceInterface
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly ApiTokenRepositoryInterface $apiTokenRepository,
        private readonly AuditServiceInterface $auditService,
    ) {
    }

    public function login(string $email, string $password): string
    {
        $user = $this->userRepository->findByEmail($email);

        if ($user === null || !password_verify($password, $user->getPasswordHash())) {
            throw InvalidCredentialsException::create();
        }

        /** @var int $userId */
        $userId = $user->getId();
        $token = bin2hex(random_bytes(32));

        $expiresAt = null;
        $ttl = $this->tokenTtlDays();
        if ($ttl > 0) {
            $expiresAt = new \DateTimeImmutable('+' . $ttl . ' days');
        }
        // В БД — только хеш: plaintext отдаётся клиенту один раз.
        $this->apiTokenRepository->save(new ApiToken(hash('sha256', $token), $userId, $expiresAt));

        return $token;
    }

    public function tokenTtlDays(): int
    {
        // "0" — бессрочные токены (см. .env.example); getenv возвращает false
        // при незаданной переменной. Раньше здесь был `?: 30`, который молча
        // превращал «0» в 30 (строка "0" falsy в PHP).
        $value = getenv('API_TOKEN_TTL_DAYS');
        if ($value === false || $value === '') {
            return 30;
        }

        return max(0, (int) $value);
    }

    public function logout(string $token): void
    {
        $apiToken = $this->apiTokenRepository->findByTokenHash(hash('sha256', $token));
        if ($apiToken === null) {
            throw TokenNotFoundException::create();
        }

        $this->apiTokenRepository->delete($apiToken);
    }

    public function authenticate(string $token): ?User
    {
        $apiToken = $this->apiTokenRepository->findByTokenHash(hash('sha256', $token));
        if ($apiToken === null) {
            return null;
        }

        if ($apiToken->isExpired()) {
            // Просроченная сессия не авторизует; строку убираем за собой.
            $this->apiTokenRepository->delete($apiToken);

            return null;
        }

        return $this->userRepository->findById($apiToken->getUserId());
    }

    public function revokeTokensForUser(int $userId): void
    {
        $this->apiTokenRepository->deleteAllForUser($userId);
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword): void
    {
        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            throw UserNotFoundException::forId($userId);
        }

        if (!password_verify($currentPassword, $user->getPasswordHash())) {
            throw InvalidCurrentPasswordException::create();
        }

        $user->changePassword(password_hash($newPassword, PASSWORD_DEFAULT));
        $this->userRepository->save($user);
        // Смена пароля закрывает все открытые сессии пользователя.
        $this->revokeTokensForUser($userId);

        $this->auditService->log(
            'user',
            (string) $userId,
            AuditAction::Update,
            null,
            ['password' => ['changed' => true]],
        );
    }

    public function createUser(string $email, string $password): User
    {
        if ($this->userRepository->findByEmail($email) !== null) {
            throw UserAlreadyExistsException::forEmail($email);
        }

        $user = new User($email, password_hash($password, PASSWORD_DEFAULT));
        $this->userRepository->save($user);

        return $user;
    }

    public function findUserById(int $userId): ?User
    {
        return $this->userRepository->findById($userId);
    }

    public function listUsers(): array
    {
        /** @var list<User> $users */
        $users = $this->userRepository->findAll();
        usort($users, static fn(User $a, User $b): int => strcasecmp(self::sortKey($a), self::sortKey($b)));

        return $users;
    }

    private static function sortKey(User $user): string
    {
        $fullName = trim(implode(' ', array_filter([
            $user->getLastName(),
            $user->getFirstName(),
            $user->getMiddleName(),
        ])));

        return $fullName !== '' ? $fullName : $user->getEmail();
    }

    public function updateProfile(
        int $userId,
        array $profileChanges = [],
        ?string $email = null,
    ): User {
        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            throw UserNotFoundException::forId($userId);
        }

        $before = [
            'email' => $user->getEmail(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'middleName' => $user->getMiddleName(),
            'phone' => $user->getPhone(),
        ];

        self::applyProfileChanges($user, $profileChanges);

        if ($email !== null && $email !== $user->getEmail()) {
            $existing = $this->userRepository->findByEmail($email);
            if ($existing !== null && $existing->getId() !== $user->getId()) {
                throw UserAlreadyExistsException::forEmail($email);
            }
            $user->changeEmail($email);
        }

        $this->userRepository->save($user);

        $changes = $this->auditService->diff($before, [
            'email' => $user->getEmail(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'middleName' => $user->getMiddleName(),
            'phone' => $user->getPhone(),
        ]);
        if ($changes !== []) {
            $this->auditService->log('user', (string) $user->getId(), AuditAction::Update, null, $changes);
        }

        return $user;
    }

    /**
     * Проставляет профиль: переданные ключи перезаписывают текущие значения,
     * `null` в значении очищает поле, отсутствующие ключи не трогаются.
     *
     * @param array<string, string|null> $profileChanges
     */
    private static function applyProfileChanges(User $user, array $profileChanges): void
    {
        $values = [
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'middleName' => $user->getMiddleName(),
            'phone' => $user->getPhone(),
        ];

        foreach ($profileChanges as $field => $value) {
            if (array_key_exists($field, $values)) {
                $values[$field] = $value;
            }
        }

        $user->changeProfile(
            $values['firstName'],
            $values['lastName'],
            $values['middleName'],
            $values['phone'],
        );
    }
}