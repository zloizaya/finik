<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Payroll\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Payroll\Domain\Entity\SickLeave;

/**
 * @implements PresenterInterface<SickLeave>
 */
final readonly class SickLeavePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof SickLeave) {
            return [];
        }

        $employee = $value->getEmployee();
        $referenceYear1 = (int) $value->getStartDate()->format('Y') - 2;

        return [
            'id' => $value->getId(),
            'employeeId' => $employee->getId(),
            'employeeName' => $employee->getFullName(),
            'certificateNumber' => $value->getCertificateNumber(),
            'issueDate' => $value->getIssueDate()->format('Y-m-d'),
            'startDate' => $value->getStartDate()->format('Y-m-d'),
            'endDate' => $value->getEndDate()->format('Y-m-d'),
            'cause' => $value->getCause(),
            'causeLabel' => $value->getCauseEnum()->label(),
            'status' => $value->getStatus(),
            'statusLabel' => $value->getStatusEnum()->label(),
            'manualEarningsYear1Kopecks' => $value->getManualEarningsYear1Kopecks(),
            'manualEarningsYear2Kopecks' => $value->getManualEarningsYear2Kopecks(),
            'insuranceExperienceMonthsOverride' => $value->getInsuranceExperienceMonthsOverride(),
            'referenceYear1' => $referenceYear1,
            'referenceYear2' => $referenceYear1 + 1,
            'policyId' => $value->getPolicyId(),
            'breakdown' => $value->getBreakdown(),
            'employerAmount' => $value->getEmployerAmount(),
            'sfrAmount' => $value->getSfrAmount(),
            'grossAmount' => $value->getGrossAmount(),
            'ndfl' => $value->getNdfl(),
            'ndflEmployer' => $value->getNdflEmployer(),
            'ndflSfr' => $value->getNdflSfr(),
            'contributions' => $value->getContributions(),
            'netAmount' => $value->getNetAmount(),
            'netSfrAmount' => $value->getNetSfrAmount(),
            'totalNetAmount' => $value->getTotalNetAmount(),
            'warnings' => $value->getWarnings(),
            'createdByUserId' => $value->getCreatedByUserId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
