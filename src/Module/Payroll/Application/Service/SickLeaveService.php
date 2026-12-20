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

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Entity\SickLeave;
use App\Module\Payroll\Domain\Enum\SickLeaveCause;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Exception\SickLeaveCertificateConflictException;
use App\Module\Payroll\Domain\Exception\SickLeaveInPaidPayrollException;
use App\Module\Payroll\Domain\Exception\SickLeaveNotFoundException;
use App\Module\Payroll\Domain\Exception\SickLeaveOverlapException;
use App\Module\Payroll\Domain\Exception\SickLeaveStatusConflictException;
use App\Module\Payroll\Domain\Repository\EmployeePayrollProfileRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPolicyRepositoryInterface;
use App\Module\Payroll\Domain\Repository\SickLeaveRepositoryInterface;
use App\Module\Payroll\Domain\Service\SickLeaveCalculator;
use App\Module\Payroll\Domain\Service\PayrollServiceInterface;
use App\Module\Payroll\Domain\Service\SickLeaveServiceInterface;
use App\Module\Payroll\Domain\ValueObject\SickLeaveCalculationInput;
use App\Module\Payroll\Domain\ValueObject\SickLeaveCalculationResult;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

use function array_key_exists;
use function implode;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function max;
use function mb_strlen;
use function sprintf;
use function trim;

