<?php

declare(strict_types=1);

namespace App\Module\LegalEntity\Infrastructure\Repository;

use App\Module\LegalEntity\Domain\Entity\LegalEntityRequisite;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRequisiteRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

final class CycleLegalEntityRequisiteRepository extends AbstractCycleRepository implements LegalEntityRequisiteRepositoryInterface
{
    protected function entityClass(): string
    {
        return LegalEntityRequisite::class;
    }

    public function findById(int $id): ?LegalEntityRequisite
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof LegalEntityRequisite ? $entity : null;
    }

    public function findAll(?int $legalEntityId = null): array
    {
        $select = $this->repository()->select();
        if ($legalEntityId !== null) {
            $select->andWhere('legal_entity_id', $legalEntityId);
        }

        /** @var list<LegalEntityRequisite> $entities */
        $entities = iterator_to_array(
            $select
                ->orderBy('legal_entity_id', 'ASC')
                ->orderBy('is_default', 'DESC')
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $entities;
    }

    public function findByLegalEntityId(int $legalEntityId): array
    {
        /** @var Select<LegalEntityRequisite> $select */
        $select = $this->repository()->select()->where('legal_entity_id', $legalEntityId);
        /** @var list<LegalEntityRequisite> $entities */
        $entities = iterator_to_array(
            $select->orderBy('is_default', 'DESC')->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->fetchAll(),
            false,
        );

        return $entities;
    }

    public function findDefaultByLegalEntityId(int $legalEntityId): ?LegalEntityRequisite
    {
        $entity = $this->repository()
            ->select()
            ->where('legal_entity_id', $legalEntityId)
            ->where('is_default', true)
            ->fetchOne();

        return $entity instanceof LegalEntityRequisite ? $entity : null;
    }

    public function save(LegalEntityRequisite $requisite): void
    {
        $this->persist($requisite);
    }

    public function delete(LegalEntityRequisite $requisite): void
    {
        $this->deleteEntity($requisite);
    }
}
