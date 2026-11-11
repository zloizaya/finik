<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Repository;

use App\Module\Deal\Domain\Entity\DealComment;

interface DealCommentRepositoryInterface
{
    public function findById(int $id): ?DealComment;

    /**
     * Комментарии сделки в порядке `created_at, id`.
     *
     * @return list<DealComment>
     */
    public function findByDeal(int $dealId): array;

    public function countByDeal(int $dealId): int;

    public function save(DealComment $comment): void;

    public function delete(DealComment $comment): void;
}
