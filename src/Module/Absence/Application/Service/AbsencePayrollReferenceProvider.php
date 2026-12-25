<?php

declare(strict_types=1);

namespace App\Module\Absence\Application\Service;

use App\Module\Absence\Domain\Repository\AbsenceRepositoryInterface;
use App\Module\Absence\Domain\Repository\AbsenceTypeRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollAbsenceReferenceProviderInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollAbsenceReference;

final readonly class AbsencePayrollReferenceProvider implements PayrollAbsenceReferenceProviderInterface
{
    public function __construct(
        private AbsenceRepositoryInterface $absences,
        private AbsenceTypeRepositoryInterface $types,
    ) {
    }

    public function absence(int $id): ?PayrollAbsenceReference
    {
        $absence = $this->absences->findById($id);
        if ($absence === null || $absence->isDeleted()) {
            return null;
        }
        $type = $this->types->findById($absence->getTypeId());

        return new PayrollAbsenceReference(
            $absence->getId() ?? $id,
            $absence->getEmployeeId(),
            $absence->getStartDate(),
            $absence->getEndDate(),
            $type?->getCode() ?? 'other',
        );
    }
}
