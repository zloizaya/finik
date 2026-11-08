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

namespace App\Tests\Unit\Auth\Stub;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function in_array;

/**
 * In-memory репозиторий пользователей для unit-тестов AuthService: id
 * проставляется через reflection (как это делает Cycle при persist).
 */
final class InMemoryUserRepository implements UserRepositoryInterface
{
    /** @var list<User> */
    public array $users = [];

    private int $nextId = 1;

    public function findById(int $id): ?User
    {
        foreach ($this->users as $user) {
            if ($user->getId() === $id) {
                return $user;
            }
        }

        return null;
    }

    public function findByEmail(string $email): ?User
    {
        foreach ($this->users as $user) {
            if ($user->getEmail() === $email) {
                return $user;
            }
        }

        return null;
    }

    public function findAll(?int $departmentId = null): array
    {
        return $this->users;
    }

    public function save(User $user): void
    {
        if ($user->getId() === null) {
            (new ReflectionProperty(User::class, 'id'))->setValue($user, $this->nextId);
            $this->nextId++;
        }

        if (!in_array($user, $this->users, true)) {
            $this->users[] = $user;
        }
    }

    public function delete(User $user): void
    {
        $this->users = array_values(array_filter(
            $this->users,
            static fn(User $item): bool => $item !== $user,
        ));
    }
}
