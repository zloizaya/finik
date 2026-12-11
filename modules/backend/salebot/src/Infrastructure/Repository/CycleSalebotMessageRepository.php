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

namespace App\Module\Salebot\Infrastructure\Repository;

use App\Module\Salebot\Domain\Entity\SalebotMessage;
use App\Module\Salebot\Domain\Repository\SalebotMessageRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleSalebotMessageRepository extends AbstractCycleRepository implements SalebotMessageRepositoryInterface
{
    protected function entityClass(): string
    {
        return SalebotMessage::class;
    }

    public function findByClient(int $clientId, PaginationParams $params): PaginatedResult
    {
        $select = $this->repository()
            ->select()
            ->where('client_id', $clientId);

        /** @var PaginatedResult<SalebotMessage> $result */
        $result = $this->paginate($select, ['sent_at' => 'DESC', 'id' => 'DESC'], $params);

        return $result;
    }

    public function findRecentByClient(int $clientId, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));

        /** @var list<SalebotMessage> $messages */
        $messages = iterator_to_array(
            $this->repository()
                ->select()
                ->where('client_id', $clientId)
                ->orderBy('sent_at', 'DESC')
                ->orderBy('id', 'DESC')
                ->limit($limit)
                ->fetchAll(),
            false,
        );

        return $messages;
    }

    public function existsByExternalId(string $externalMessageId): bool
    {
        return $this->repository()
            ->select()
            ->where('external_message_id', $externalMessageId)
            ->count() > 0;
    }

    public function existsByDedupeKey(string $dedupeKey): bool
    {
        return $this->repository()
            ->select()
            ->where('dedupe_key', $dedupeKey)
            ->count() > 0;
    }

    public function countByClient(int $clientId): int
    {
        return $this->repository()
            ->select()
            ->where('client_id', $clientId)
            ->count();
    }

    public function save(SalebotMessage $message): void
    {
        $this->persist($message);
    }
}
