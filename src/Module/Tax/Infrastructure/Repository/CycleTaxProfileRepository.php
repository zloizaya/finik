<?php

declare(strict_types=1);

namespace App\Module\Tax\Infrastructure\Repository;

use App\Module\Tax\Domain\Entity\TaxProfile;
use App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

final class CycleTaxProfileRepository extends AbstractCycleRepository implements TaxProfileRepositoryInterface
{
    public function __construct(Select $select)
    {
        parent::__construct($select);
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

    public function findAllActive(): array
    {
        /** @var TaxProfile[] $items */
        $items = $this->repository()->findAll(['is_active' => true], ['id' => 'ASC']);
        return iterator_to_array($items, false);
    }

    public function findActive(): ?TaxProfile
    {
        /** @var TaxProfile|null $e */
        $e = $this->repository()->select()->where('is_active', true)->orderBy('id', 'DESC')->fetchOne();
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
