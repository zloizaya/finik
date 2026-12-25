<?php

declare(strict_types=1);

namespace App\Module\Payroll\Infrastructure\Repository;

use App\Module\Payroll\Domain\Entity\BenefitAccrual;
use App\Module\Payroll\Domain\Repository\BenefitAccrualRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;

final class CycleBenefitAccrualRepository extends AbstractCycleRepository implements BenefitAccrualRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return BenefitAccrual::class;
    }

    public function findByBenefitId(int $benefitId): array
    {
        $select = $this->repository()
            ->select()
            ->where('benefit_id', $benefitId)
            ->orderBy('id', 'ASC');
        /** @var list<BenefitAccrual> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function replaceForBenefit(int $benefitId, array $accruals): void
    {
        $this->deleteByBenefit($benefitId);
        $this->persistAll($accruals);
    }

    public function deleteByBenefit(int $benefitId): void
    {
        $select = $this->repository()
            ->select()
            ->where('benefit_id', $benefitId)
            ->orderBy('id', 'ASC');
        /** @var list<BenefitAccrual> $items */
        $items = iterator_to_array($select->fetchAll(), false);
        foreach ($items as $item) {
            $this->deleteEntity($item);
        }
    }
}
