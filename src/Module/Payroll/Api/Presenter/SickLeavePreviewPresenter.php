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
use App\Module\Payroll\Domain\ValueObject\SickLeaveCalculationResult;

use function is_array;
use function is_int;
use function is_string;

/**
 * Ответ предварительного расчёта больничного (POST /payroll/sick-leaves/calculate).
 *
 * @implements PresenterInterface<SickLeaveCalculationResult>
 */
final readonly class SickLeavePreviewPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof SickLeaveCalculationResult) {
            return [];
        }

        $breakdown = $value->breakdown;
        $employee = self::arrayValue($breakdown['employee'] ?? null);
        $policy = self::arrayValue($breakdown['policy'] ?? null);
        $employeeId = $employee['id'] ?? null;
        $employeeName = $employee['fullName'] ?? null;
        $policyName = $policy['name'] ?? null;

        return [
            'employeeId' => is_int($employeeId) ? $employeeId : null,
            'employeeName' => is_string($employeeName) ? $employeeName : null,
            'certificateNumber' => is_string($breakdown['certificateNumber'] ?? null) ? $breakdown['certificateNumber'] : '',
            'issueDate' => is_string($breakdown['issueDate'] ?? null) ? $breakdown['issueDate'] : null,
            'startDate' => is_string($breakdown['startDate'] ?? null) ? $breakdown['startDate'] : null,
            'endDate' => is_string($breakdown['endDate'] ?? null) ? $breakdown['endDate'] : null,
            'cause' => is_string($breakdown['cause'] ?? null) ? $breakdown['cause'] : null,
            'causeLabel' => is_string($breakdown['causeLabel'] ?? null) ? $breakdown['causeLabel'] : null,
            'policyId' => $value->policyId,
            'policyName' => is_string($policyName) ? $policyName : null,
            'currency' => $value->currency,
            'employerAmount' => $value->employerAmount,
            'sfrAmount' => $value->sfrAmount,
            'grossAmount' => $value->grossAmount(),
            'ndfl' => $value->ndfl,
            'ndflEmployer' => $value->ndflEmployer,
            'ndflSfr' => $value->ndflSfr,
            'contributions' => $value->contributions,
            'netAmount' => $value->netAmount,
            'netSfrAmount' => $value->netSfrAmount,
            'totalNetAmount' => $value->totalNetAmount(),
            'breakdown' => $value->breakdown,
            'warnings' => $value->warnings,
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function arrayValue(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
