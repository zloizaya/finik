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

use App\Module\Auth\Domain\Entity\ApiToken;
use App\Module\Auth\Domain\Repository\ApiTokenRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleApiTokenRepository extends AbstractCycleRepository implements ApiTokenRepositoryInterface
{
    protected function entityClass(): string
    {
        return ApiToken::class;
    }

    public function findByTokenHash(string $tokenHash): ?ApiToken
    {
        $apiToken = $this->repository()->findOne(['tokenHash' => $tokenHash]);

        return $apiToken instanceof ApiToken ? $apiToken : null;
    }

    public function save(ApiToken $token): void
    {
        $this->persist($token);
    }

    public function delete(ApiToken $token): void
    {
        $this->deleteEntity($token);
    }

    public function deleteAllForUser(int $userId): void
    {
        /** @var list<ApiToken> $tokens */
        $tokens = iterator_to_array(
            $this->repository()->select()->where('userId', $userId)->fetchAll(),
            false,
        );

        foreach ($tokens as $token) {
            $this->deleteEntity($token);
        }
    }
}