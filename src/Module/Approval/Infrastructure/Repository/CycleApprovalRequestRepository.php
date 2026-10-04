<?php

declare(strict_types=1);

namespace App\Module\Approval\Infrastructure\Repository;

use App\Module\Approval\Domain\Entity\ApprovalRequest;
use App\Module\Approval\Domain\Enum\ApprovalStatus;
use App\Module\Approval\Domain\Repository\ApprovalRequestRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

final class CycleApprovalRequestRepository extends AbstractCycleRepository implements ApprovalRequestRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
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

    /**
     * @return list<ApprovalRequest>
     */
    public function findAllPending(): array
    {
        /** @var list<ApprovalRequest> $items */
        $items = iterator_to_array(
            $this->repository()->findAll(['status' => ApprovalStatus::PENDING->value], ['id' => 'ASC']),
            false,
        );

        return $items;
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
