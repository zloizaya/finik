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

namespace App\Module\Bot\Infrastructure\Repository;

use App\Module\Bot\Domain\Entity\BotProcessedUpdate;
use App\Module\Bot\Domain\Repository\BotProcessedUpdateRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;
use Throwable;

/**
 * Журнал обработанных webhook-updates.
 */
final class CycleBotProcessedUpdateRepository extends AbstractCycleRepository implements BotProcessedUpdateRepositoryInterface
{
    protected function entityClass(): string
    {
        return BotProcessedUpdate::class;
    }

    public function wasProcessed(string $provider, string $updateId): bool
    {
        $entity = $this->repository()
            ->select()
            ->where('provider', $provider)
            ->andWhere('update_id', $updateId)
            ->fetchOne();

        return $entity instanceof BotProcessedUpdate;
    }

    public function markProcessed(string $provider, string $updateId, DateTimeImmutable $processedAt): bool
    {
        try {
            $this->persist(new BotProcessedUpdate($provider, $updateId, $processedAt));

            return true;
        } catch (Throwable $e) {
            // Гонка двух одинаковых повторов: уникальный индекс
            // (provider, update_id) не дал вставить вторую строку.
            if ($this->wasProcessed($provider, $updateId)) {
                return false;
            }

            throw $e;
        }
    }

    public function deleteOlderThan(DateTimeImmutable $before): int
    {
        /** @var list<BotProcessedUpdate> $updates */
        $updates = iterator_to_array(
            $this->repository()
                ->select()
                ->where('processed_at', '<', $before)
                ->fetchAll(),
            false,
        );

        foreach ($updates as $update) {
            $this->deleteEntity($update);
        }

        return count($updates);
    }
}
