<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Infrastructure\Repository;

use App\Module\Contact\Domain\Entity\ContactComment;
use App\Module\Contact\Domain\Repository\ContactCommentRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleContactCommentRepository extends AbstractCycleRepository implements ContactCommentRepositoryInterface
{
    protected function entityClass(): string
    {
        return ContactComment::class;
    }

    public function findById(int $id): ?ContactComment
    {
        $comment = $this->repository()->findByPK($id);

        return $comment instanceof ContactComment ? $comment : null;
    }

    public function findByContact(int $contactId): array
    {
        /** @var list<ContactComment> $comments */
        $comments = iterator_to_array(
            $this->repository()
                ->select()
                ->where('contact_id', $contactId)
                ->orderBy('created_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $comments;
    }

    public function countByContact(int $contactId): int
    {
        return $this->repository()
            ->select()
            ->where('contact_id', $contactId)
            ->count();
    }

    public function save(ContactComment $comment): void
    {
        $this->persist($comment);
    }

    public function delete(ContactComment $comment): void
    {
        $this->deleteEntity($comment);
    }
}
