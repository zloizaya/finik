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

use App\Module\Attachment\Domain\Entity\Attachment;
use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use App\Module\Attachment\Domain\Service\StorageInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeeBenefit;
use App\Module\Payroll\Domain\Entity\PayrollIncomeEntry;
use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Entity\PayrollPolicy;
use App\Module\Payroll\Domain\Entity\PayrollReportExport;
use App\Module\Payroll\Domain\Entity\SeveranceCalculation;
use App\Module\Payroll\Domain\Entity\VacationCalculation;
use App\Module\Payroll\Domain\Enum\BenefitKind;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\NdflEmployeeDataIncompleteException;
use App\Module\Payroll\Domain\Exception\PayrollReportExportNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeeBenefitRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollIncomeEntryRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPolicyRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollReportExportRepositoryInterface;
use App\Module\Payroll\Domain\Repository\SeveranceCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Repository\VacationCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Service\NdflReportCalculator;
use App\Module\Payroll\Domain\Service\NdflReportServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollEmployeeInnProviderInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;
use DOMDocument;
use InvalidArgumentException;

use function array_key_exists;
use function array_map;
use function bin2hex;
use function count;
use function is_array;
use function is_int;
use function is_string;
use function max;
use function min;
use function preg_match;
use function random_bytes;
use function sprintf;
use function strlen;
use function trim;

