<?php

declare(strict_types=1);

namespace App\Module\Approval\Infrastructure\Repository;

use App\Module\Approval\Domain\Entity\ApprovalRequest;
use App\Module\Approval\Domain\Enum\ApprovalStatus;
use App\Module\Approval\Domain\Repository\ApprovalRequestRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

final class CycleApprovalRequestRepository extends AbstractCycleRepository implements ApprovalRequestRepositoryInterface
{
    public function __construct(Select $select)
    {
        parent::__construct($select);
    }

    protected function entityClass(): string
    {
        return ApprovalRequest::class;
    }

    public function findById(int $id): ?ApprovalRequest
    {
        /** @var ApprovalRequest|null $e */
        $e = $this->repository()->findByPK($id);
        return $e;
    }

    public function findAllPending(): array
    {
        /** @var ApprovalRequest[] $items */
        $items = $this->repository()->findAll(['status' => ApprovalStatus::PENDING], ['id' => 'ASC']);
        return iterator_to_array($items, false);
    }

    public function save(ApprovalRequest $r): void
    {
        $this->persist($r);
    }

    public function delete(ApprovalRequest $r): void
    {
        $this->deleteEntity($r);
    }
}
