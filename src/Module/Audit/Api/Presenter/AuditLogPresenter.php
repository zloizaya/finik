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

namespace App\Module\Audit\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Audit\Domain\Entity\AuditLog;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;

use function array_filter;
use function array_key_exists;
use function ctype_digit;
use function implode;
use function trim;

/**
 * @implements PresenterInterface<AuditLog>
 */
final class AuditLogPresenter implements PresenterInterface
{
    /** @var array<string, array{name: ?string, email: ?string}> */
    private array $userCache = [];

    public function __construct(private readonly UserRepositoryInterface $users)
    {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof AuditLog) {
            return [];
        }

        $userId = $value->getUserId();
        $user = $this->user($userId);

        return [
            'id' => $value->getId(),
            'entityType' => $value->getEntityType(),
            'entityId' => $value->getEntityId(),
            'action' => $value->getAction(),
            'userId' => $userId,
            'userName' => $user['name'],
            'userEmail' => $user['email'],
            'changes' => $value->getChanges(),
            'createdAt' => $value->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * ФИО автора или email; null для системных записей и удалённых пользователей.
     *
     * @return array{name: ?string, email: ?string}
     */
    private function user(?string $userId): array
    {
        if ($userId === null || $userId === '' || !ctype_digit($userId)) {
            return ['name' => null, 'email' => null];
        }

        if (array_key_exists($userId, $this->userCache)) {
            return $this->userCache[$userId];
        }

        $user = $this->users->findById((int) $userId);
        if ($user === null) {
            return $this->userCache[$userId] = ['name' => null, 'email' => null];
        }

        $name = trim(implode(' ', array_filter([
            $user->getLastName(),
            $user->getFirstName(),
            $user->getMiddleName(),
        ], static fn (?string $part): bool => $part !== null && trim($part) !== '')));

        return $this->userCache[$userId] = [
            'name' => $name === '' ? $user->getEmail() : $name,
            'email' => $user->getEmail(),
        ];
    }
}
