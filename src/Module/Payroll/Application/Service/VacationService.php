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

namespace App\Module\Payroll\Application\Service;

use App\Module\Payroll\Domain\Service\PayrollPayoutServiceInterface;
use App\Module\Payroll\Domain\Enum\PayrollPayoutSourceType;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Entity\VacationCalculation;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Exception\VacationCalculationNotFoundException;
use App\Module\Payroll\Domain\Exception\VacationOverlapException;
use App\Module\Payroll\Domain\Exception\VacationStatusConflictException;
use App\Module\Payroll\Domain\Repository\EmployeePayrollProfileRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPolicyRepositoryInterface;
use App\Module\Payroll\Domain\Repository\VacationCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Service\AverageEarningsCalculator;
use App\Module\Payroll\Domain\Service\NdflReportServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollAbsenceReferenceProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollEmployeeReferenceProviderInterface;
use App\Module\Payroll\Domain\Service\VacationCalculator;
use App\Module\Payroll\Domain\Service\VacationServiceInterface;
use App\Module\Payroll\Domain\ValueObject\AverageEarningsInput;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Module\Payroll\Domain\ValueObject\VacationCalculationInput;
use App\Module\Payroll\Domain\Service\EnforcementServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function array_key_exists;
use function is_int;
use function is_string;
use function sprintf;
use function trim;

