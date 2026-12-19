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
use App\Module\Payroll\Domain\Entity\PayrollAdjustment;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;

/**
 * @implements PresenterInterface<PayrollAdjustment>
 */
final readonly class PayrollAdjustmentPresenter implements PresenterInterface
{
    public function __construct(private EmployeeRepositoryInterface $employees)
    {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof PayrollAdjustment) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'employeeId' => $value->getEmployeeId(),
            'employeeName' => $this->employees->findById($value->getEmployeeId())?->getFullName(),
            'period' => $value->getPeriod()->format('Y-m-d'),
            'kind' => $value->getKind(),
            'amount' => $value->getAmount(),
            'taxable' => $value->isTaxable(),
            'contributionBase' => $value->isContributionBase(),
            'comment' => $value->getComment(),
            'authorUserId' => $value->getAuthorUserId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
