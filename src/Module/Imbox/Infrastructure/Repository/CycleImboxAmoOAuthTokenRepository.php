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

namespace App\Module\Imbox\Infrastructure\Repository;

use App\Module\Imbox\Domain\Entity\ImboxAmoOAuthToken;
use App\Module\Imbox\Domain\Repository\ImboxAmoOAuthTokenRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

/**
 * Единственное OAuth-подключение Imbox; стабильный порядок id ASC.
 */
final class CycleImboxAmoOAuthTokenRepository extends AbstractCycleRepository implements ImboxAmoOAuthTokenRepositoryInterface
{
    protected function entityClass(): string
    {
        return ImboxAmoOAuthToken::class;
    }

    public function find(): ?ImboxAmoOAuthToken
    {
        $entity = $this->repository()
            ->select()
            ->orderBy('id', 'ASC')
            ->fetchOne();

        return $entity instanceof ImboxAmoOAuthToken ? $entity : null;
    }

    public function save(ImboxAmoOAuthToken $token): void
    {
        $this->persist($token);
    }

    public function delete(ImboxAmoOAuthToken $token): void
    {
        $this->deleteEntity($token);
    }
}
