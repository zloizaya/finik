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
use App\Module\Payroll\Domain\Entity\SeveranceCalculation;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Exception\SeveranceCalculationNotFoundException;
use App\Module\Payroll\Domain\Exception\SeveranceStatusConflictException;
use App\Module\Payroll\Domain\Repository\EmployeePayrollProfileRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPolicyRepositoryInterface;
use App\Module\Payroll\Domain\Repository\SeveranceCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Repository\VacationCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Service\AverageEarningsCalculator;
use App\Module\Payroll\Domain\Service\EnforcementServiceInterface;
use App\Module\Payroll\Domain\Service\NdflReportServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollEmployeeReferenceProviderInterface;
use App\Module\Payroll\Domain\Service\SeveranceCalculator;
use App\Module\Payroll\Domain\Service\SeveranceServiceInterface;
use App\Module\Payroll\Domain\ValueObject\AverageEarningsInput;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Module\Payroll\Domain\ValueObject\SeveranceCalculationInput;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function array_key_exists;
use function is_array;
use function is_int;
use function is_string;
use function max;
use function sprintf;
use function trim;

final readonly class SeveranceService implements SeveranceServiceInterface
{
    private const ENTITY_TYPE = 'severance_calculation';

    public function __construct(
        private SeveranceCalculationRepositoryInterface $severances,
        private VacationCalculationRepositoryInterface $vacations,
        private EmployeeRepositoryInterface $employees,
        private PayrollPolicyRepositoryInterface $policies,
        private EmployeePayrollProfileRepositoryInterface $profiles,
        private PayrollEarningsSupport $earnings,
        private AverageEarningsCalculator $averageCalculator,
        private SeveranceCalculator $calculator,
        private EnforcementServiceInterface $enforcement,
        private NdflReportServiceInterface $ndfl,
        private AuditServiceInterface $audit,
        private PayrollPayoutServiceInterface $payoutService,
        private ?PayrollEmployeeReferenceProviderInterface $references = null,
    ) {
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        return $this->severances->findPage($params, $employeeId, $status, $from, $to);
    }

    public function findById(int $id): SeveranceCalculation
    {
        return $this->severances->findById($id)
            ?? throw SeveranceCalculationNotFoundException::forId($id);
    }

    public function preview(array $data): array
    {
        $payload = $this->normalizePayload($data, null);
        $employee = $this->findEmployee($payload['employeeId']);
        $prepared = $this->prepareCalculation($employee, $payload);
        $result = $prepared['result'];
        $deduction = $this->enforcement->previewForEmployee(
            $payload['employeeId'],
            $result->net,
            $prepared['config'],
            $payload['terminationDate'],
        )->totalDeduction;
        $breakdown = $result->breakdown;
        $breakdown['enforcementPreview'] = [
            'deductionAmount' => $deduction,
            'payableAmount' => max(0, $result->net - $deduction),
        ];

        return [
            'employeeId' => $employee->getId(),
            'employeeName' => $employee->getFullName(),
            'terminationHrOrderId' => $payload['terminationHrOrderId'],
            'contractId' => $payload['contractId'],
            'terminationDate' => $payload['terminationDate']->format('Y-m-d'),
            'severanceDays' => $prepared['severanceDays'],
            'severanceMultiplierBps' => $prepared['severanceMultiplierBps'],
            'unusedVacationDays' => $prepared['unusedVacationDays'],
            'unusedVacationDaysSource' => $payload['unusedVacationDays'] !== null ? 'manual' : 'derived',
            'policyId' => $result->policyId,
            'averageEarningsKopecks' => $prepared['average']->earningsKopecks,
            'averageDailyKopecks' => $prepared['average']->averageDailyKopecks,
            'severanceAmountKopecks' => (int) ($result->breakdown['severanceAmountKopecks'] ?? 0),
            'vacationCompensationKopecks' => (int) ($result->breakdown['vacationCompensationKopecks'] ?? 0),
            'exemptAmountKopecks' => (int) ($result->breakdown['exemptAmountKopecks'] ?? 0),
            'taxableAmountKopecks' => $result->taxableIncome,
            'grossAmount' => $result->gross,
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

    public function create(array $data, ?int $actorId = null): SeveranceCalculation
    {
        $payload = $this->normalizePayload($data, null);
        $employee = $this->findEmployee($payload['employeeId']);
        $prepared = $this->prepareCalculation($employee, $payload);
        $calculation = new SeveranceCalculation(
            $employee,
            $payload['terminationDate'],
            $prepared['severanceDays'],
            $prepared['severanceMultiplierBps'],
            $prepared['unusedVacationDays'],
            $payload['terminationHrOrderId'],
            $payload['contractId'],
            $actorId,
        );
        $calculation->applyCalculation($prepared['result']);
        $this->severances->save($calculation);
        $this->applyEnforcement($calculation, $prepared['config']);
        $this->ndfl->syncSeverance($calculation);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $calculation->getId(),
            AuditAction::Create,
            $actorId,
            $this->snapshot($calculation),
        );

        return $calculation;
    }

    public function update(int $id, array $data): SeveranceCalculation
    {
        $calculation = $this->findById($id);
        if (!$calculation->isDraft()) {
            throw SeveranceStatusConflictException::notDraft($calculation->getStatus(), 'updated');
        }
        if ($data === []) {
            throw new InvalidArgumentException('No fields to update.');
        }
        $current = [
            'employeeId' => $calculation->getEmployeeId(),
            'terminationDate' => $calculation->getTerminationDate(),
            'severanceDays' => $calculation->getSeveranceDays(),
            'severanceMultiplierBps' => $calculation->getSeveranceMultiplierBps(),
            'unusedVacationDays' => $calculation->getUnusedVacationDays(),
            'terminationHrOrderId' => $calculation->getTerminationHrOrderId(),
            'contractId' => $calculation->getContractId(),
        ];
        $merged = $this->normalizePayload($data, $current);
        $employee = $this->findEmployee($merged['employeeId']);
        $prepared = $this->prepareCalculation($employee, $merged);
        $calculation->change(
            $employee,
            $merged['terminationDate'],
            $prepared['severanceDays'],
            $prepared['severanceMultiplierBps'],
            $prepared['unusedVacationDays'],
            $merged['terminationHrOrderId'],
            $merged['contractId'],
        );
        $calculation->applyCalculation($prepared['result']);
        $this->severances->save($calculation);
        $this->applyEnforcement($calculation, $prepared['config']);
        $this->ndfl->syncSeverance($calculation);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            $this->snapshot($calculation),
        );

        return $calculation;
    }

    public function approve(int $id, ?int $actorId = null): SeveranceCalculation
    {
        $calculation = $this->findById($id);
        if (!$calculation->isDraft()) {
            throw SeveranceStatusConflictException::notDraft($calculation->getStatus(), 'approved');
        }
        $payload = [
            'employeeId' => $calculation->getEmployeeId(),
            'terminationDate' => $calculation->getTerminationDate(),
            'severanceDays' => $calculation->getSeveranceDays(),
            'severanceMultiplierBps' => $calculation->getSeveranceMultiplierBps(),
            'unusedVacationDays' => $calculation->getUnusedVacationDays(),
            'terminationHrOrderId' => $calculation->getTerminationHrOrderId(),
            'contractId' => $calculation->getContractId(),
        ];
        $prepared = $this->prepareCalculation($calculation->getEmployee(), $payload);
        $calculation->applyCalculation($prepared['result']);
        $calculation->markApproved();
        $this->severances->save($calculation);
        $this->applyEnforcement($calculation, $prepared['config']);
        $this->ndfl->syncSeverance($calculation);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Approve,
            $actorId,
            $this->snapshot($calculation),
        );

        return $calculation;
    }

    public function pay(
        int $id,
        int $walletId,
        ?DateTimeImmutable $date = null,
        ?int $categoryId = null,
        ?int $actorId = null,
        ?int $amount = null,
    ): SeveranceCalculation {
        $calculation = $this->findById($id);
        if (!$calculation->isApproved() && !$calculation->isPartiallyPaid()) {
            throw SeveranceStatusConflictException::cannotTransition($calculation->getStatus(), 'paid');
        }
        $payout = $this->payoutService->pay(
            PayrollPayoutSourceType::SEVERANCE->value,
            $id,
            $walletId,
            $date,
            $categoryId,
            $amount,
            sprintf(
                'Расчёт при увольнении: %s',
                $calculation->getEmployee()->getFullName(),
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

    public function cancel(int $id, ?int $actorId = null): SeveranceCalculation
    {
        $calculation = $this->findById($id);
        if ($calculation->isPaid() || $calculation->hasPayouts()) {
            throw SeveranceStatusConflictException::cannotTransition($calculation->getStatus(), 'cancelled');
        }
        if ($calculation->isCancelled()) {
            throw SeveranceStatusConflictException::cannotTransition($calculation->getStatus(), 'cancelled');
        }
        $calculation->markCancelled();
        $this->severances->save($calculation);
        $this->enforcement->cancelSource('severance', $id);
        $this->ndfl->syncSeverance($calculation);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            $actorId,
            $this->snapshot($calculation),
        );

        return $calculation;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $calculation = $this->findById($id);
        if (!$calculation->isDraft()) {
            throw SeveranceStatusConflictException::notDraft($calculation->getStatus(), 'deleted');
        }
        $snapshot = $this->snapshot($calculation);
        $this->enforcement->deleteSource('severance', $id);
        $this->ndfl->deleteSource('severance', $id);
        $this->severances->delete($calculation);
        $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId, $snapshot);
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, mixed>|null $existing
     * @return array{employeeId: int, terminationDate: DateTimeImmutable, severanceDays: int, severanceMultiplierBps: int, unusedVacationDays: ?int, terminationHrOrderId: ?int, contractId: ?int}
     */
    private function normalizePayload(array $data, ?array $existing): array
    {
        $get = static function (string $key) use ($data, $existing): mixed {
            if (array_key_exists($key, $data)) {
                return $data[$key];
            }

            return $existing[$key] ?? null;
        };
        $employeeId = $get('employeeId');
        if (!is_int($employeeId) || $employeeId < 1) {
            throw new InvalidArgumentException('employeeId must be a positive integer.');
        }
        $orderId = self::nullablePositiveInt($get('terminationHrOrderId'), 'terminationHrOrderId');
        $contractId = self::nullablePositiveInt($get('contractId'), 'contractId');
        $dateRaw = $get('terminationDate');
        $terminationDate = null;
        if ($dateRaw instanceof DateTimeImmutable) {
            $terminationDate = $dateRaw->setTime(0, 0, 0);
        } elseif (is_string($dateRaw) && $dateRaw !== '') {
            $terminationDate = self::parseDate($dateRaw, 'terminationDate');
        }
        if ($orderId !== null && $this->references !== null) {
            $order = $this->references->hrOrder($orderId);
            if ($order === null) {
                throw new InvalidArgumentException('terminationHrOrderId: HR order not found.');
            }
            if ($order->employeeId !== $employeeId) {
                throw new InvalidArgumentException('terminationHrOrderId: HR order belongs to another employee.');
            }
            if ($order->type !== 'termination') {
                throw new InvalidArgumentException('terminationHrOrderId: order type must be termination.');
            }
            if ($terminationDate === null) {
                $payloadDate = $order->payload['terminationDate'] ?? null;
                if (is_string($payloadDate) && $payloadDate !== '') {
                    $terminationDate = self::parseDate($payloadDate, 'terminationDate');
                } else {
                    $terminationDate = $order->date->setTime(0, 0, 0);
                }
            }
        }
        if ($contractId !== null && $this->references !== null) {
            $contract = $this->references->contract($contractId);
            if ($contract === null) {
                throw new InvalidArgumentException('contractId: employment contract not found.');
            }
            if ($contract->employeeId !== $employeeId) {
                throw new InvalidArgumentException('contractId: contract belongs to another employee.');
            }
        }
        if ($terminationDate === null) {
            throw new InvalidArgumentException('terminationDate is required.');
        }
        $daysRaw = $get('severanceDays');
        $severanceDays = null;
        if ($daysRaw !== null) {
            if (!is_int($daysRaw) || $daysRaw < 1) {
                throw new InvalidArgumentException('severanceDays must be a positive integer.');
            }
            $severanceDays = $daysRaw;
        }
        $multiplierRaw = $get('severanceMultiplierBps');
        $multiplier = null;
        if ($multiplierRaw !== null) {
            if (!is_int($multiplierRaw) || $multiplierRaw < 1 || $multiplierRaw > 100000) {
                throw new InvalidArgumentException('severanceMultiplierBps must be between 1 and 100000.');
            }
            $multiplier = $multiplierRaw;
        }
        $unusedRaw = array_key_exists('unusedVacationDays', $data)
            ? $data['unusedVacationDays']
            : ($existing['unusedVacationDays'] ?? null);
        $unused = null;
        if ($unusedRaw !== null) {
            if (!is_int($unusedRaw) || $unusedRaw < 0) {
                throw new InvalidArgumentException('unusedVacationDays must be a non-negative integer.');
            }
            $unused = $unusedRaw;
        }

        return [
            'employeeId' => $employeeId,
            'terminationDate' => $terminationDate,
            'severanceDays' => $severanceDays ?? 0,
            'severanceMultiplierBps' => $multiplier ?? 0,
            'unusedVacationDays' => $unused,
            'terminationHrOrderId' => $orderId,
            'contractId' => $contractId,
        ];
    }

    /**
     * @param array{employeeId: int, terminationDate: DateTimeImmutable, severanceDays: int, severanceMultiplierBps: int, unusedVacationDays: ?int, terminationHrOrderId: ?int, contractId: ?int} $payload
     * @return array{result: \App\Module\Payroll\Domain\ValueObject\AccrualCalculationResult, config: PayrollPolicyConfig, average: \App\Module\Payroll\Domain\ValueObject\AverageEarningsResult, unusedVacationDays: int, severanceDays: int, severanceMultiplierBps: int}
     */
    private function prepareCalculation(Employee $employee, array $payload): array
    {
        $employeeId = $payload['employeeId'];
        $policy = $this->policies->findEffectiveForDate($payload['terminationDate']);
        if ($policy === null) {
            throw PayrollPolicyMissingException::forDate($payload['terminationDate']);
        }
        $config = $policy->getConfigValueObject();
        $profile = $this->profiles->findByEmployeeId($employeeId)
            ?? EmployeePayrollProfile::defaultsForEmployee($employeeId);
        $severanceDays = $payload['severanceDays'] > 0
            ? $payload['severanceDays']
            : $config->severanceDefaultDays;
        $multiplier = $payload['severanceMultiplierBps'] > 0
            ? $payload['severanceMultiplierBps']
            : $config->severanceDefaultMultiplierBps;
        $months = $config->severanceAverageMonths;
        $monthStart = new DateTimeImmutable($payload['terminationDate']->format('Y-m-01'));
        $windowStart = $monthStart->modify('-' . $months . ' months');
        $windowEnd = $monthStart->modify('-1 day');
        $workingDays = $this->earnings->workingDaysInWindow($windowStart, $windowEnd);
        $payments = $this->earnings->paymentsForWindow($employeeId, $windowStart, $windowEnd);
        $average = $this->averageCalculator->calculate(new AverageEarningsInput(
            $windowStart,
            $windowEnd,
            $payments,
            $months,
            $config->vacationAverageDaysTenths,
            $workingDays,
            $config->vacationExcludedLineCodes,
            $config->vacationExcludedPaymentIds,
            $config->vacationExcludedPeriods,
        ));
        if ($payload['unusedVacationDays'] !== null) {
            $unusedDays = $payload['unusedVacationDays'];
        } else {
            $used = 0;
            $year = (int) $payload['terminationDate']->format('Y');
            foreach ($this->vacations->findApprovedForYear($employeeId, $year) as $vacation) {
                $used += $vacation->getDays();
            }
            $unusedDays = max(0, $config->annualVacationDays - $used);
        }
        $year = (int) $payload['terminationDate']->format('Y');
        $prior = $this->earnings->priorYearToDate($employeeId, $year, $payload['terminationDate']);
        $result = $this->calculator->calculate(new SeveranceCalculationInput(
            $employee,
            $payload['terminationDate'],
            $severanceDays,
            $multiplier,
            $unusedDays,
            $config,
            $profile,
            $average,
            $prior['taxableBase'],
            $prior['ndfl'],
            $prior['contributionBase'],
            $prior['contributions'],
            $policy->getId(),
        ));

        return [
            'result' => $result,
            'config' => $config,
            'average' => $average,
            'unusedVacationDays' => $unusedDays,
            'severanceDays' => $severanceDays,
            'severanceMultiplierBps' => $multiplier,
        ];
    }

    private function applyEnforcement(SeveranceCalculation $calculation, PayrollPolicyConfig $config): void
    {
        $result = $this->enforcement->applyToSource(
            'severance',
            (int) $calculation->getId(),
            $calculation->getEmployeeId(),
            $calculation->getNetAmount(),
            $config,
            $calculation->getTerminationDate(),
        );
        $calculation->applyEnforcement($result->totalDeduction);
        $this->severances->save($calculation);
    }

    private function findEmployee(int $id): Employee
    {
        return $this->employees->findById($id) ?? throw EmployeeNotFoundException::forId($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(SeveranceCalculation $calculation): array
    {
        return [
            'employeeId' => $calculation->getEmployeeId(),
            'terminationDate' => $calculation->getTerminationDate()->format('Y-m-d'),
            'terminationHrOrderId' => $calculation->getTerminationHrOrderId(),
            'contractId' => $calculation->getContractId(),
            'status' => $calculation->getStatus(),
            'severanceAmount' => $calculation->getSeveranceAmount(),
            'vacationCompensationAmount' => $calculation->getVacationCompensationAmount(),
            'grossAmount' => $calculation->getGrossAmount(),
            'ndfl' => $calculation->getNdfl(),
            'contributions' => $calculation->getContributions(),
            'netAmount' => $calculation->getNetAmount(),
            'deductionAmount' => $calculation->getDeductionAmount(),
            'payableAmount' => $calculation->getPayableAmount(),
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
