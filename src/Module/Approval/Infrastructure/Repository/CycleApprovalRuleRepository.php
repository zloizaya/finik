<?php

declare(strict_types=1);

namespace App\Module\Approval\Infrastructure\Repository;

use App\Module\Approval\Domain\Entity\ApprovalRule;
use App\Module\Approval\Domain\Repository\ApprovalRuleRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

final class CycleApprovalRuleRepository extends AbstractCycleRepository implements ApprovalRuleRepositoryInterface
{
        public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return ApprovalRule::class;
    }

    public function findById(int $id): ?ApprovalRule
    {
        /** @var ApprovalRule|null $e */
        $e = $this->repository()->findByPK($id);
        return $e;
    }

    public function findAll(): array
    {
        /** @var ApprovalRule[] $items */
        $items = $this->repository()->findAll([], ['id' => 'ASC']);
        return iterator_to_array($items, false);
    }

    public function findActiveRulesFor(string $entityType, int $amount): array
    {
        /** @var ApprovalRule[] $items */
        $items = $this->repository()->select()
            ->where('entity_type', $entityType)
            ->where('is_active', true)
            ->where('threshold_amount', '<=', $amount)
            ->orderBy('threshold_amount', 'DESC')
            ->fetchAll();
        return iterator_to_array($items, false);
    }

    public function save(ApprovalRule $r): void
    {
        $this->persist($r);
    }

    public function delete(ApprovalRule $r): void
    {
        $this->deleteEntity($r);
    }
}