final readonly class SickLeaveService implements SickLeaveServiceInterface
{
    private const ENTITY_TYPE = 'sick_leave';

    public function __construct(
        private SickLeaveRepositoryInterface $sickLeaves,
        private EmployeeRepositoryInterface $employees,
        private PayrollPaymentRepositoryInterface $payments,
        private PayrollPolicyRepositoryInterface $policies,
        private EmployeePayrollProfileRepositoryInterface $profiles,
        private SickLeaveCalculator $calculator,
        private AuditServiceInterface $audit,
        private PayrollServiceInterface $payroll,
    ) {
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?string $cause = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        return $this->sickLeaves->findPage($params, $employeeId, $status, $cause, $from, $to);
    }

    public function findById(int $id): SickLeave
    {
        return $this->sickLeaves->findById($id) ?? throw SickLeaveNotFoundException::forId($id);
    }

    public function preview(array $data): SickLeaveCalculationResult
    {
        $normalized = $this->normalizeNewPayload($data);
        $employee = $this->findEmployee($normalized['employeeId']);

        return $this->calculateFor(
            $employee,
            $normalized['certificateNumber'],
            $normalized['issueDate'],
            $normalized['startDate'],
            $normalized['endDate'],
            $normalized['cause'],
            $normalized['manualEarningsYear1Kopecks'],
            $normalized['manualEarningsYear2Kopecks'],
            $normalized['insuranceExperienceMonthsOverride'],
        );
    }

    public function create(array $data, ?int $actorId = null): SickLeave
    {
        $normalized = $this->normalizeNewPayload($data);
        $employee = $this->findEmployee($normalized['employeeId']);
        $employeeId = (int) $employee->getId();

        if ($this->sickLeaves->existsActiveCertificate($employeeId, $normalized['certificateNumber'])) {
            throw SickLeaveCertificateConflictException::forNumber($normalized['certificateNumber']);
        }

        $result = $this->calculateFor(
            $employee,
            $normalized['certificateNumber'],
            $normalized['issueDate'],
            $normalized['startDate'],
            $normalized['endDate'],
            $normalized['cause'],
            $normalized['manualEarningsYear1Kopecks'],
            $normalized['manualEarningsYear2Kopecks'],
            $normalized['insuranceExperienceMonthsOverride'],
        );

        $sickLeave = new SickLeave(
            $employee,
            $normalized['certificateNumber'],
            $normalized['issueDate'],
            $normalized['startDate'],
            $normalized['endDate'],
            $normalized['cause'],
            $normalized['manualEarningsYear1Kopecks'],
            $normalized['manualEarningsYear2Kopecks'],
            $normalized['insuranceExperienceMonthsOverride'],
            $actorId,
        );
        $sickLeave->applyCalculation($result);
        $this->sickLeaves->save($sickLeave);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $sickLeave->getId(),
            AuditAction::Create,
            $actorId,
            $this->snapshot($sickLeave),
        );

        return $sickLeave;
    }

    public function update(int $id, array $data): SickLeave
    {
        $sickLeave = $this->findById($id);
        if (!$sickLeave->isDraft()) {
            throw SickLeaveStatusConflictException::notDraft($sickLeave->getStatus(), 'updated');
        }
        if ($data === []) {
            throw new InvalidArgumentException('No fields to update.');
        }

        $changes = false;
        $employee = $sickLeave->getEmployee();
        if (array_key_exists('employeeId', $data)) {
            $employeeId = self::positiveInt($data['employeeId'], 'employeeId');
            $employee = $this->findEmployee($employeeId);
            $sickLeave->changeEmployee($employee);
            $changes = true;
        }

        $certificateNumber = $sickLeave->getCertificateNumber();
        if (array_key_exists('certificateNumber', $data)) {
            $certificateNumber = self::certificateNumber($data['certificateNumber']);
            $sickLeave->changeCertificateNumber($certificateNumber);
            $changes = true;
        }

        $issueDate = $sickLeave->getIssueDate();
        if (array_key_exists('issueDate', $data)) {
            $issueDate = self::requiredDate($data['issueDate'], 'issueDate');
            $sickLeave->changeIssueDate($issueDate);
            $changes = true;
        }

        $startDate = $sickLeave->getStartDate();
        $endDate = $sickLeave->getEndDate();
        $periodChanged = false;
        if (array_key_exists('startDate', $data)) {
            $startDate = self::requiredDate($data['startDate'], 'startDate');
            $periodChanged = true;
        }
        if (array_key_exists('endDate', $data)) {
            $endDate = self::requiredDate($data['endDate'], 'endDate');
            $periodChanged = true;
        }
        if ($periodChanged) {
            $sickLeave->changePeriod($startDate, $endDate);
            $changes = true;
        }

        $cause = $sickLeave->getCauseEnum();
        if (array_key_exists('cause', $data)) {
            $cause = self::parseCause($data['cause']);
            $sickLeave->changeCause($cause);
            $changes = true;
        }

        $manualYear1 = $sickLeave->getManualEarningsYear1Kopecks();
        $manualYear2 = $sickLeave->getManualEarningsYear2Kopecks();
        $manualChanged = false;
        if (array_key_exists('manualEarningsYear1Kopecks', $data)) {
            $manualYear1 = self::nullableNonNegative($data['manualEarningsYear1Kopecks'], 'manualEarningsYear1Kopecks');
            $manualChanged = true;
        }
        if (array_key_exists('manualEarningsYear2Kopecks', $data)) {
            $manualYear2 = self::nullableNonNegative($data['manualEarningsYear2Kopecks'], 'manualEarningsYear2Kopecks');
            $manualChanged = true;
        }
        if ($manualChanged) {
            $sickLeave->changeManualEarnings($manualYear1, $manualYear2);
            $changes = true;
        }

        $experienceOverride = $sickLeave->getInsuranceExperienceMonthsOverride();
        if (array_key_exists('insuranceExperienceMonthsOverride', $data)) {
            $experienceOverride = self::nullableNonNegative($data['insuranceExperienceMonthsOverride'], 'insuranceExperienceMonthsOverride');
            $sickLeave->changeInsuranceExperienceMonthsOverride($experienceOverride);
            $changes = true;
        }

        if (!$changes) {
            throw new InvalidArgumentException('No fields to update.');
        }

        $employeeId = (int) $employee->getId();
        if ($this->sickLeaves->existsActiveCertificate($employeeId, $certificateNumber, $id)) {
            throw SickLeaveCertificateConflictException::forNumber($certificateNumber);
        }

        $result = $this->calculateFor(
            $employee,
            $certificateNumber,
            $issueDate,
            $sickLeave->getStartDate(),
            $sickLeave->getEndDate(),
            $cause,
            $manualYear1,
            $manualYear2,
            $experienceOverride,
        );
        $sickLeave->applyCalculation($result);
        $this->sickLeaves->save($sickLeave);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            $this->snapshot($sickLeave),
        );

        return $sickLeave;
    }

    public function approve(int $id, ?int $actorId = null): SickLeave
    {
        $sickLeave = $this->findById($id);
        if (!$sickLeave->isDraft()) {
            throw SickLeaveStatusConflictException::notDraft($sickLeave->getStatus(), 'approved');
        }

        $employee = $sickLeave->getEmployee();
        $employeeId = (int) $employee->getId();
        if ($this->sickLeaves->existsActiveCertificate($employeeId, $sickLeave->getCertificateNumber(), $id)) {
            throw SickLeaveCertificateConflictException::forNumber($sickLeave->getCertificateNumber());
        }
        if ($this->sickLeaves->findApprovedOverlapping(
            $employeeId,
            $sickLeave->getStartDate(),
            $sickLeave->getEndDate(),
            $id,
        ) !== []) {
            throw SickLeaveOverlapException::create();
        }

        $result = $this->calculateFor(
            $employee,
            $sickLeave->getCertificateNumber(),
            $sickLeave->getIssueDate(),
            $sickLeave->getStartDate(),
            $sickLeave->getEndDate(),
            $sickLeave->getCauseEnum(),
            $sickLeave->getManualEarningsYear1Kopecks(),
            $sickLeave->getManualEarningsYear2Kopecks(),
            $sickLeave->getInsuranceExperienceMonthsOverride(),
        );
        $sickLeave->applyCalculation($result);

        $warnings = [];
        $overlappingPayments = [];
        foreach ($this->overlappingPayments($employeeId, $sickLeave) as $payment) {
            if ($payment->isCancelled()) {
                continue;
            }
            $paymentId = (int) $payment->getId();
            $overlappingPayments[] = [
                'paymentId' => $paymentId,
                'status' => $payment->getStatus(),
                'periodStart' => $payment->getPeriodStart()->format('Y-m-d'),
                'periodEnd' => $payment->getPeriodEnd()->format('Y-m-d'),
            ];
            if ($payment->isPaid()) {
                $warnings[] = sprintf(
                    'overlaps_paid_payroll_payment:%d; paid payroll is not recalculated, use manual adjustment in the next period',
                    $paymentId,
                );
            }
        }

        $sickLeave->markApproved(
            [
                'approvedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
                'approvedByUserId' => $actorId,
                'overlappingPayments' => $overlappingPayments,
            ],
            $warnings,
        );
        $this->sickLeaves->save($sickLeave);

        $recalculatedPaymentIds = [];
        $hasFailures = false;
        foreach ($overlappingPayments as $overlap) {
            if ((string) $overlap['status'] !== 'calculated') {
                continue;
            }
            $paymentId = (int) $overlap['paymentId'];
            try {
                $this->payroll->recalculate($paymentId);
                $recalculatedPaymentIds[] = $paymentId;
            } catch (Throwable $exception) {
                $warnings[] = sprintf('payroll_recalculation_failed:%d; %s', $paymentId, $exception->getMessage());
                $hasFailures = true;
            }
        }
        if ($hasFailures) {
            $sickLeave->addWarnings($warnings);
            $this->sickLeaves->save($sickLeave);
        }
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Approve,
            $actorId,
            $this->snapshot($sickLeave) + ['warnings' => $warnings, 'recalculatedPaymentIds' => $recalculatedPaymentIds],
        );

        return $sickLeave;
    }

    public function cancel(int $id, ?int $actorId = null): SickLeave
    {
        $sickLeave = $this->findById($id);
        if ($sickLeave->isCancelled()) {
            throw SickLeaveStatusConflictException::alreadyCancelled();
        }

        $employeeId = (int) $sickLeave->getEmployee()->getId();
        if ($sickLeave->isApproved()) {
            foreach ($this->overlappingPayments($employeeId, $sickLeave) as $payment) {
                if ($payment->isPaid()) {
                    throw SickLeaveInPaidPayrollException::create();
                }
            }
        }

        $wasApproved = $sickLeave->isApproved();
        $statusBefore = $sickLeave->getStatus();
        $sickLeave->markCancelled([
            'cancelledAt' => (new DateTimeImmutable())->format(DATE_ATOM),
            'cancelledByUserId' => $actorId,
        ]);
        $this->sickLeaves->save($sickLeave);

        $recalculatedPaymentIds = [];
        $recalculationErrors = [];
        if ($wasApproved) {
            foreach ($this->overlappingPayments($employeeId, $sickLeave) as $payment) {
                if ($payment->isCancelled() || $payment->isPaid()) {
                    continue;
                }
                if ($payment->getStatus() !== 'calculated') {
                    continue;
                }
                $paymentId = (int) $payment->getId();
                try {
                    $this->payroll->recalculate($paymentId);
                    $recalculatedPaymentIds[] = $paymentId;
                } catch (Throwable $exception) {
                    $recalculationErrors[] = sprintf('%d: %s', $paymentId, $exception->getMessage());
                }
            }
        }
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            $actorId,
            $this->snapshot($sickLeave) + ['statusBefore' => $statusBefore, 'recalculatedPaymentIds' => $recalculatedPaymentIds, 'recalculationErrors' => $recalculationErrors],
        );

        return $sickLeave;
    }

    public function delete(int $id): void
    {
        $sickLeave = $this->findById($id);
        if (!$sickLeave->isDraft()) {
            throw SickLeaveStatusConflictException::notDraft($sickLeave->getStatus(), 'deleted');
        }

        $snapshot = $this->snapshot($sickLeave);
        $this->sickLeaves->delete($sickLeave);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Delete,
            null,
            $snapshot,
        );
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array{employeeId: int, certificateNumber: string, issueDate: DateTimeImmutable, startDate: DateTimeImmutable, endDate: DateTimeImmutable, cause: SickLeaveCause, manualEarningsYear1Kopecks: ?int, manualEarningsYear2Kopecks: ?int, insuranceExperienceMonthsOverride: ?int}
     */
    private function normalizeNewPayload(array $data): array
    {
        $employeeId = self::positiveInt($data['employeeId'] ?? null, 'employeeId');
        $certificateNumber = self::certificateNumber($data['certificateNumber'] ?? null);
        $startDate = self::requiredDate($data['startDate'] ?? null, 'startDate');
        $endDate = self::requiredDate($data['endDate'] ?? null, 'endDate');
        if ($startDate > $endDate) {
            throw new InvalidArgumentException('startDate must not be later than endDate.');
        }
        $issueDate = array_key_exists('issueDate', $data) && $data['issueDate'] !== null && $data['issueDate'] !== ''
            ? self::requiredDate($data['issueDate'], 'issueDate')
            : $startDate;
        $cause = self::parseCause($data['cause'] ?? null);
        $manualYear1 = self::nullableNonNegative($data['manualEarningsYear1Kopecks'] ?? null, 'manualEarningsYear1Kopecks');
        $manualYear2 = self::nullableNonNegative($data['manualEarningsYear2Kopecks'] ?? null, 'manualEarningsYear2Kopecks');
        $experienceOverride = self::nullableNonNegative(
            $data['insuranceExperienceMonthsOverride'] ?? null,
            'insuranceExperienceMonthsOverride',
        );

        return [
            'employeeId' => $employeeId,
            'certificateNumber' => $certificateNumber,
            'issueDate' => $issueDate,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'cause' => $cause,
            'manualEarningsYear1Kopecks' => $manualYear1,
            'manualEarningsYear2Kopecks' => $manualYear2,
            'insuranceExperienceMonthsOverride' => $experienceOverride,
        ];
    }

    private function findEmployee(int $employeeId): Employee
    {
        return $this->employees->findById($employeeId)
            ?? throw EmployeeNotFoundException::forId($employeeId);
    }

    private function calculateFor(
        Employee $employee,
        string $certificateNumber,
        DateTimeImmutable $issueDate,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
        SickLeaveCause $cause,
        ?int $manualYear1,
        ?int $manualYear2,
        ?int $experienceMonthsOverride,
    ): SickLeaveCalculationResult {
        $employeeId = (int) $employee->getId();
        $policy = $this->policies->findEffectiveForDate($endDate);
        if ($policy === null) {
            throw PayrollPolicyMissingException::forDate($endDate);
        }

        $profile = $this->profiles->findByEmployeeId($employeeId)
            ?? EmployeePayrollProfile::defaultsForEmployee($employeeId);

        $startYear = (int) $startDate->format('Y');
        $referenceYear1 = $startYear - 2;
        $referenceYear2 = $startYear - 1;

        $autoYear1 = $this->referenceEarnings($employeeId, $referenceYear1);
        $autoYear2 = $this->referenceEarnings($employeeId, $referenceYear2);
        $earningsYear1 = $manualYear1 ?? $autoYear1;
        $earningsYear2 = $manualYear2 ?? $autoYear2;
        $priorBaseYtd = $this->priorContributionBase($employeeId, $startYear, $startDate);

        return $this->calculator->calculate(new SickLeaveCalculationInput(
            $employee,
            $issueDate,
            $startDate,
            $endDate,
            $cause,
            $policy,
            $profile,
            $referenceYear1,
            $referenceYear2,
            $earningsYear1,
            $earningsYear2,
            $manualYear1 !== null,
            $manualYear2 !== null,
            $experienceMonthsOverride,
            $priorBaseYtd,
            $certificateNumber,
        ));
    }

    private function referenceEarnings(int $employeeId, int $year): int
    {
        $total = 0;
        foreach ($this->payments->findYearForEmployee($employeeId, $year) as $payment) {
            if ($payment->isCancelled()) {
                continue;
            }
            $total += self::paymentContributionBase($payment);
        }

        return $total;
    }

    private function priorContributionBase(int $employeeId, int $year, DateTimeImmutable $startDate): int
    {
        $total = 0;
        $start = $startDate->format('Y-m-d');
        foreach ($this->payments->findYearForEmployee($employeeId, $year) as $payment) {
            if ($payment->isCancelled()) {
                continue;
            }
            if ($payment->getPeriodEnd()->format('Y-m-d') >= $start) {
                continue;
            }
            $total += self::paymentContributionBase($payment);
        }

        return $total;
    }

    private static function paymentContributionBase(PayrollPayment $payment): int
    {
        $breakdown = $payment->getBreakdown();
        if (is_array($breakdown) && is_array($breakdown['bases'] ?? null)) {
            $base = $breakdown['bases']['contributionBase'] ?? null;
            if (is_int($base)) {
                return max(0, $base);
            }
        }

        return max(0, $payment->getGrossAmount());
    }

    /**
     * @return list<PayrollPayment>
     */
    private function overlappingPayments(int $employeeId, SickLeave $sickLeave): array
    {
        return $this->payments->findAll(
            $employeeId,
            null,
            $sickLeave->getStartDate(),
            $sickLeave->getEndDate(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(SickLeave $sickLeave): array
    {
        return [
            'employeeId' => $sickLeave->getEmployeeId(),
            'certificateNumber' => $sickLeave->getCertificateNumber(),
            'startDate' => $sickLeave->getStartDate()->format('Y-m-d'),
            'endDate' => $sickLeave->getEndDate()->format('Y-m-d'),
            'cause' => $sickLeave->getCause(),
            'status' => $sickLeave->getStatus(),
            'employerAmount' => $sickLeave->getEmployerAmount(),
            'sfrAmount' => $sickLeave->getSfrAmount(),
            'ndfl' => $sickLeave->getNdfl(),
            'contributions' => $sickLeave->getContributions(),
            'netAmount' => $sickLeave->getNetAmount(),
            'warnings' => $sickLeave->getWarnings(),
        ];
    }

    private static function positiveInt(mixed $value, string $field): int
    {
        if (!is_int($value) || $value < 1) {
            throw new InvalidArgumentException($field . ' must be a positive integer.');
        }

        return $value;
    }

    private static function certificateNumber(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > 64) {
            throw new InvalidArgumentException('certificateNumber must be 1..64 characters.');
        }

        return trim($value);
    }

    private static function parseCause(mixed $value): SickLeaveCause
    {
        if (!is_string($value) || !in_array($value, SickLeaveCause::values(), true)) {
            throw new InvalidArgumentException('cause must be one of: ' . implode(', ', SickLeaveCause::values()) . '.');
        }

        return SickLeaveCause::from($value);
    }

    private static function nullableNonNegative(mixed $value, string $field): ?int
    {
        if ($value === null) {
            return null;
        }
        if (!is_int($value) || $value < 0) {
            throw new InvalidArgumentException($field . ' must be a non-negative integer or null.');
        }

        return $value;
    }

    private static function requiredDate(mixed $value, string $field): DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            throw new InvalidArgumentException($field . ' must be a Y-m-d date.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($field . ' must be a Y-m-d date.');
        }

        return $date;
    }
}
