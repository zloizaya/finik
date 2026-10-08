<?php

declare(strict_types=1);

namespace App\Module\Tax\Infrastructure\Repository;

use App\Module\Tax\Domain\Entity\TaxProfile;
use App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

final class CycleTaxProfileRepository extends AbstractCycleRepository implements TaxProfileRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return TaxProfile::class;
    }

    public function findById(int $id): ?TaxProfile
    {
        /** @var TaxProfile|null $e */
        $e = $this->repository()->findByPK($id);
        return $e;
    }

    /**
     * @return list<TaxProfile>
     */
    public function findAllActive(): array
    {
        /** @var list<TaxProfile> $items */
        $items = iterator_to_array(
            $this->repository()->findAll(['isActive' => true], ['id' => 'ASC']),
            false,
        );

        return $items;
    }

    public function findActive(): ?TaxProfile
    {
        return $this->findActiveForLegalEntity(null);
    }

    public function findActiveForLegalEntity(?int $legalEntityId): ?TaxProfile
    {
        // Профили разных юрлиц сосуществуют: активный на момент один на область
        // (глобальную или конкретного юрлица), прежний удаляется при создании.
        /** @var TaxProfile|null $e */
        $e = $this->repository()->select()
            ->where('is_active', true)
            ->where('legal_entity_id', $legalEntityId)
            ->orderBy('id', 'DESC')
            ->fetchOne();
        return $e;
    }

    public function save(TaxProfile $taxProfile): void
    {
        $this->persist($taxProfile);
    }

    public function delete(TaxProfile $taxProfile): void
    {
        $this->deleteEntity($taxProfile);
    }
}
