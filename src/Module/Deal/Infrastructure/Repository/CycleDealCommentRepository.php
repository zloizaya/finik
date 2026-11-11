<?php

declare(strict_types=1);

namespace App\Module\Deal\Infrastructure\Repository;

use App\Module\Deal\Domain\Entity\DealComment;
use App\Module\Deal\Domain\Repository\DealCommentRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleDealCommentRepository extends AbstractCycleRepository implements DealCommentRepositoryInterface
{
    protected function entityClass(): string
    {
        return DealComment::class;
    }

    public function findById(int $id): ?DealComment
    {
        $comment = $this->repository()->findByPK($id);

        return $comment instanceof DealComment ? $comment : null;
    }

    public function findByDeal(int $dealId): array
    {
        /** @var list<DealComment> $comments */
        $comments = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deal_id', $dealId)
                ->orderBy('created_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $comments;
    }

    public function countByDeal(int $dealId): int
    {
        return $this->repository()
            ->select()
            ->where('deal_id', $dealId)
            ->count();
    }

    public function save(DealComment $comment): void
    {
        $this->persist($comment);
    }

    public function delete(DealComment $comment): void
    {
        $this->deleteEntity($comment);
    }
}
