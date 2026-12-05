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

use App\Module\Imbox\Domain\Entity\ImboxMessage;
use App\Module\Imbox\Domain\Repository\ImboxMessageRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleImboxMessageRepository extends AbstractCycleRepository implements ImboxMessageRepositoryInterface
{
    protected function entityClass(): string
    {
        return ImboxMessage::class;
    }

    public function findById(int $id): ?ImboxMessage
    {
        $message = $this->repository()->findByPK($id);

        return $message instanceof ImboxMessage ? $message : null;
    }

    public function findByExternal(int $conversationId, string $externalMessageId): ?ImboxMessage
    {
        $message = $this->repository()
            ->select()
            ->where('conversation_id', $conversationId)
            ->where('external_message_id', $externalMessageId)
            ->fetchOne();

        return $message instanceof ImboxMessage ? $message : null;
    }

    public function findByConversation(int $conversationId, ?int $beforeId = null, int $limit = 50): array
    {
        $select = $this->repository()
            ->select()
            ->where('conversation_id', $conversationId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(max(1, $limit));

        if ($beforeId !== null) {
            $select->where('id', '<', $beforeId);
        }

        /** @var list<ImboxMessage> $messages */
        $messages = iterator_to_array($select->fetchAll(), false);

        return $messages;
    }

    public function findUnreadByConversation(int $conversationId): array
    {
        /** @var list<ImboxMessage> $messages */
        $messages = iterator_to_array(
            $this->repository()
                ->select()
                ->where('conversation_id', $conversationId)
                ->where('read_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $messages;
    }

    public function save(ImboxMessage $message): void
    {
        $this->persist($message);
    }

    public function saveMany(iterable $messages): void
    {
        $this->persistAll($messages);
    }
}