final readonly class NdflReportService implements NdflReportServiceInterface
{
    private const ENTITY_EXPORT = 'payroll_report_export';

    public function __construct(
        private PayrollIncomeEntryRepositoryInterface $entries,
        private PayrollPaymentRepositoryInterface $payments,
        private VacationCalculationRepositoryInterface $vacations,
        private EmployeeBenefitRepositoryInterface $benefits,
        private SeveranceCalculationRepositoryInterface $severances,
        private EmployeeRepositoryInterface $employees,
        private PayrollPolicyRepositoryInterface $policies,
        private PayrollReportExportRepositoryInterface $exports,
        private AttachmentRepositoryInterface $attachments,
        private StorageInterface $storage,
        private NdflReportCalculator $calculator,
        private AuditServiceInterface $audit,
        private ?PayrollEmployeeInnProviderInterface $innProvider = null,
    ) {
    }

    public function preview6Ndfl(int $year, int $quarter): array
    {
        $this->syncAll();
        $employees = $this->employeeMap();
        $rows = [];
        foreach ($this->entries->findByYear($year) as $entry) {
            $rowEmployee = $employees[$entry->getEmployeeId()] ?? $this->employees->findById($entry->getEmployeeId());
            if ($rowEmployee !== null && $rowEmployee->isSelfNdflPayer()) {
                continue;
            }
            $rows[] = $this->entryToArray($entry, $employees);
        }
        $report = $this->calculator->build6Ndfl($rows, $year, $quarter);
        $warnings = $report['warnings'] ?? [];
        if (!is_array($warnings)) {
            $warnings = [];
        }
        $report['warnings'] = $warnings;
        $report['sections'] = [
            'section1' => $report['section1'],
            'section2' => $report['section2'],
        ];

        return $report;
    }

    public function list2Ndfl(int $year, ?int $employeeId = null): array
    {
        if ($year < 2000 || $year > 2200) {
            throw new InvalidArgumentException('year must be between 2000 and 2200.');
        }
        if ($employeeId !== null) {
            $this->findEmployee($employeeId);
        }
        $this->syncAll();
        $employees = $this->employeeMap();
        $entriesByEmployee = [];
        foreach ($this->entries->findByYear($year) as $entry) {
            if ($employeeId !== null && $entry->getEmployeeId() !== $employeeId) {
                continue;
            }
            $rowEmployee = $employees[$entry->getEmployeeId()] ?? $this->employees->findById($entry->getEmployeeId());
            if ($rowEmployee !== null && $rowEmployee->isSelfNdflPayer()) {
                continue;
            }
            $entriesByEmployee[] = $this->entryToArray($entry, $employees);
        }
        $aggregated = $this->calculator->build2Ndfl($entriesByEmployee, $year);
        if ($employeeId !== null && !isset($aggregated[$employeeId])) {
            $employee = $this->findEmployee($employeeId);
            $aggregated[$employeeId] = [
                'employeeId' => $employeeId,
                'employeeName' => $employee->getFullName(),
                'incomeCodes' => [],
                'totalIncomeKopecks' => 0,
                'totalDeductionKopecks' => 0,
                'totalTaxableBaseKopecks' => 0,
                'totalTaxAssessedKopecks' => 0,
                'totalTaxWithheldKopecks' => 0,
                'entriesCount' => 0,
                'warnings' => [],
            ];
        }

        $items = [];
        $allWarnings = [];
        foreach ($aggregated as $employeeIdKey => $data) {
            $employee = $employees[$employeeIdKey] ?? $this->employees->findById($employeeIdKey);
            if ($employee === null) {
                continue;
            }
            $inn = $this->innProvider?->innForEmployee($employeeIdKey);
            /** @var list<string> $missingFields */
            $missingFields = [];
            if ($inn === null || trim($inn) === '' || preg_match('/^\d{10}(\d{2})?$/', trim($inn)) !== 1) {
                $missingFields[] = 'inn';
            }
            if ($employee->getBirthDate() === null) {
                $missingFields[] = 'birthDate';
            }
            $address = $employee->getAddress();
            if ($address === null || trim($address) === '') {
                $missingFields[] = 'address';
            }
            if (!in_array($employee->getStatus(), ['active', 'on_leave', 'terminated'], true)) {
                $missingFields[] = 'status';
            }
            $incomeCodes = is_array($data['incomeCodes'] ?? null) ? $data['incomeCodes'] : [];
            if ($incomeCodes === []) {
                $missingFields[] = 'incomeCodes';
            }
            /** @var list<string> $warnings */
            $warnings = [];
            if (is_array($data['warnings'] ?? null)) {
                foreach ($data['warnings'] as $warning) {
                    if (is_string($warning)) {
                        $warnings[] = $warning;
                    }
                }
            }
            if ($missingFields !== []) {
                $warnings[] = 'employee_required_data_missing:' . implode(',', $missingFields);
            }
            foreach ($warnings as $warning) {
                $allWarnings[] = sprintf('employee_%d:%s', $employeeIdKey, $warning);
            }
            $items[] = [
                'employeeId' => $employeeIdKey,
                'employeeName' => $employee->getFullName(),
                'inn' => $inn !== null && trim($inn) !== '' ? trim($inn) : null,
                'birthDate' => $employee->getBirthDate()?->format('Y-m-d'),
                'address' => $employee->getAddress(),
                'status' => $employee->getStatus(),
                'ready' => $missingFields === [],
                'missingFields' => $missingFields,
                'incomeCodes' => $incomeCodes,
                'totalIncomeKopecks' => (int) ($data['totalIncomeKopecks'] ?? 0),
                'totalDeductionKopecks' => (int) ($data['totalDeductionKopecks'] ?? 0),
                'totalTaxableBaseKopecks' => (int) ($data['totalTaxableBaseKopecks'] ?? 0),
                'totalTaxAssessedKopecks' => (int) ($data['totalTaxAssessedKopecks'] ?? 0),
                'totalTaxWithheldKopecks' => (int) ($data['totalTaxWithheldKopecks'] ?? 0),
                'entriesCount' => (int) ($data['entriesCount'] ?? 0),
                'warnings' => array_values(array_unique($warnings)),
            ];
        }

        return [
            'year' => $year,
            'employeeId' => $employeeId,
            'generatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
            'items' => $items,
            'warnings' => array_values(array_unique($allWarnings)),
        ];
    }

    public function create6NdflExport(int $year, int $quarter, ?int $actorId = null): PayrollReportExport
    {
        $report = $this->preview6Ndfl($year, $quarter);
        $xml = $this->render6NdflXml($report);
        $fileName = sprintf('6-ndfl_%d_Q%d.xml', $year, $quarter);
        $warnings = $report['warnings'] ?? [];
        if (!is_array($warnings)) {
            $warnings = [];
        }
        $export = $this->storeExport(
            '6-ndfl',
            $year,
            $quarter,
            null,
            $xml,
            $fileName,
            $actorId,
            ['warnings' => $warnings, 'quarter' => $quarter],
        );
        $this->audit->log(
            self::ENTITY_EXPORT,
            (string) $export->getId(),
            AuditAction::Create,
            $actorId,
            ['reportType' => '6-ndfl', 'year' => $year, 'quarter' => $quarter, 'fileName' => $fileName],
        );

        return $export;
    }

    public function create2NdflExport(int $year, ?int $employeeId = null, ?int $actorId = null): PayrollReportExport
    {
        $list = $this->list2Ndfl($year, $employeeId);
        $items = $list['items'] ?? [];
        if (!is_array($items) || $items === []) {
            throw new InvalidArgumentException('No employees with NDFL entries for the requested year.');
        }
        $incomplete = [];
        foreach ($items as $item) {
            if (!is_array($item) || ($item['ready'] ?? false) === true) {
                continue;
            }
            $missingData = [];
            $rawMissing = $item['missingFields'] ?? null;
            if (is_array($rawMissing)) {
                foreach ($rawMissing as $missingField) {
                    if (is_string($missingField)) {
                        $missingData[] = $missingField;
                    }
                }
            }
            $incomplete[] = [
                'employeeId' => (int) ($item['employeeId'] ?? 0),
                'employeeName' => (string) ($item['employeeName'] ?? ''),
                'missingFields' => $missingData,
            ];
        }
        if ($incomplete !== []) {
            throw NdflEmployeeDataIncompleteException::create($incomplete);
        }
        $xml = $this->render2NdflXml($items, $year);
        $fileName = $employeeId !== null
            ? sprintf('2-ndfl_%d_employee_%d.xml', $year, $employeeId)
            : sprintf('2-ndfl_%d.xml', $year);
        $warnings = $list['warnings'] ?? [];
        if (!is_array($warnings)) {
            $warnings = [];
        }
        $export = $this->storeExport(
            '2-ndfl',
            $year,
            null,
            $employeeId,
            $xml,
            $fileName,
            $actorId,
            ['warnings' => $warnings, 'employeeId' => $employeeId],
        );
        $this->audit->log(
            self::ENTITY_EXPORT,
            (string) $export->getId(),
            AuditAction::Create,
            $actorId,
            ['reportType' => '2-ndfl', 'year' => $year, 'employeeId' => $employeeId, 'fileName' => $fileName],
        );

        return $export;
    }

    public function findExportPage(PaginationParams $params, ?string $reportType = null, ?int $year = null): PaginatedResult
    {
        return $this->exports->findPage($params, $reportType, $year);
    }

    public function findExportById(int $id): PayrollReportExport
    {
        return $this->exports->findById($id) ?? throw PayrollReportExportNotFoundException::forId($id);
    }

    public function downloadExport(int $id): array
    {
        $export = $this->findExportById($id);
        $attachmentId = $export->getAttachmentId();
        $attachment = $attachmentId !== null ? $this->attachments->findById($attachmentId) : null;
        if ($attachment === null) {
            throw new PayrollReportExportNotFoundException('Payroll report export file not found.');
        }
        $contents = $this->storage->read($attachment->getStoragePath());

        return [
            'contents' => $contents,
            'fileName' => $attachment->getFileName(),
            'mimeType' => $attachment->getMimeType(),
        ];
    }

    public function syncAll(): void
    {
        foreach ($this->payments->findAll() as $payment) {
            $this->syncPayrollPayment($payment);
        }
        foreach ($this->vacations->findAll() as $vacation) {
            $this->syncVacation($vacation);
        }
        foreach ($this->benefits->findAll() as $benefit) {
            $this->syncBenefit($benefit);
        }
        foreach ($this->severances->findAll() as $severance) {
            $this->syncSeverance($severance);
        }
    }

    public function syncPayrollPayment(PayrollPayment $payment): void
    {
        $employeeId = (int) $payment->getEmployee()->getId();
        $config = $this->configFor($payment->getPolicyId(), $payment->getPeriodEnd());
        $status = $payment->getStatus();
        if ($status === 'cancelled') {
            $this->markSourceCancelled('payroll', (int) $payment->getId());
            return;
        }
        $incomeCode = $config->incomeCodeFor('salary');
        $breakdown = $payment->getBreakdown();
        $gross = $payment->getGrossAmount();
        $base = $gross;
        if (is_array($breakdown) && is_array($breakdown['bases'] ?? null)) {
            $taxable = $breakdown['bases']['taxableIncome'] ?? null;
            if (is_int($taxable)) {
                $base = max(0, $taxable);
            }
        }
        $deduction = max(0, $gross - $base);
        $ndfl = $payment->getNdfl();
        $this->upsertEntry(
            'payroll',
            (int) $payment->getId(),
            $employeeId,
            [
                'incomeCode' => $incomeCode,
                'period' => $payment->getPeriodEnd(),
                'incomeDate' => $payment->getPeriodEnd(),
                'paymentDate' => $payment->getPaidAt(),
                'amountKopecks' => $gross,
                'deductionKopecks' => $deduction,
                'taxableBaseKopecks' => $base,
                'taxAssessedKopecks' => $ndfl,
                'taxWithheldKopecks' => $payment->isPaid() ? $ndfl : 0,
                'rateBps' => $this->rateBps($breakdown, $config, 1300),
                'sourceStatus' => $status,
                'legacy' => $breakdown === null,
                'meta' => $breakdown === null
                    ? ['derivedFromStoredPayment' => true, 'warning' => 'legacy_payroll_payment_derived']
                    : null,
            ],
            [$incomeCode],
        );
    }

    public function syncVacation(VacationCalculation $vacation): void
    {
        $sourceId = (int) $vacation->getId();
        if ($vacation->isCancelled()) {
            $this->markSourceCancelled('vacation', $sourceId);
            return;
        }
        $config = $this->configFor($vacation->getPolicyId(), $vacation->getStartDate());
        $incomeCode = $config->incomeCodeFor('vacation');
        $breakdown = $vacation->getBreakdown();
        $this->upsertEntry(
            'vacation',
            $sourceId,
            $vacation->getEmployeeId(),
            [
                'incomeCode' => $incomeCode,
                'period' => $vacation->getStartDate(),
                'incomeDate' => $vacation->getStartDate(),
                'paymentDate' => $vacation->getPaidAt(),
                'amountKopecks' => $vacation->getGrossAmount(),
                'deductionKopecks' => 0,
                'taxableBaseKopecks' => $vacation->getGrossAmount(),
                'taxAssessedKopecks' => $vacation->getNdfl(),
                'taxWithheldKopecks' => $vacation->isPaid() ? $vacation->getNdfl() : 0,
                'rateBps' => $this->rateBps($breakdown, $config, 1300),
                'sourceStatus' => $vacation->getStatus(),
                'legacy' => false,
                'meta' => ['days' => $vacation->getDays(), 'startDate' => $vacation->getStartDate()->format('Y-m-d'), 'endDate' => $vacation->getEndDate()->format('Y-m-d')],
            ],
            [$incomeCode],
        );
    }

    public function syncBenefit(EmployeeBenefit $benefit): void
    {
        $sourceId = (int) $benefit->getId();
        if ($benefit->isCancelled()) {
            $this->markSourceCancelled('benefit', $sourceId);
            return;
        }
        if ($benefit->isInformational() || $benefit->getModeEnum()->affectsPayroll() === false) {
            $this->entries->deleteBySource('benefit', $sourceId);
            return;
        }
        $config = $this->configFor($benefit->getPolicyId(), $benefit->getStartDate());
        $codeKey = match ($benefit->getKindEnum()) {
            BenefitKind::MATERNITY => 'benefit_maternity',
            BenefitKind::CHILDCARE => 'benefit_childcare',
        };
        $incomeCode = $config->incomeCodeFor($codeKey);
        $amount = $benefit->getEmployerAmount();
        $base = max(0, $benefit->getTaxableIncome());
        $this->upsertEntry(
            'benefit',
            $sourceId,
            $benefit->getEmployeeId(),
            [
                'incomeCode' => $incomeCode,
                'period' => $benefit->getStartDate(),
                'incomeDate' => $benefit->getStartDate(),
                'paymentDate' => $benefit->getPaidAt(),
                'amountKopecks' => $amount,
                'deductionKopecks' => max(0, $amount - $base),
                'taxableBaseKopecks' => $base,
                'taxAssessedKopecks' => $benefit->getNdfl(),
                'taxWithheldKopecks' => $benefit->isPaid() ? $benefit->getNdfl() : 0,
                'rateBps' => $this->rateBps($benefit->getBreakdown(), $config, 1300),
                'sourceStatus' => $benefit->getStatus(),
                'legacy' => false,
                'meta' => ['kind' => $benefit->getKind(), 'mode' => $benefit->getMode()],
            ],
            [$incomeCode],
        );
    }

    public function syncSeverance(SeveranceCalculation $severance): void
    {
        $sourceId = (int) $severance->getId();
        if ($severance->isCancelled()) {
            $this->markSourceCancelled('severance', $sourceId);
            return;
        }
        $config = $this->configFor($severance->getPolicyId(), $severance->getTerminationDate());
        $breakdown = $severance->getBreakdown();
        $taxableTotal = max(0, $severance->getTaxableAmount());
        $vacationComp = min($severance->getVacationCompensationAmount(), $taxableTotal);
        $taxableSeverance = max(0, $taxableTotal - $vacationComp);
        /** @var list<array{incomeCode: string, amount: int}> $rows */
        $rows = [];
        /** @var list<string> $codes */
        $codes = [];
        if ($vacationComp > 0) {
            $compCode = $config->incomeCodeFor('vacation_compensation');
            $codes[] = $compCode;
            $rows[] = ['incomeCode' => $compCode, 'amount' => $vacationComp];
        }
        if ($taxableSeverance > 0) {
            $code = $config->incomeCodeFor('severance');
            if (!in_array($code, $codes, true)) {
                $codes[] = $code;
                $rows[] = ['incomeCode' => $code, 'amount' => $taxableSeverance];
            } else {
                $lastIndex = count($rows) - 1;
                if ($lastIndex >= 0) {
                    $rows[$lastIndex]['amount'] += $taxableSeverance;
                }
            }
        }
        if ($rows === []) {
            $this->entries->deleteBySource('severance', $sourceId);
            return;
        }
        $ndfl = $severance->getNdfl();
        $allocatedNdfl = 0;
        $rowCount = count($rows);
        foreach ($rows as $index => $row) {
            $share = $index === $rowCount - 1
                ? max(0, $ndfl - $allocatedNdfl)
                : ($taxableTotal > 0 ? Rounding::halfUp($ndfl * $row['amount'], $taxableTotal) : 0);
            $allocatedNdfl += $share;
            $this->upsertEntry(
                'severance',
                $sourceId,
                $severance->getEmployeeId(),
                [
                    'incomeCode' => $row['incomeCode'],
                    'period' => $severance->getTerminationDate(),
                    'incomeDate' => $severance->getTerminationDate(),
                    'paymentDate' => $severance->getPaidAt(),
                    'amountKopecks' => $row['amount'],
                    'deductionKopecks' => 0,
                    'taxableBaseKopecks' => $row['amount'],
                    'taxAssessedKopecks' => $share,
                    'taxWithheldKopecks' => $severance->isPaid() ? $share : 0,
                    'rateBps' => $this->rateBps($breakdown, $config, 1300),
                    'sourceStatus' => $severance->getStatus(),
                    'legacy' => false,
                    'meta' => [
                        'exemptAmountKopecks' => $severance->getExemptAmount(),
                        'severanceAmountKopecks' => $severance->getSeveranceAmount(),
                        'unusedVacationDays' => $severance->getUnusedVacationDays(),
                    ],
                ],
                $codes,
            );
        }
        $this->deleteStaleCodes('severance', $sourceId, $codes);
    }

    public function deleteSource(string $sourceType, int $sourceId): void
    {
        $this->entries->deleteBySource($sourceType, $sourceId);
    }

    /**
     * @param array{incomeCode: string, period: DateTimeImmutable, incomeDate: DateTimeImmutable, paymentDate: ?DateTimeImmutable, amountKopecks: int, deductionKopecks: int, taxableBaseKopecks: int, taxAssessedKopecks: int, taxWithheldKopecks: int, rateBps: int, sourceStatus: string, legacy: bool, meta: ?array} $fields
     * @param list<string> $desiredCodes
     */
    private function upsertEntry(
        string $sourceType,
        int $sourceId,
        int $employeeId,
        array $fields,
        array $desiredCodes,
    ): void {
        $existing = $this->entries->findBySourceCode($sourceType, $sourceId, $fields['incomeCode']);
        if ($existing !== null) {
            $existing->updateFromSource(
                $employeeId,
                $fields['incomeCode'],
                $fields['period'],
                $fields['incomeDate'],
                $fields['paymentDate'],
                $fields['amountKopecks'],
                $fields['deductionKopecks'],
                $fields['taxableBaseKopecks'],
                $fields['taxAssessedKopecks'],
                $fields['taxWithheldKopecks'],
                $fields['rateBps'],
                $fields['sourceStatus'],
                $fields['legacy'],
                $fields['meta'],
            );
            $this->entries->save($existing);
        } else {
            $this->entries->save(new PayrollIncomeEntry(
                $employeeId,
                $sourceType,
                $sourceId,
                $fields['incomeCode'],
                $fields['period'],
                $fields['incomeDate'],
                $fields['paymentDate'],
                $fields['amountKopecks'],
                $fields['deductionKopecks'],
                $fields['taxableBaseKopecks'],
                $fields['taxAssessedKopecks'],
                $fields['taxWithheldKopecks'],
                $fields['rateBps'],
                $fields['sourceStatus'],
                $fields['legacy'],
                $fields['meta'],
            ));
        }
        $this->deleteStaleCodes($sourceType, $sourceId, $desiredCodes);
    }

    /**
     * @param list<string> $desiredCodes
     */
    private function deleteStaleCodes(string $sourceType, int $sourceId, array $desiredCodes): void
    {
        foreach ($this->entries->findBySource($sourceType, $sourceId) as $entry) {
            if (!in_array($entry->getIncomeCode(), $desiredCodes, true)) {
                $this->entries->delete($entry);
            }
        }
    }

    private function markSourceCancelled(string $sourceType, int $sourceId): void
    {
        foreach ($this->entries->findBySource($sourceType, $sourceId) as $entry) {
            $entry->updateFromSource(
                $entry->getEmployeeId(),
                $entry->getIncomeCode(),
                $entry->getPeriod(),
                $entry->getIncomeDate(),
                $entry->getPaymentDate(),
                $entry->getAmountKopecks(),
                $entry->getDeductionKopecks(),
                $entry->getTaxableBaseKopecks(),
                $entry->getTaxAssessedKopecks(),
                0,
                $entry->getRateBps(),
                'cancelled',
                $entry->isLegacy(),
                $entry->getMeta(),
            );
            $this->entries->save($entry);
        }
    }

    private function configFor(?int $policyId, DateTimeImmutable $date): PayrollPolicyConfig
    {
        $policy = $policyId !== null ? $this->policies->findById($policyId) : null;
        if (!$policy instanceof PayrollPolicy) {
            $policy = $this->policies->findEffectiveForDate($date);
        }
        if ($policy instanceof PayrollPolicy) {
            return $policy->getConfigValueObject();
        }

        return PayrollPolicyConfig::fromArray([
            'ndflBrackets' => [['upToKopecks' => null, 'rateBps' => 1300]],
            'contributionBaseLimitKopecks' => 0,
            'contributionTariffs' => [['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510]],
        ]);
    }

    /**
     * @param array<array-key, mixed>|null $breakdown
     */
    private function rateBps(?array $breakdown, PayrollPolicyConfig $config, int $fallback): int
    {
        $ndfl = is_array($breakdown) ? ($breakdown['ndfl'] ?? null) : null;
        if (is_array($ndfl)) {
            $rate = $ndfl['rateBps'] ?? null;
            if (is_int($rate)) {
                return $rate;
            }
            $brackets = $ndfl['brackets'] ?? null;
            if (is_array($brackets)) {
                $last = $fallback;
                foreach ($brackets as $bracket) {
                    if (is_array($bracket) && (int) ($bracket['taxableInBracket'] ?? 0) > 0 && is_int($bracket['rateBps'] ?? null)) {
                        $last = (int) $bracket['rateBps'];
                    }
                }
                return $last;
            }
            if (($ndfl['mode'] ?? null) === 'non_resident_flat') {
                return $config->nonResidentNdflBps;
            }
        }

        return $fallback;
    }

    /**
     * @return array<int, Employee>
     */
    private function employeeMap(): array
    {
        $map = [];
        foreach ($this->employees->findAll() as $employee) {
            $id = $employee->getId();
            if ($id !== null) {
                $map[$id] = $employee;
            }
        }

        return $map;
    }

    /**
     * @param array<int, Employee> $employees
     * @return array<string, mixed>
     */
    private function entryToArray(PayrollIncomeEntry $entry, array $employees): array
    {
        $employee = $employees[$entry->getEmployeeId()] ?? null;

        return [
            'employeeId' => $entry->getEmployeeId(),
            'employeeName' => $employee?->getFullName() ?? '',
            'sourceType' => $entry->getSourceType(),
            'sourceId' => $entry->getSourceId(),
            'period' => $entry->getPeriod()->format('Y-m-d'),
            'incomeDate' => $entry->getIncomeDate()->format('Y-m-d'),
            'paymentDate' => $entry->getPaymentDate()?->format('Y-m-d'),
            'incomeCode' => $entry->getIncomeCode(),
            'amountKopecks' => $entry->getAmountKopecks(),
            'deductionKopecks' => $entry->getDeductionKopecks(),
            'taxableBaseKopecks' => $entry->getTaxableBaseKopecks(),
            'taxAssessedKopecks' => $entry->getTaxAssessedKopecks(),
            'taxWithheldKopecks' => $entry->getTaxWithheldKopecks(),
            'rateBps' => $entry->getRateBps(),
            'sourceStatus' => $entry->getSourceStatus(),
            'legacy' => $entry->isLegacy(),
            'meta' => $entry->getMeta(),
        ];
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function storeExport(
        string $reportType,
        int $year,
        ?int $quarter,
        ?int $employeeId,
        string $contents,
        string $fileName,
        ?int $actorId,
        array $extra,
    ): PayrollReportExport {
        $storagePath = sprintf(
            'payroll/reports/%s/%s.xml',
            (new DateTimeImmutable())->format('Y/m'),
            bin2hex(random_bytes(16)),
        );
        $this->storage->write($storagePath, $contents);
        $export = new PayrollReportExport(
            $reportType,
            $year,
            $fileName,
            'application/xml',
            strlen($contents),
            $quarter,
            $employeeId,
            $extra,
            $actorId,
        );
        $this->exports->save($export);
        $exportId = $export->getId();
        if ($exportId === null) {
            throw new InvalidArgumentException('Failed to persist payroll report export.');
        }
        $attachment = new Attachment(
            entityType: Attachment::ENTITY_TYPE_PAYROLL_REPORT,
            entityId: (string) $exportId,
            fileName: $fileName,
            mimeType: 'application/xml',
            size: strlen($contents),
            storagePath: $storagePath,
            uploadedBy: (string) ($actorId ?? 0),
            meta: ['reportType' => $reportType, 'year' => $year, 'quarter' => $quarter, 'employeeId' => $employeeId],
        );
        $this->attachments->save($attachment);
        $export->setAttachmentId($attachment->getId());
        $this->exports->save($export);

        return $export;
    }

    /**
     * @param array<string, mixed> $report
     */
    private function render6NdflXml(array $report): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $root = $dom->createElement('Расчет6НДФЛ');
        $root->setAttribute('Год', (string) $report['year']);
        $root->setAttribute('Квартал', (string) $report['quarter']);
        $root->setAttribute('ПериодС', (string) $report['periodStart']);
        $root->setAttribute('ПериодПо', (string) $report['periodEnd']);
        $root->setAttribute('ДатаФормирования', (string) $report['generatedAt']);
        $dom->appendChild($root);

        $section1 = $dom->createElement('Раздел1');
        foreach (is_array($report['section1'] ?? null) ? $report['section1'] : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $item = $dom->createElement('Ставка');
            $item->setAttribute('Процент', (string) ($row['rateLabel'] ?? ''));
            $item->setAttribute('КодСтавкиБазисныеПункты', (string) ($row['rateBps'] ?? 0));
            $item->setAttribute('Доход', (string) ($row['line020'] ?? 0));
            $item->setAttribute('Вычеты', (string) ($row['line030'] ?? 0));
            $item->setAttribute('База', (string) ($row['taxableBaseKopecks'] ?? 0));
            $item->setAttribute('НалогИсчислен', (string) ($row['line040'] ?? 0));
            $item->setAttribute('НалогУдержан', (string) ($row['line070'] ?? 0));
            $section1->appendChild($item);
        }
        $root->appendChild($section1);

        $section2 = $dom->createElement('Раздел2');
        foreach (is_array($report['section2'] ?? null) ? $report['section2'] : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $item = $dom->createElement('Выплата');
            $item->setAttribute('КодДохода', (string) ($row['incomeCode'] ?? ''));
            $item->setAttribute('ДатаДохода', (string) ($row['dateOfReceipt'] ?? ''));
            $item->setAttribute('ДатаУдержания', (string) ($row['dateOfWithholding'] ?? ''));
            $item->setAttribute('ДатаПеречисления', (string) ($row['paymentDate'] ?? ''));
            $item->setAttribute('СрокУплаты', (string) ($row['deadlineDate'] ?? ''));
            $item->setAttribute('СуммаДохода', (string) ($row['amountKopecks'] ?? 0));
            $item->setAttribute('СуммаНалога', (string) ($row['taxWithheldKopecks'] ?? 0));
            $item->setAttribute('Количество', (string) ($row['count'] ?? 0));
            $section2->appendChild($item);
        }
        $root->appendChild($section2);

        $totals = $dom->createElement('Итоги');
        $totalsData = $report['totals'] ?? null;
        foreach (['incomeKopecks', 'deductionKopecks', 'taxableBaseKopecks', 'taxAssessedKopecks', 'taxWithheldKopecks'] as $key) {
            $totalValue = is_array($totalsData) ? ($totalsData[$key] ?? 0) : 0;
            $totals->setAttribute($key, (string) $totalValue);
        }
        $root->appendChild($totals);

        $warnings = $dom->createElement('Предупреждения');
        foreach (is_array($report['warnings'] ?? null) ? $report['warnings'] : [] as $warning) {
            if (!is_string($warning)) {
                continue;
            }
            $warnings->appendChild($dom->createElement('Предупреждение'))->appendChild($dom->createTextNode($warning));
        }
        $root->appendChild($warnings);

        $xml = $dom->saveXML();

        return $xml === false ? '' : $xml;
    }

    /**
     * @param array<array-key, mixed> $items
     */
    private function render2NdflXml(array $items, int $year): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $root = $dom->createElement('Справки2НДФЛ');
        $root->setAttribute('Год', (string) $year);
        $root->setAttribute('ДатаФормирования', (new DateTimeImmutable())->format(DATE_ATOM));
        $dom->appendChild($root);

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $cert = $dom->createElement('Справка');
            $cert->setAttribute('ИдентификаторСотрудника', (string) ($item['employeeId'] ?? ''));
            $cert->setAttribute('ФИО', (string) ($item['employeeName'] ?? ''));
            $cert->setAttribute('ИНН', (string) ($item['inn'] ?? ''));
            $cert->setAttribute('ДатаРождения', (string) ($item['birthDate'] ?? ''));
            $cert->setAttribute('Адрес', (string) ($item['address'] ?? ''));
            $cert->setAttribute('Статус', (string) ($item['status'] ?? ''));
            $incomes = $dom->createElement('Доходы');
            foreach (is_array($item['incomeCodes'] ?? null) ? $item['incomeCodes'] : [] as $income) {
                if (!is_array($income)) {
                    continue;
                }
                $node = $dom->createElement('Доход');
                $node->setAttribute('Код', (string) ($income['incomeCode'] ?? ''));
                $node->setAttribute('Сумма', (string) ($income['amountKopecks'] ?? 0));
                $node->setAttribute('Вычет', (string) ($income['deductionKopecks'] ?? 0));
                $node->setAttribute('База', (string) ($income['taxableBaseKopecks'] ?? 0));
                $node->setAttribute('НалогИсчислен', (string) ($income['taxAssessedKopecks'] ?? 0));
                $node->setAttribute('НалогУдержан', (string) ($income['taxWithheldKopecks'] ?? 0));
                $node->setAttribute('Количество', (string) ($income['entriesCount'] ?? 0));
                $incomes->appendChild($node);
            }
            $cert->appendChild($incomes);
            $totals = $dom->createElement('Итоги');
            $totals->setAttribute('Доход', (string) ($item['totalIncomeKopecks'] ?? 0));
            $totals->setAttribute('Вычеты', (string) ($item['totalDeductionKopecks'] ?? 0));
            $totals->setAttribute('База', (string) ($item['totalTaxableBaseKopecks'] ?? 0));
            $totals->setAttribute('НалогИсчислен', (string) ($item['totalTaxAssessedKopecks'] ?? 0));
            $totals->setAttribute('НалогУдержан', (string) ($item['totalTaxWithheldKopecks'] ?? 0));
            $cert->appendChild($totals);
            $root->appendChild($cert);
        }

        $xml = $dom->saveXML();

        return $xml === false ? '' : $xml;
    }

    private function findEmployee(int $id): Employee
    {
        return $this->employees->findById($id) ?? throw EmployeeNotFoundException::forId($id);
    }
}
