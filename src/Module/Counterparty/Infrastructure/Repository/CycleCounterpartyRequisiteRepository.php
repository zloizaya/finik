<?php

declare(strict_types=1);

namespace App\Module\Counterparty\Infrastructure\Repository;

use App\Module\Counterparty\Domain\Entity\CounterpartyRequisite;
use App\Module\Counterparty\Domain\Repository\CounterpartyRequisiteRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CycleCounterpartyRequisiteRepository extends AbstractCycleRepository implements CounterpartyRequisiteRepositoryInterface
{
    protected function entityClass(): string
    {
        return CounterpartyRequisite::class;
    }

    public function findById(int $id): ?CounterpartyRequisite
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof CounterpartyRequisite ? $entity : null;
    }

    public function findAll(?int $counterpartyId = null): array
    {
        $select = $this->repository()->select();
        if ($counterpartyId !== null) {
            $select->andWhere('counterparty_id', $counterpartyId);
        }

        /** @var list<CounterpartyRequisite> $entities */
        $entities = iterator_to_array(
            $select
                ->orderBy('counterparty_id', 'ASC')
                ->orderBy('is_default', 'DESC')
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $entities;
    }

    public function findByCounterpartyId(int $counterpartyId): array
    {
        /** @var Select<CounterpartyRequisite> $select */
        $select = $this->repository()->select()->where('counterparty_id', $counterpartyId);
        /** @var list<CounterpartyRequisite> $entities */
        $entities = iterator_to_array(
            $select->orderBy('is_default', 'DESC')->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->fetchAll(),
            false,
        );

        return $entities;
    }

    public function findDefaultByCounterpartyId(int $counterpartyId): ?CounterpartyRequisite
    {
        $entity = $this->repository()
            ->select()
            ->where('counterparty_id', $counterpartyId)
            ->where('is_default', true)
            ->fetchOne();

        return $entity instanceof CounterpartyRequisite ? $entity : null;
    }

    public function save(CounterpartyRequisite $requisite): void
    {
        $this->persist($requisite);
    }

    public function delete(CounterpartyRequisite $requisite): void
    {
        $this->deleteEntity($requisite);
    }
}
