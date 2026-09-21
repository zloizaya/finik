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

namespace App\Module\Auth\Infrastructure\Repository;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleUserRepository extends AbstractCycleRepository implements UserRepositoryInterface
{
    protected function entityClass(): string
    {
        return User::class;
    }

    public function findById(int $id): ?User
    {
        $user = $this->repository()->findByPK($id);

        return $user instanceof User ? $user : null;
    }

    public function findByEmail(string $email): ?User
    {
        $user = $this->repository()->findOne(['email' => $email]);

        return $user instanceof User ? $user : null;
    }

    public function findAll(): array
    {
        /** @var list<User> $users */
        $users = iterator_to_array($this->repository()->findAll(), false);

        return $users;
    }

    public function save(User $user): void
    {
        $this->persist($user);
    }

    public function delete(User $user): void
    {
        $this->deleteEntity($user);
    }
}