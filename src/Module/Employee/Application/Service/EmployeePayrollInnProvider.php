<?php

declare(strict_types=1);

namespace App\Module\Employee\Application\Service;

use App\Module\Employee\Domain\Repository\EmployeeDocumentKindRepositoryInterface;
use App\Module\Employee\Domain\Repository\EmployeeDocumentRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollEmployeeInnProviderInterface;

use function trim;

final readonly class EmployeePayrollInnProvider implements PayrollEmployeeInnProviderInterface
{
    public function __construct(
        private EmployeeDocumentRepositoryInterface $documents,
        private EmployeeDocumentKindRepositoryInterface $kinds,
    ) {
    }

    public function innForEmployee(int $employeeId): ?string
    {
        $innKind = $this->kinds->findByCode('inn');
        if ($innKind === null || $innKind->getId() === null) {
            return null;
        }
        $kindId = $innKind->getId();
        foreach ($this->documents->findByEmployee($employeeId, true) as $document) {
            if ($document->getKindId() !== $kindId) {
                continue;
            }
            $number = trim($document->getNumber());
            if ($number !== '') {
                return $number;
            }
        }

        return null;
    }
}
