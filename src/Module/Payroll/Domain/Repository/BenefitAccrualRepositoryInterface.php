<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Repository;

use App\Module\Payroll\Domain\Entity\BenefitAccrual;

interface BenefitAccrualRepositoryInterface
{
    /**
     * @return list<BenefitAccrual>
     */
    public function findByBenefitId(int $benefitId): array;

    /**
     * Заменяет график пособия: удаляет старые строки и сохраняет новые.
     *
     * @param list<BenefitAccrual> $accruals
     */
    public function replaceForBenefit(int $benefitId, array $accruals): void;

    public function deleteByBenefit(int $benefitId): void;
}
