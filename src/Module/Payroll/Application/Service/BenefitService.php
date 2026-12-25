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
use App\Module\Payroll\Domain\Entity\BenefitAccrual;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeeBenefit;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Enum\BenefitKind;
use App\Module\Payroll\Domain\Enum\BenefitMode;
use App\Module\Payroll\Domain\Exception\BenefitInformationalException;
use App\Module\Payroll\Domain\Exception\BenefitNotFoundException;
use App\Module\Payroll\Domain\Exception\BenefitStatusConflictException;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Repository\BenefitAccrualRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeBenefitRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeePayrollProfileRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPolicyRepositoryInterface;
use App\Module\Payroll\Domain\Service\BenefitCalculator;
use App\Module\Payroll\Domain\Service\BenefitServiceInterface;
use App\Module\Payroll\Domain\Service\EnforcementServiceInterface;
use App\Module\Payroll\Domain\Service\NdflReportServiceInterface;
use App\Module\Payroll\Domain\ValueObject\BenefitCalculationInput;
use App\Module\Payroll\Domain\ValueObject\BenefitCalculationResult;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function array_key_exists;
use function in_array;
use function is_int;
use function is_string;
use function max;
use function sprintf;
use function trim;

final readonly class BenefitService implements BenefitServiceInterface
{
    private const ENTITY_TYPE = 'employee_benefit';

    public function __construct(
        private EmployeeBenefitRepositoryInterface $benefits,
        private BenefitAccrualRepositoryInterface $accruals,
        private EmployeeRepositoryInterface $employees,
        private PayrollPolicyRepositoryInterface $policies,
        private EmployeePayrollProfileRepositoryInterface $profiles,
        private PayrollEarningsSupport $earnings,
        private BenefitCalculator $calculator,
        private EnforcementServiceInterface $enforcement,
        private NdflReportServiceInterface $ndfl,
        private AuditServiceInterface $audit,
        private PayrollPayoutServiceInterface $payoutService,
    ) {
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $kind = null,
        ?string $status = null,
        ?string $mode = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        return $this->benefits->findPage($params, $employeeId, $kind, $status, $mode, $from, $to);
    }

    public function findById(int $id): EmployeeBenefit
    {
        return $this->benefits->findById($id) ?? throw BenefitNotFoundException::forId($id);
    }

    public function preview(array $data): array
    {
        $payload = $this->normalizePayload($data, null);
        $employee = $this->findEmployee($payload['employeeId']);
        $prepared = $this->prepareCalculation($employee, $payload);
        $result = $prepared['result'];
        $deduction = 0;
        if ($payload['mode']->affectsPayroll() && $result->netAmount > 0) {
            $deduction = $this->enforcement->previewForEmployee(
                $payload['employeeId'],
                $result->netAmount,
                $prepared['config'],
                $payload['startDate'],
            )->totalDeduction;
        }
        $breakdown = $result->breakdown;
        $breakdown['enforcementPreview'] = [
            'deductionAmount' => $deduction,
            'payableAmount' => max(0, $result->netAmount - $deduction),
        ];

        return [
            'employeeId' => $employee->getId(),
            'employeeName' => $employee->getFullName(),
            'kind' => $payload['kind']->value,
            'kindLabel' => $payload['kind']->label(),
            'mode' => $payload['mode']->value,
            'modeLabel' => $payload['mode']->label(),
            'isInformational' => $payload['mode']->isInformational(),
            'affectsPayroll' => $payload['mode']->affectsPayroll(),
            'startDate' => $payload['startDate']->format('Y-m-d'),
            'endDate' => $payload['endDate']?->format('Y-m-d'),
            'maternityCase' => $payload['maternityCase'],
            'childOrder' => $payload['childOrder'],
            'days' => array_sum(array_map(static fn (array $row): int => (int) ($row['days'] ?? 0), $result->accruals)),
            'policyId' => $result->policyId,
            'grossAmount' => $result->grossAmount,
            'informationalAmount' => $result->informationalAmount,
            'employerAmount' => $result->employerAmount,
            'ndfl' => $result->ndfl,
            'contributions' => $result->contributions,
            'netAmount' => $result->netAmount,
            'deductionAmount' => $deduction,
            'payableAmount' => max(0, $result->netAmount - $deduction),
            'taxableIncome' => $result->taxableIncome,
            'currency' => $result->currency,
            'accruals' => $result->accruals,
            'breakdown' => $breakdown,
            'warnings' => $result->warnings,
        ];
    }

    public function create(array $data, ?int $actorId = null): EmployeeBenefit
    {
        $payload = $this->normalizePayload($data, null);
        $employee = $this->findEmployee($payload['employeeId']);
        $prepared = $this->prepareCalculation($employee, $payload);
        $result = $prepared['result'];

        $benefit = new EmployeeBenefit(
            $employee,
            $payload['kind'],
            $payload['mode'],
            $payload['startDate'],
            $payload['endDate'],
            $payload['maternityCase'],
            $payload['childOrder'],
            $payload['manualEarningsYear1Kopecks'],
            $payload['manualEarningsYear2Kopecks'],
            $payload['manualExcludedDays'],
            $payload['manualAmountKopecks'],
            $actorId,
        );
        $benefit->applyCalculation($result, $result->accruals);
        $this->benefits->save($benefit);
        $benefitId = (int) $benefit->getId();
        $this->replaceAccruals($benefitId, $result);
        $this->applyEnforcement($benefit, $prepared['config']);
        $this->ndfl->syncBenefit($benefit);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $benefit->getId(),
            AuditAction::Create,
            $actorId,
            $this->snapshot($benefit),
        );

        return $benefit;
    }

    public function update(int $id, array $data): EmployeeBenefit
    {
        $benefit = $this->findById($id);
        if (!$benefit->isDraft()) {
            throw BenefitStatusConflictException::notDraft($benefit->getStatus(), 'updated');
        }
        if ($data === []) {
            throw new InvalidArgumentException('No fields to update.');
        }
        $current = [
            'employeeId' => $benefit->getEmployeeId(),
            'kind' => $benefit->getKind(),
            'mode' => $benefit->getMode(),
            'startDate' => $benefit->getStartDate(),
            'endDate' => $benefit->getEndDate(),
            'maternityCase' => $benefit->getMaternityCase(),
            'childOrder' => $benefit->getChildOrder(),
            'manualEarningsYear1Kopecks' => $benefit->getManualEarningsYear1Kopecks(),
            'manualEarningsYear2Kopecks' => $benefit->getManualEarningsYear2Kopecks(),
            'manualExcludedDays' => $benefit->getManualExcludedDays(),
            'manualAmountKopecks' => $benefit->getManualAmountKopecks(),
        ];
        $merged = $this->normalizePayload($data, $current);
        $employee = $this->findEmployee($merged['employeeId']);
        $prepared = $this->prepareCalculation($employee, $merged);
        $result = $prepared['result'];
        $benefit->change(
            $employee,
            $merged['kind'],
            $merged['mode'],
            $merged['startDate'],
            $merged['endDate'],
            $merged['maternityCase'],
            $merged['childOrder'],
            $merged['manualEarningsYear1Kopecks'],
            $merged['manualEarningsYear2Kopecks'],
            $merged['manualExcludedDays'],
            $merged['manualAmountKopecks'],
        );
        $benefit->applyCalculation($result, $result->accruals);
        $this->benefits->save($benefit);
        $this->replaceAccruals($id, $result);
        $this->applyEnforcement($benefit, $prepared['config']);
        $this->ndfl->syncBenefit($benefit);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            $this->snapshot($benefit),
        );

        return $benefit;
    }

    public function approve(int $id, ?int $actorId = null): EmployeeBenefit
    {
        $benefit = $this->findById($id);
        if (!$benefit->isDraft()) {
            throw BenefitStatusConflictException::notDraft($benefit->getStatus(), 'approved');
        }
        $payload = [
            'employeeId' => $benefit->getEmployeeId(),
            'kind' => $benefit->getKindEnum(),
            'mode' => $benefit->getModeEnum(),
            'startDate' => $benefit->getStartDate(),
            'endDate' => $benefit->getEndDate(),
            'maternityCase' => $benefit->getMaternityCase(),
            'childOrder' => $benefit->getChildOrder(),
            'manualEarningsYear1Kopecks' => $benefit->getManualEarningsYear1Kopecks(),
            'manualEarningsYear2Kopecks' => $benefit->getManualEarningsYear2Kopecks(),
            'manualExcludedDays' => $benefit->getManualExcludedDays(),
            'manualAmountKopecks' => $benefit->getManualAmountKopecks(),
        ];
        $prepared = $this->prepareCalculation($benefit->getEmployee(), $payload);
        $benefit->applyCalculation($prepared['result'], $prepared['result']->accruals);
        $benefit->markApproved();
        $this->benefits->save($benefit);
        $this->replaceAccruals($id, $prepared['result']);
        $this->applyEnforcement($benefit, $prepared['config']);
        $this->ndfl->syncBenefit($benefit);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Approve,
            $actorId,
            $this->snapshot($benefit),
        );

        return $benefit;
    }

    public function pay(
        int $id,
        int $walletId,
        ?DateTimeImmutable $date = null,
        ?int $categoryId = null,
        ?int $actorId = null,
        ?int $amount = null,
    ): EmployeeBenefit {
        $benefit = $this->findById($id);
        if (!$benefit->isApproved() && !$benefit->isPartiallyPaid()) {
            throw BenefitStatusConflictException::cannotTransition($benefit->getStatus(), 'paid');
        }
        if ($benefit->isInformational()) {
            throw BenefitInformationalException::cannotPay();
        }
        $payout = $this->payoutService->pay(
            PayrollPayoutSourceType::BENEFIT->value,
            $id,
            $walletId,
            $date,
            $categoryId,
            $amount,
            sprintf(
                'Пособие: %s (%s)',
                $benefit->getEmployee()->getFullName(),
                $benefit->getKindEnum()->label(),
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

    public function cancel(int $id, ?int $actorId = null): EmployeeBenefit
    {
        $benefit = $this->findById($id);
        if ($benefit->isPaid() || $benefit->hasPayouts()) {
            throw BenefitStatusConflictException::cannotTransition($benefit->getStatus(), 'cancelled');
        }
        if ($benefit->isCancelled()) {
            throw BenefitStatusConflictException::cannotTransition($benefit->getStatus(), 'cancelled');
        }
        $benefit->markCancelled();
        $this->benefits->save($benefit);
        $this->enforcement->cancelSource('benefit', $id);
        $this->ndfl->syncBenefit($benefit);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            $actorId,
            $this->snapshot($benefit),
        );

        return $benefit;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $benefit = $this->findById($id);
        if (!$benefit->isDraft()) {
            throw BenefitStatusConflictException::notDraft($benefit->getStatus(), 'deleted');
        }
        $snapshot = $this->snapshot($benefit);
        $this->enforcement->deleteSource('benefit', $id);
        $this->ndfl->deleteSource('benefit', $id);
        $this->accruals->deleteByBenefit($id);
        $this->benefits->delete($benefit);
        $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId, $snapshot);
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, mixed>|null $existing
     * @return array{employeeId: int, kind: BenefitKind, mode: BenefitMode, startDate: DateTimeImmutable, endDate: ?DateTimeImmutable, maternityCase: ?string, childOrder: int, manualEarningsYear1Kopecks: ?int, manualEarningsYear2Kopecks: ?int, manualExcludedDays: ?int, manualAmountKopecks: ?int}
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
        $kindRaw = $get('kind');
        if (!is_string($kindRaw) || BenefitKind::tryFrom($kindRaw) === null) {
            throw new InvalidArgumentException('kind must be one of: ' . implode(', ', BenefitKind::values()) . '.');
        }
        $modeRaw = $get('mode') ?? BenefitMode::INFORMATIONAL->value;
        if (!is_string($modeRaw) || BenefitMode::tryFrom($modeRaw) === null) {
            throw new InvalidArgumentException('mode must be one of: ' . implode(', ', BenefitMode::values()) . '.');
        }
        $startRaw = $get('startDate');
        $start = $startRaw instanceof DateTimeImmutable ? $startRaw->setTime(0, 0, 0) : self::parseDate($startRaw, 'startDate');
        $endRaw = array_key_exists('endDate', $data) ? $data['endDate'] : ($existing['endDate'] ?? null);
        $end = null;
        if ($endRaw !== null && $endRaw !== '') {
            $end = $endRaw instanceof DateTimeImmutable ? $endRaw->setTime(0, 0, 0) : self::parseDate($endRaw, 'endDate');
        }
        if ($end !== null && $end < $start) {
            throw new InvalidArgumentException('endDate must not be earlier than startDate.');
        }
        $caseRaw = array_key_exists('maternityCase', $data) ? $data['maternityCase'] : ($existing['maternityCase'] ?? null);
        $maternityCase = null;
        if ($caseRaw !== null && $caseRaw !== '') {
            if (!is_string($caseRaw) || !in_array($caseRaw, ['normal', 'complicated', 'multiple'], true)) {
                throw new InvalidArgumentException('maternityCase must be normal, complicated or multiple.');
            }
            $maternityCase = $caseRaw;
        }
        if (BenefitKind::from($kindRaw) === BenefitKind::MATERNITY && $maternityCase === null) {
            $maternityCase = 'normal';
        }
        $childOrderRaw = array_key_exists('childOrder', $data) ? $data['childOrder'] : ($existing['childOrder'] ?? 1);
        if (!is_int($childOrderRaw) || $childOrderRaw < 1) {
            throw new InvalidArgumentException('childOrder must be a positive integer.');
        }
        $manualYear1 = self::nullableNonNegativeInt(
            array_key_exists('manualEarningsYear1Kopecks', $data)
                ? $data['manualEarningsYear1Kopecks']
                : ($existing['manualEarningsYear1Kopecks'] ?? null),
            'manualEarningsYear1Kopecks',
        );
        $manualYear2 = self::nullableNonNegativeInt(
            array_key_exists('manualEarningsYear2Kopecks', $data)
                ? $data['manualEarningsYear2Kopecks']
                : ($existing['manualEarningsYear2Kopecks'] ?? null),
            'manualEarningsYear2Kopecks',
        );
        $manualExcludedDays = self::nullableNonNegativeInt(
            array_key_exists('manualExcludedDays', $data)
                ? $data['manualExcludedDays']
                : ($existing['manualExcludedDays'] ?? null),
            'manualExcludedDays',
        );
        if ($manualExcludedDays !== null && $manualExcludedDays > 3650) {
            throw new InvalidArgumentException('manualExcludedDays is too large.');
        }
        $manualAmount = self::nullableNonNegativeInt(
            array_key_exists('manualAmountKopecks', $data)
                ? $data['manualAmountKopecks']
                : ($existing['manualAmountKopecks'] ?? null),
            'manualAmountKopecks',
        );

        return [
            'employeeId' => $employeeId,
            'kind' => BenefitKind::from($kindRaw),
            'mode' => BenefitMode::from($modeRaw),
            'startDate' => $start,
            'endDate' => $end,
            'maternityCase' => $maternityCase,
            'childOrder' => $childOrderRaw,
            'manualEarningsYear1Kopecks' => $manualYear1,
            'manualEarningsYear2Kopecks' => $manualYear2,
            'manualExcludedDays' => $manualExcludedDays,
            'manualAmountKopecks' => $manualAmount,
        ];
    }

    /**
     * @param array{employeeId: int, kind: BenefitKind, mode: BenefitMode, startDate: DateTimeImmutable, endDate: ?DateTimeImmutable, maternityCase: ?string, childOrder: int, manualEarningsYear1Kopecks: ?int, manualEarningsYear2Kopecks: ?int, manualExcludedDays: ?int, manualAmountKopecks: ?int} $payload
     * @return array{result: BenefitCalculationResult, config: PayrollPolicyConfig}
     */
    private function prepareCalculation(Employee $employee, array $payload): array
    {
        $policy = $this->policies->findEffectiveForDate($payload['startDate']);
        if ($policy === null) {
            throw PayrollPolicyMissingException::forDate($payload['startDate']);
        }
        $config = $policy->getConfigValueObject();
        $employeeId = $payload['employeeId'];
        $profile = $this->profiles->findByEmployeeId($employeeId)
            ?? EmployeePayrollProfile::defaultsForEmployee($employeeId);
        $year = (int) $payload['startDate']->format('Y');
        $autoYear1 = $this->earnings->referenceEarningsContributionBase($employeeId, $year - 2);
        $autoYear2 = $this->earnings->referenceEarningsContributionBase($employeeId, $year - 1);
        $earnings1 = $payload['manualEarningsYear1Kopecks'] ?? $autoYear1;
        $earnings2 = $payload['manualEarningsYear2Kopecks'] ?? $autoYear2;
        $prior = $this->earnings->priorYearToDate($employeeId, $year, $payload['startDate']);
        $result = $this->calculator->calculate(new BenefitCalculationInput(
            $employee,
            $payload['kind'],
            $payload['mode'],
            $payload['startDate'],
            $payload['endDate'],
            $payload['maternityCase'] ?? 'normal',
            $payload['childOrder'],
            $config,
            $profile,
            $earnings1,
            $earnings2,
            $payload['manualEarningsYear1Kopecks'] !== null,
            $payload['manualEarningsYear2Kopecks'] !== null,
            $payload['manualExcludedDays'] ?? 0,
            $payload['manualAmountKopecks'],
            $prior['taxableBase'],
            $prior['ndfl'],
            $prior['contributionBase'],
            $prior['contributions'],
            $policy->getId(),
        ));

        return ['result' => $result, 'config' => $config];
    }

    private function replaceAccruals(int $benefitId, BenefitCalculationResult $result): void
    {
        $entities = [];
        foreach ($result->accruals as $row) {
            $entities[] = new BenefitAccrual(
                $benefitId,
                new DateTimeImmutable((string) $row['monthStart']),
                new DateTimeImmutable((string) $row['monthEnd']),
                new DateTimeImmutable((string) $row['periodStart']),
                new DateTimeImmutable((string) $row['periodEnd']),
                (int) $row['days'],
                (int) $row['grossAmount'],
                (int) $row['ndfl'],
                (int) $row['contributions'],
                (int) $row['netAmount'],
                (bool) $row['isInformational'],
            );
        }
        $this->accruals->replaceForBenefit($benefitId, $entities);
    }

    private function applyEnforcement(EmployeeBenefit $benefit, PayrollPolicyConfig $config): void
    {
        if (!$benefit->getModeEnum()->affectsPayroll() || $benefit->getNetAmount() <= 0) {
            $this->enforcement->deleteSource('benefit', (int) $benefit->getId());
            $benefit->applyEnforcement(0);
            $this->benefits->save($benefit);
            return;
        }
        $result = $this->enforcement->applyToSource(
            'benefit',
            (int) $benefit->getId(),
            $benefit->getEmployeeId(),
            $benefit->getNetAmount(),
            $config,
            $benefit->getStartDate(),
        );
        $benefit->applyEnforcement($result->totalDeduction);
        $this->benefits->save($benefit);
    }

    private function findEmployee(int $id): Employee
    {
        return $this->employees->findById($id) ?? throw EmployeeNotFoundException::forId($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(EmployeeBenefit $benefit): array
    {
        return [
            'employeeId' => $benefit->getEmployeeId(),
            'kind' => $benefit->getKind(),
            'mode' => $benefit->getMode(),
            'startDate' => $benefit->getStartDate()->format('Y-m-d'),
            'endDate' => $benefit->getEndDate()?->format('Y-m-d'),
            'status' => $benefit->getStatus(),
            'grossAmount' => $benefit->getGrossAmount(),
            'informationalAmount' => $benefit->getInformationalAmount(),
            'employerAmount' => $benefit->getEmployerAmount(),
            'ndfl' => $benefit->getNdfl(),
            'contributions' => $benefit->getContributions(),
            'netAmount' => $benefit->getNetAmount(),
            'deductionAmount' => $benefit->getDeductionAmount(),
            'payableAmount' => $benefit->getPayableAmount(),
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

    private static function nullableNonNegativeInt(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_int($value) || $value < 0) {
            throw new InvalidArgumentException($field . ' must be a non-negative integer or null.');
        }

        return $value;
    }
}
