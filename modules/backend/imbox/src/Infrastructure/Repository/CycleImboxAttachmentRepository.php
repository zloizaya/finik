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

use App\Module\Imbox\Domain\Entity\ImboxAttachment;
use App\Module\Imbox\Domain\Repository\ImboxAttachmentRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function array_unique;
use function array_values;
use function iterator_to_array;

final class CycleImboxAttachmentRepository extends AbstractCycleRepository implements
    ImboxAttachmentRepositoryInterface
{
    protected function entityClass(): string
    {
        return ImboxAttachment::class;
    }

    public function findById(int $id): ?ImboxAttachment
    {
        $attachment = $this->repository()->findByPK($id);

        return $attachment instanceof ImboxAttachment ? $attachment : null;
    }

    public function findByMessageAndHash(int $messageId, string $urlHash): ?ImboxAttachment
    {
        $attachment = $this->repository()
            ->select()
            ->where('message_id', $messageId)
            ->andWhere('url_hash', $urlHash)
            ->fetchOne();

        return $attachment instanceof ImboxAttachment ? $attachment : null;
    }

    public function findByMessage(int $messageId): array
    {
        /** @var list<ImboxAttachment> $attachments */
        $attachments = iterator_to_array(
            $this->repository()
                ->select()
                ->where('message_id', $messageId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $attachments;
    }

    public function findByMessageIds(array $messageIds): array
    {
        $ids = array_values(array_unique(array_filter($messageIds, static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $grouped = [];
        $attachments = $this->repository()
            ->select()
            ->where('message_id', 'in', $ids)
            ->orderBy('message_id', 'ASC')
            ->orderBy('id', 'ASC')
            ->fetchAll();

        foreach ($attachments as $attachment) {
            if (!$attachment instanceof ImboxAttachment) {
                continue;
            }
            $grouped[$attachment->getMessageId()][] = $attachment;
        }

        return $grouped;
    }

    public function save(ImboxAttachment $attachment): void
    {
        $this->persist($attachment);
    }
}
