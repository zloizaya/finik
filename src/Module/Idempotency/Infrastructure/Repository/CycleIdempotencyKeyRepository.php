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

namespace App\Module\Idempotency\Infrastructure\Repository;

use App\Module\Idempotency\Domain\Entity\IdempotencyKey;
use App\Module\Idempotency\Domain\Repository\IdempotencyKeyRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

/**
 * Репозиторий ключей идемпотентности на Cycle ORM.
 */
final class CycleIdempotencyKeyRepository extends AbstractCycleRepository implements IdempotencyKeyRepositoryInterface
{
    protected function entityClass(): string
    {
        return IdempotencyKey::class;
    }

    public function findByKey(string $key, string|null $userId): IdempotencyKey|null
    {
        /** @var IdempotencyKey|null $record */
        $record = $this->repository()->findOne([
            'idempotency_key' => $key,
            'user_id' => $userId ?? '',
        ]);

        return $record;
    }

    public function save(IdempotencyKey $idempotencyKey): void
    {
        $this->persist($idempotencyKey);
    }

    public function delete(IdempotencyKey $idempotencyKey): void
    {
        $this->deleteEntity($idempotencyKey);
    }

    public function deleteExpired(DateTimeImmutable $now): int
    {
        /** @var list<IdempotencyKey> $records */
        $records = iterator_to_array(
            $this->repository()
                ->select()
                ->where('expires_at', '<=', $now),
            false,
        );

        foreach ($records as $record) {
            $this->deleteEntity($record);
        }

        return count($records);
    }
}