final readonly class VacationService implements VacationServiceInterface
{
    private const ENTITY_TYPE = 'vacation_calculation';

    public function __construct(
        private VacationCalculationRepositoryInterface $vacations,
        private EmployeeRepositoryInterface $employees,
        private PayrollPolicyRepositoryInterface $policies,
        private EmployeePayrollProfileRepositoryInterface $profiles,
        private PayrollEarningsSupport $earnings,
        private AverageEarningsCalculator $averageCalculator,
        private VacationCalculator $calculator,
        private EnforcementServiceInterface $enforcement,
        private NdflReportServiceInterface $ndfl,
        private AuditServiceInterface $audit,
        private PayrollPayoutServiceInterface $payoutService,
        private ?PayrollEmployeeReferenceProviderInterface $references = null,
        private ?PayrollAbsenceReferenceProviderInterface $absenceReferences = null,
    ) {
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        return $this->vacations->findPage($params, $employeeId, $status, $from, $to);
    }

    public function findById(int $id): VacationCalculation
    {
        return $this->vacations->findById($id)
            ?? throw VacationCalculationNotFoundException::forId($id);
    }

    public function preview(array $data): array
    {
        $payload = $this->normalizePayload($data, null);
        $employee = $this->findEmployee($payload['employeeId']);
        $prepared = $this->prepareCalculation($employee, $payload, null);
        $result = $prepared['result'];
        $enforcementPreview = $this->enforcement->previewForEmployee(
            $payload['employeeId'],
            $result->net,
            $prepared['config'],
            $payload['startDate'],
        );
        $deduction = $enforcementPreview->totalDeduction;
        $breakdown = $result->breakdown;
        $breakdown['enforcementPreview'] = [
            'deductionAmount' => $deduction,
            'payableAmount' => $result->net - $deduction,
            'items' => $enforcementPreview->items,
            'warnings' => $enforcementPreview->warnings,
        ];

        return [
            'employeeId' => $employee->getId(),
            'employeeName' => $employee->getFullName(),
            'hrOrderId' => $payload['hrOrderId'],
            'absenceId' => $payload['absenceId'],
            'startDate' => $payload['startDate']->format('Y-m-d'),
            'endDate' => $payload['endDate']->format('Y-m-d'),
            'days' => $payload['days'] ?? ((int) $payload['startDate']->diff($payload['endDate'])->days + 1),
            'manualEarningsKopecks' => $payload['manualEarningsKopecks'],
            'manualAverageDailyKopecks' => $payload['manualAverageDailyKopecks'],
            'policyId' => $result->policyId,
            'averageEarningsKopecks' => $prepared['average']->earningsKopecks,
            'averageDailyKopecks' => $prepared['average']->averageDailyKopecks,
            'grossAmount' => $result->gross,
            'vacationPayKopecks' => $result->gross,
            'ndfl' => $result->ndfl,
            'contributions' => $result->contributions,
            'netAmount' => $result->net,
            'deductionAmount' => $deduction,
            'payableAmount' => max(0, $result->net - $deduction),
            'currency' => $result->currency,
            'breakdown' => $breakdown,
            'warnings' => $result->warnings,
        ];
    }

    public function create(array $data, ?int $actorId = null): VacationCalculation
    {
        $payload = $this->normalizePayload($data, null);
        $employee = $this->findEmployee($payload['employeeId']);
        $this->assertNoOverlap($payload['employeeId'], $payload['startDate'], $payload['endDate']);
        $prepared = $this->prepareCalculation($employee, $payload, null);
        $result = $prepared['result'];

        $vacation = new VacationCalculation(
            $employee,
            $payload['startDate'],
            $payload['endDate'],
            $payload['days'],
            $payload['hrOrderId'],
            $payload['absenceId'],
            $payload['manualEarningsKopecks'],
            $payload['manualAverageDailyKopecks'],
            $actorId,
        );
        $vacation->applyCalculation($result);
        $this->vacations->save($vacation);
        $this->applyEnforcement($vacation, $prepared['config']);
        $this->ndfl->syncVacation($vacation);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $vacation->getId(),
            AuditAction::Create,
            $actorId,
            $this->snapshot($vacation),
        );

        return $vacation;
    }

    public function update(int $id, array $data): VacationCalculation
    {
        $vacation = $this->findById($id);
        if (!$vacation->isDraft()) {
            throw VacationStatusConflictException::notDraft($vacation->getStatus(), 'updated');
        }
        if ($data === []) {
            throw new InvalidArgumentException('No fields to update.');
        }
        $current = [
            'employeeId' => $vacation->getEmployeeId(),
            'startDate' => $vacation->getStartDate(),
            'endDate' => $vacation->getEndDate(),
            'days' => $vacation->getDays(),
            'hrOrderId' => $vacation->getHrOrderId(),
            'absenceId' => $vacation->getAbsenceId(),
            'manualEarningsKopecks' => $vacation->getManualEarningsKopecks(),
            'manualAverageDailyKopecks' => $vacation->getManualAverageDailyKopecks(),
        ];
        $merged = $this->normalizePayload($data, $current);
        $employee = $this->findEmployee($merged['employeeId']);
        $this->assertNoOverlap($merged['employeeId'], $merged['startDate'], $merged['endDate'], $id);
        $prepared = $this->prepareCalculation($employee, $merged, $id);
        $vacation->change(
            $employee,
            $merged['startDate'],
            $merged['endDate'],
            $merged['days'],
            $merged['hrOrderId'],
            $merged['absenceId'],
            $merged['manualEarningsKopecks'],
            $merged['manualAverageDailyKopecks'],
        );
        $vacation->applyCalculation($prepared['result']);
        $this->vacations->save($vacation);
        $this->applyEnforcement($vacation, $prepared['config']);
        $this->ndfl->syncVacation($vacation);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            $this->snapshot($vacation),
        );

        return $vacation;
    }

    public function approve(int $id, ?int $actorId = null): VacationCalculation
    {
        $vacation = $this->findById($id);
        if (!$vacation->isDraft()) {
            throw VacationStatusConflictException::notDraft($vacation->getStatus(), 'approved');
        }
        $this->assertNoOverlap($vacation->getEmployeeId(), $vacation->getStartDate(), $vacation->getEndDate(), $id);
        $payload = [
            'employeeId' => $vacation->getEmployeeId(),
            'startDate' => $vacation->getStartDate(),
            'endDate' => $vacation->getEndDate(),
            'days' => $vacation->getDays(),
            'hrOrderId' => $vacation->getHrOrderId(),
            'absenceId' => $vacation->getAbsenceId(),
            'manualEarningsKopecks' => $vacation->getManualEarningsKopecks(),
            'manualAverageDailyKopecks' => $vacation->getManualAverageDailyKopecks(),
        ];
        $prepared = $this->prepareCalculation($vacation->getEmployee(), $payload, $id);
        $vacation->applyCalculation($prepared['result']);
        $vacation->markApproved();
        $this->vacations->save($vacation);
        $this->applyEnforcement($vacation, $prepared['config']);
        $this->ndfl->syncVacation($vacation);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Approve,
            $actorId,
            $this->snapshot($vacation),
        );

        return $vacation;
    }

    public function pay(
        int $id,
        int $walletId,
        ?DateTimeImmutable $date = null,
        ?int $categoryId = null,
        ?int $actorId = null,
        ?int $amount = null,
    ): VacationCalculation {
        $vacation = $this->findById($id);
        if (!$vacation->isApproved() && !$vacation->isPartiallyPaid()) {
            throw VacationStatusConflictException::cannotTransition($vacation->getStatus(), 'paid');
        }
        $payout = $this->payoutService->pay(
            PayrollPayoutSourceType::VACATION->value,
            $id,
            $walletId,
            $date,
            $categoryId,
            $amount,
            sprintf(
                'Отпускные: %s за %s — %s',
                $vacation->getEmployee()->getFullName(),
                $vacation->getStartDate()->format('Y-m-d'),
                $vacation->getEndDate()->format('Y-m-d'),
            ),
        );
        $updated = $this->findById($id);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            $actorId,
            $this->snapshot($updated) + [
                'transactionId' => $payout['transactionId'],
                'amount' => $payout['amount'],
            ],
        );

        return $updated;
    }

    public function cancel(int $id, ?int $actorId = null): VacationCalculation
    {
        $vacation = $this->findById($id);
        if ($vacation->isPaid() || $vacation->hasPayouts()) {
            throw VacationStatusConflictException::cannotTransition($vacation->getStatus(), 'cancelled');
        }
        if ($vacation->isCancelled()) {
            throw VacationStatusConflictException::cannotTransition($vacation->getStatus(), 'cancelled');
        }
        $vacation->markCancelled();
        $this->vacations->save($vacation);
        $this->enforcement->cancelSource('vacation', $id);
        $this->ndfl->syncVacation($vacation);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            $actorId,
            $this->snapshot($vacation),
        );

        return $vacation;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $vacation = $this->findById($id);
        if (!$vacation->isDraft()) {
            throw VacationStatusConflictException::notDraft($vacation->getStatus(), 'deleted');
        }
        $snapshot = $this->snapshot($vacation);
        $this->enforcement->deleteSource('vacation', $id);
        $this->ndfl->deleteSource('vacation', $id);
        $this->vacations->delete($vacation);
        $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId, $snapshot);
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, mixed>|null $existing
     * @return array{employeeId: int, startDate: DateTimeImmutable, endDate: DateTimeImmutable, days: ?int, hrOrderId: ?int, absenceId: ?int, manualEarningsKopecks: ?int, manualAverageDailyKopecks: ?int}
     */
    private function normalizePayload(array $data, ?array $existing): array
    {
        $value = static function (string $key) use ($data, $existing): mixed {
            if (array_key_exists($key, $data)) {
                return $data[$key];
            }

            return $existing[$key] ?? null;
        };
        $employeeIdRaw = $value('employeeId');
        if (!is_int($employeeIdRaw) || $employeeIdRaw < 1) {
            throw new InvalidArgumentException('employeeId must be a positive integer.');
        }
        $employeeId = $employeeIdRaw;
        $startRaw = $value('startDate');
        $endRaw = $value('endDate');
        $start = $startRaw instanceof DateTimeImmutable ? $startRaw->setTime(0, 0, 0) : self::parseDate($startRaw, 'startDate');
        $end = $endRaw instanceof DateTimeImmutable ? $endRaw->setTime(0, 0, 0) : self::parseDate($endRaw, 'endDate');
        if ($start > $end) {
            throw new InvalidArgumentException('startDate must not be later than endDate.');
        }
        $daysRaw = array_key_exists('days', $data)
            ? $data['days']
            : ((array_key_exists('startDate', $data) || array_key_exists('endDate', $data))
                ? null
                : ($existing['days'] ?? null));
        $days = null;
        if ($daysRaw !== null) {
            if (!is_int($daysRaw) || $daysRaw < 1) {
                throw new InvalidArgumentException('days must be a positive integer.');
            }
            $days = $daysRaw;
        }
        $hrOrderId = self::nullablePositiveInt(
            array_key_exists('hrOrderId', $data) ? $data['hrOrderId'] : ($existing['hrOrderId'] ?? null),
            'hrOrderId',
        );
        $absenceId = self::nullablePositiveInt(
            array_key_exists('absenceId', $data) ? $data['absenceId'] : ($existing['absenceId'] ?? null),
            'absenceId',
        );
        $manualEarningsRaw = null;
        foreach (['manualEarningsKopecks', 'manualAverageEarningsKopecks', 'manualBaseKopecks'] as $alias) {
            if (array_key_exists($alias, $data)) {
                $manualEarningsRaw = $data[$alias];
                break;
            }
        }
        if ($manualEarningsRaw === null && !array_key_exists('manualEarningsKopecks', $data)) {
            $manualEarningsRaw = $existing['manualEarningsKopecks'] ?? null;
        }
        $manualEarnings = null;
        if ($manualEarningsRaw !== null) {
            if (!is_int($manualEarningsRaw) || $manualEarningsRaw < 0) {
                throw new InvalidArgumentException('manualEarningsKopecks must be a non-negative integer or null.');
            }
            $manualEarnings = $manualEarningsRaw;
        }
        $manualDailyRaw = array_key_exists('manualAverageDailyKopecks', $data)
            ? $data['manualAverageDailyKopecks']
            : ($existing['manualAverageDailyKopecks'] ?? null);
        $manualDaily = null;
        if ($manualDailyRaw !== null) {
            if (!is_int($manualDailyRaw) || $manualDailyRaw < 0) {
                throw new InvalidArgumentException('manualAverageDailyKopecks must be a non-negative integer or null.');
            }
            $manualDaily = $manualDailyRaw;
        }

        if ($hrOrderId !== null && $this->references !== null) {
            $order = $this->references->hrOrder($hrOrderId);
            if ($order === null) {
                throw new InvalidArgumentException('hrOrderId: HR order not found.');
            }
            if ($order->employeeId !== $employeeId) {
                throw new InvalidArgumentException('hrOrderId: HR order belongs to another employee.');
            }
            if ($order->type !== 'vacation') {
                throw new InvalidArgumentException('hrOrderId: order type must be vacation.');
            }
        }
        if ($absenceId !== null && $this->absenceReferences !== null) {
            $absence = $this->absenceReferences->absence($absenceId);
            if ($absence === null) {
                throw new InvalidArgumentException('absenceId: absence not found.');
            }
            if ($absence->employeeId !== $employeeId) {
                throw new InvalidArgumentException('absenceId: absence belongs to another employee.');
            }
        }

        return [
            'employeeId' => $employeeId,
            'startDate' => $start,
            'endDate' => $end,
            'days' => $days,
            'hrOrderId' => $hrOrderId,
            'absenceId' => $absenceId,
            'manualEarningsKopecks' => $manualEarnings,
            'manualAverageDailyKopecks' => $manualDaily,
        ];
    }

    /**
     * @param array{employeeId: int, startDate: DateTimeImmutable, endDate: DateTimeImmutable, days: ?int, hrOrderId: ?int, absenceId: ?int, manualEarningsKopecks: ?int, manualAverageDailyKopecks: ?int} $payload
     * @return array{result: \App\Module\Payroll\Domain\ValueObject\AccrualCalculationResult, config: PayrollPolicyConfig, average: \App\Module\Payroll\Domain\ValueObject\AverageEarningsResult}
     */
    private function prepareCalculation(Employee $employee, array $payload, ?int $excludeId): array
    {
        $employeeId = $payload['employeeId'];
        $policy = $this->policies->findEffectiveForDate($payload['startDate']);
        if ($policy === null) {
            throw PayrollPolicyMissingException::forDate($payload['startDate']);
        }
        $config = $policy->getConfigValueObject();
        $profile = $this->profiles->findByEmployeeId($employeeId)
            ?? EmployeePayrollProfile::defaultsForEmployee($employeeId);
        $months = $config->vacationAverageMonths;
        $startMonth = new DateTimeImmutable($payload['startDate']->format('Y-m-01'));
        $windowStart = $startMonth->modify('-' . $months . ' months');
        $windowEnd = $startMonth->modify('-1 day');
        $payments = $this->earnings->paymentsForWindow($employeeId, $windowStart, $windowEnd);
        $average = $this->averageCalculator->calculate(new AverageEarningsInput(
            $windowStart,
            $windowEnd,
            $payments,
            $months,
            $config->vacationAverageDaysTenths,
            null,
            $config->vacationExcludedLineCodes,
            $config->vacationExcludedPaymentIds,
            $config->vacationExcludedPeriods,
            $payload['manualEarningsKopecks'],
            $payload['manualAverageDailyKopecks'],
        ));
        $year = (int) $payload['startDate']->format('Y');
        $prior = $this->earnings->priorYearToDate($employeeId, $year, $payload['startDate']);
        $days = $payload['days'] ?? ((int) $payload['startDate']->diff($payload['endDate'])->days + 1);
        $result = $this->calculator->calculate(new VacationCalculationInput(
            $employee,
            $payload['startDate'],
            $payload['endDate'],
            $days,
            $config,
            $profile,
            $average,
            $prior['taxableBase'],
            $prior['ndfl'],
            $prior['contributionBase'],
            $prior['contributions'],
            $policy->getId(),
        ));

        return ['result' => $result, 'config' => $config, 'average' => $average];
    }

    private function applyEnforcement(VacationCalculation $vacation, PayrollPolicyConfig $config): void
    {
        $id = (int) $vacation->getId();
        $result = $this->enforcement->applyToSource(
            'vacation',
            $id,
            $vacation->getEmployeeId(),
            $vacation->getNetAmount(),
            $config,
            $vacation->getStartDate(),
        );
        $vacation->applyEnforcement($result->totalDeduction);
        $this->vacations->save($vacation);
    }

    private function assertNoOverlap(
        int $employeeId,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        ?int $excludeId = null,
    ): void {
        if ($this->vacations->findOverlapping($employeeId, $start, $end, $excludeId, true) !== []) {
            throw VacationOverlapException::create();
        }
    }

    private function findEmployee(int $id): Employee
    {
        return $this->employees->findById($id) ?? throw EmployeeNotFoundException::forId($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(VacationCalculation $vacation): array
    {
        return [
            'employeeId' => $vacation->getEmployeeId(),
            'startDate' => $vacation->getStartDate()->format('Y-m-d'),
            'endDate' => $vacation->getEndDate()->format('Y-m-d'),
            'days' => $vacation->getDays(),
            'status' => $vacation->getStatus(),
            'averageDailyKopecks' => $vacation->getAverageDailyKopecks(),
            'grossAmount' => $vacation->getGrossAmount(),
            'ndfl' => $vacation->getNdfl(),
            'contributions' => $vacation->getContributions(),
            'netAmount' => $vacation->getNetAmount(),
            'deductionAmount' => $vacation->getDeductionAmount(),
            'payableAmount' => $vacation->getPayableAmount(),
        ];
    }

    private static function parseDate(mixed $value, string $field): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value->setTime(0, 0, 0);
        }
        if (!is_string($value) || $value === '') {
            throw new InvalidArgumentException($field . ' must be a Y-m-d date.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($field . ' must be a Y-m-d date.');
        }

        return $date;
    }

    private static function nullablePositiveInt(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_int($value) || $value < 1) {
            throw new InvalidArgumentException($field . ' must be a positive integer or null.');
        }

        return $value;
    }
}
