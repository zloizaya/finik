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
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Exception\CannotDeleteSelfException;
use App\Module\Auth\Domain\Exception\UserAlreadyExistsException;
use App\Module\Auth\Domain\Exception\UserNotFoundException;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Auth\Domain\Service\AuthServiceInterface;
use App\Module\Auth\Domain\Service\UserManagementServiceInterface;
use App\Module\Rbac\Domain\Exception\AssignmentNotFoundException;
use App\Module\Rbac\Domain\Exception\RoleNotFoundException;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;

final class UserManagementService implements UserManagementServiceInterface
{
    private const ENTITY_TYPE = 'user';

    public function __construct(
        private readonly AuthServiceInterface $authService,
        private readonly RbacServiceInterface $rbacService,
        private readonly UserRepositoryInterface $userRepository,
        private readonly AuditServiceInterface $auditService,
    ) {
    }

    public function listUsers(): array
    {
        /** @var list<User> $users */
        $users = $this->authService->listUsers();

        return array_map(
            fn(User $user): array => $this->summary($user),
            $users,
        );
    }

    public function getUser(string $userId): array|null
    {
        $user = $this->userRepository->findById((int) $userId);
        if ($user === null) {
            return null;
        }

        return $this->summary($user);
    }

    public function createUser(
        string $email,
        string $password,
        string|null $firstName,
        string|null $lastName,
        string|null $middleName,
        string|null $phone,
        string|null $role,
    ): array {
        $this->ensureRoleExists($role);

        $user = $this->authService->createUser($email, $password);
        $user->changeProfile($firstName, $lastName, $middleName, $phone);
        $this->userRepository->save($user);

        if ($role !== null && $role !== '') {
            /** @var int $userId */
            $userId = $user->getId();
            $this->rbacService->assignRole($role, (string) $userId);
        }

        /** @var int $userId */
        $userId = $user->getId();
        $this->auditService->log(self::ENTITY_TYPE, (string) $userId, AuditAction::Create);

        return $this->summary($user);
    }

    public function updateUser(
        string $userId,
        array $profileChanges = [],
        string|null $email = null,
        string|null $password = null,
        string|null $role = null,
    ): array {
        $user = $this->userRepository->findById((int) $userId);
        if ($user === null) {
            throw UserNotFoundException::forId((int) $userId);
        }

        $this->ensureRoleExists($role);

        $before = $this->userSnapshot($user);

        self::applyProfileChanges($user, $profileChanges);

        if ($email !== null && $email !== $user->getEmail()) {
            $existing = $this->userRepository->findByEmail($email);
            if ($existing !== null && $existing->getId() !== $user->getId()) {
                throw UserAlreadyExistsException::forEmail($email);
            }
            $user->changeEmail($email);
        }

        if ($password !== null && $password !== '') {
            $user->changePassword(password_hash($password, PASSWORD_DEFAULT));
            /** @var int $sessionsUserId */
            $sessionsUserId = $user->getId();
            // Смена пароля закрывает все открытые сессии пользователя.
            $this->authService->revokeTokensForUser($sessionsUserId);
        }

        $this->userRepository->save($user);

        if ($role !== null && $role !== '') {
            $this->replaceRoles((string) $user->getId(), $role);
        }

        $changes = $this->auditService->diff($before, $this->userSnapshot($user));
        if ($changes !== []) {
            /** @var int $userId */
            $userId = $user->getId();
            $this->auditService->log(self::ENTITY_TYPE, (string) $userId, AuditAction::Update, null, $changes);
        }

        return $this->summary($user);
    }

    public function deleteUser(string $userId, string $currentUserId): void
    {
        if ($userId === $currentUserId) {
            throw CannotDeleteSelfException::create();
        }

        $user = $this->userRepository->findById((int) $userId);
        if ($user === null) {
            throw UserNotFoundException::forId((int) $userId);
        }

        $this->revokeAllRoles($userId);
        $this->userRepository->delete($user);

        $this->auditService->log(self::ENTITY_TYPE, $userId, AuditAction::Delete);
    }

    /**
     * Проверяет существование роли ДО любых изменений, чтобы неизвестная роль
     * не оставляла частично созданного/изменённого пользователя.
     */
    private function ensureRoleExists(string|null $role): void
    {
        if ($role === null || $role === '') {
            return;
        }

        if ($this->rbacService->getRole($role) === null) {
            throw RoleNotFoundException::forName($role);
        }
    }

    /**
     * Назначает пользователю единственную роль, снимая все прежние.
     * (assignRole сам снимает старые роли.)
     */
    private function replaceRoles(string $userId, string $role): void
    {
        $this->rbacService->assignRole($role, $userId);
    }

    /**
     * Снимает все назначенные роли перед удалением пользователя.
     */
    private function revokeAllRoles(string $userId): void
    {
        foreach ($this->rbacService->getRolesByUser($userId) as $role) {
            try {
                $this->rbacService->revokeRole($role, $userId);
            } catch (AssignmentNotFoundException) {
                // гонка: роль снята раньше — не критично
            }
        }
    }

    /**
     * @return array{
     *     email: string,
     *     firstName: string|null,
     *     lastName: string|null,
     *     middleName: string|null,
     *     phone: string|null,
     * }
     */
    private function userSnapshot(User $user): array
    {
        return [
            'email' => $user->getEmail(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'middleName' => $user->getMiddleName(),
            'phone' => $user->getPhone(),
        ];
    }

    /**
     * @return array{
     *     userId: string,
     *     email: string,
     *     firstName: string|null,
     *     lastName: string|null,
     *     middleName: string|null,
     *     phone: string|null,
     *     roles: list<string>,
     * }
     */
    private function summary(User $user): array
    {
        /** @var int $userId */
        $userId = $user->getId();

        return [
            'userId' => (string) $userId,
            'email' => $user->getEmail(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'middleName' => $user->getMiddleName(),
            'phone' => $user->getPhone(),
            'roles' => $this->rbacService->getRolesByUser((string) $userId),
        ];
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
