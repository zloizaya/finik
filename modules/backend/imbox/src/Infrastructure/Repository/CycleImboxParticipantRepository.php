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

use App\Module\Imbox\Domain\Entity\ImboxParticipant;
use App\Module\Imbox\Domain\Repository\ImboxParticipantRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleImboxParticipantRepository extends AbstractCycleRepository implements
    ImboxParticipantRepositoryInterface
{
    protected function entityClass(): string
    {
        return ImboxParticipant::class;
    }

    public function findById(int $id): ?ImboxParticipant
    {
        $participant = $this->repository()->findByPK($id);

        return $participant instanceof ImboxParticipant ? $participant : null;
    }

    public function findByExternal(int $conversationId, string $externalParticipantId): ?ImboxParticipant
    {
        $participant = $this->repository()
            ->select()
            ->where('conversation_id', $conversationId)
            ->where('external_participant_id', $externalParticipantId)
            ->fetchOne();

        return $participant instanceof ImboxParticipant ? $participant : null;
    }

    public function findByConversation(int $conversationId): array
    {
        /** @var list<ImboxParticipant> $participants */
        $participants = iterator_to_array(
            $this->repository()
                ->select()
                ->where('conversation_id', $conversationId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $participants;
    }

    public function save(ImboxParticipant $participant): void
    {
        $this->persist($participant);
    }

    public function saveMany(iterable $participants): void
    {
        $this->persistAll($participants);
    }
}
