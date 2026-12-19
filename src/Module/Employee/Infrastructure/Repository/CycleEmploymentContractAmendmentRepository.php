<?php

declare(strict_types=1);

namespace App\Module\Employee\Infrastructure\Repository;

use App\Module\Employee\Domain\Entity\EmploymentContractAmendment;
use App\Module\Employee\Domain\Repository\EmploymentContractAmendmentRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;

final class CycleEmploymentContractAmendmentRepository extends AbstractCycleRepository implements EmploymentContractAmendmentRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return EmploymentContractAmendment::class;
    }

    public function findById(int $id): ?EmploymentContractAmendment
    {
        $entity = $this->repository()->findByPK($id);
        return $entity instanceof EmploymentContractAmendment ? $entity : null;
    }

    public function findForContract(int $contractId): array
    {
        /** @var list<EmploymentContractAmendment> $items */
        $items = iterator_to_array(
            $this->repository()->select()->where('contract_id', $contractId)->orderBy('id', 'ASC')->fetchAll(),
            false,
        );
        return $items;
    }

    public function findForContractAndId(int $contractId, int $id): ?EmploymentContractAmendment
    {
        $entity = $this->repository()->findOne(['id' => $id, 'contractId' => $contractId]);
        return $entity instanceof EmploymentContractAmendment ? $entity : null;
    }

    public function save(EmploymentContractAmendment $amendment): void
    {
        $this->persist($amendment);
    }

    public function delete(EmploymentContractAmendment $amendment): void
    {
        $this->deleteEntity($amendment);
    }
}
