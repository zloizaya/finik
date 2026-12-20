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

use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EnforcementDocument;
use App\Module\Payroll\Domain\Entity\EnforcementWithholding;
use App\Module\Payroll\Domain\Enum\EnforcementDocumentKind;
use App\Module\Payroll\Domain\Enum\EnforcementDocumentStatus;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\EnforcementDocumentNotFoundException;
use App\Module\Payroll\Domain\Exception\EnforcementWithholdingNotFoundException;
use App\Module\Payroll\Domain\Exception\EnforcementWithholdingStatusConflictException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EnforcementDocumentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EnforcementWithholdingRepositoryInterface;
use App\Module\Payroll\Domain\Service\EnforcementCalculator;
use App\Module\Payroll\Domain\Service\EnforcementServiceInterface;
use App\Module\Payroll\Domain\ValueObject\EnforcementCalculationResult;
use App\Module\Payroll\Domain\ValueObject\EnforcementDocumentInfo;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function array_key_exists;
use function fputcsv;
use function fopen;
use function is_array;
use function is_int;
use function is_string;
use function json_encode;
use function rewind;
use function sprintf;
use function stream_get_contents;
use function trim;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

final readonly class EnforcementService implements EnforcementServiceInterface
{
    private const ENTITY_DOCUMENT = 'enforcement_document';
    private const ENTITY_WITHHOLDING = 'enforcement_withholding';

    public function __construct(
        private EnforcementDocumentRepositoryInterface $documents,
        private EnforcementWithholdingRepositoryInterface $withholdings,
        private EmployeeRepositoryInterface $employees,
        private EnforcementCalculator $calculator,
        private AuditServiceInterface $audit,
        private ?AttachmentRepositoryInterface $attachments = null,
    ) {
    }

    public function findDocumentPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?string $kind = null,
    ): PaginatedResult {
        return $this->documents->findPage($params, $employeeId, $status, $kind);
    }

    public function findDocumentById(int $id): EnforcementDocument
    {
        return $this->documents->findById($id)
            ?? throw EnforcementDocumentNotFoundException::forId($id);
    }

    public function createDocument(array $data, ?int $actorId = null): EnforcementDocument
    {
        $employeeId = self::requiredPositiveInt($data['employeeId'] ?? null, 'employeeId');
        $employee = $this->findEmployee($employeeId);
        $normalized = $this->normalizePayload($data, [
            'kind' => null,
            'recipient' => null,
            'basisDocument' => null,
            'percentBps' => null,
            'fixedAmountKopecks' => null,
            'periodStart' => null,
            'periodEnd' => null,
            'maxWithholdingBps' => null,
            'priority' => 100,
            'scanAttachmentId' => null,
            'status' => EnforcementDocumentStatus::ACTIVE->value,
        ], true);
        $document = new EnforcementDocument(
            $employee,
            $normalized['kind'],
            $normalized['recipient'],
            $normalized['basisDocument'],
            $normalized['percentBps'],
            $normalized['fixedAmountKopecks'],
            $normalized['periodStart'],
            $normalized['periodEnd'],
            $normalized['maxWithholdingBps'],
            $normalized['priority'],
            $normalized['scanAttachmentId'],
            $normalized['status'],
            $actorId,
        );
        $this->documents->save($document);
        $this->audit->log(
            self::ENTITY_DOCUMENT,
            (string) $document->getId(),
            AuditAction::Create,
            $actorId,
            $this->snapshotDocument($document),
        );

        return $document;
    }

    public function updateDocument(int $id, array $data, ?int $actorId = null): EnforcementDocument
    {
        $document = $this->findDocumentById($id);
        if ($data === []) {
            throw new InvalidArgumentException('No fields to update.');
        }
        $employee = $document->getEmployee();
        if (array_key_exists('employeeId', $data)) {
            $employee = $this->findEmployee(self::requiredPositiveInt($data['employeeId'], 'employeeId'));
        }
        $defaults = [
            'kind' => $document->getKind(),
            'recipient' => $document->getRecipient(),
            'basisDocument' => $document->getBasisDocument(),
            'percentBps' => $document->getPercentBps(),
            'fixedAmountKopecks' => $document->getFixedAmountKopecks(),
            'periodStart' => $document->getPeriodStart()->format('Y-m-d'),
            'periodEnd' => $document->getPeriodEnd()?->format('Y-m-d'),
            'maxWithholdingBps' => $document->getMaxWithholdingBps(),
            'priority' => $document->getPriority(),
            'scanAttachmentId' => $document->getScanAttachmentId(),
            'status' => $document->getStatus(),
        ];
        $normalized = $this->normalizePayload($data, $defaults, false);
        $document->change(
            $employee,
            EnforcementDocumentKind::from($normalized['kind']),
            $normalized['recipient'],
            $normalized['basisDocument'],
            $normalized['percentBps'],
            $normalized['fixedAmountKopecks'],
            $normalized['periodStart'],
            $normalized['periodEnd'],
            $normalized['maxWithholdingBps'],
            $normalized['priority'],
            $normalized['scanAttachmentId'],
            EnforcementDocumentStatus::from($normalized['status']),
        );
        $this->documents->save($document);
        $this->audit->log(
            self::ENTITY_DOCUMENT,
            (string) $id,
            AuditAction::Update,
            $actorId,
            $this->snapshotDocument($document),
        );

        return $document;
    }

    public function deleteDocument(int $id, ?int $actorId = null): void
    {
        $document = $this->findDocumentById($id);
        $snapshot = $this->snapshotDocument($document);
        $this->documents->delete($document);
        $this->audit->log(self::ENTITY_DOCUMENT, (string) $id, AuditAction::Delete, $actorId, $snapshot);
    }

    public function findWithholdingPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?int $documentId = null,
        ?string $status = null,
        ?string $sourceType = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        return $this->withholdings->findPage(
            $params,
            $employeeId,
            $documentId,
            $status,
            $sourceType,
            $from,
            $to,
        );
    }

    public function findWithholdingById(int $id): EnforcementWithholding
    {
        return $this->withholdings->findById($id)
            ?? throw EnforcementWithholdingNotFoundException::forId($id);
    }

    public function markTransferred(int $id, ?int $actorId = null): EnforcementWithholding
    {
        $withholding = $this->findWithholdingById($id);
        if ($withholding->getStatusEnum()->value !== 'withheld') {
            throw new EnforcementWithholdingStatusConflictException('Enforcement withholding cannot be marked transferred.');
        }
        try {
            $withholding->markTransferred();
        } catch (InvalidArgumentException $e) {
            throw new EnforcementWithholdingStatusConflictException($e->getMessage());
        }
        $this->withholdings->save($withholding);
        $this->audit->log(
            self::ENTITY_WITHHOLDING,
            (string) $id,
            AuditAction::Update,
            $actorId,
            [
                'status' => ['from' => 'withheld', 'to' => 'transferred'],
                'transferredAmount' => $withholding->getTransferredAmount(),
            ],
        );

        return $withholding;
    }

    public function buildRegister(DateTimeImmutable $from, DateTimeImmutable $to, string $format): string
    {
        $from = $from->setTime(0, 0, 0);
        $to = $to->setTime(0, 0, 0);
        if ($from > $to) {
            throw new InvalidArgumentException('"from" must not be after "to".');
        }
        if ($format !== 'csv' && $format !== 'json') {
            throw new InvalidArgumentException('format must be csv or json.');
        }
        $rows = $this->withholdings->findForRegister($from, $to);
        $employees = $this->employeeNames();
        $items = [];
        $totalWithheld = 0;
        $totalTransferred = 0;
        $totalArrears = 0;
        foreach ($rows as $row) {
            $document = $this->documents->findById($row->getDocumentId());
            $items[] = [
                'id' => $row->getId(),
                'documentId' => $row->getDocumentId(),
                'employeeId' => $row->getEmployeeId(),
                'employeeName' => $employees[$row->getEmployeeId()] ?? null,
                'kind' => $document?->getKind(),
                'recipient' => $document?->getRecipient(),
                'basisDocument' => $document?->getBasisDocument(),
                'sourceType' => $row->getSourceType(),
                'sourceId' => $row->getSourceId(),
                'accrualDate' => $row->getAccrualDate()->format('Y-m-d'),
                'baseAmount' => $row->getBaseAmount(),
                'claimedAmount' => $row->getClaimedAmount(),
                'withheldAmount' => $row->getWithheldAmount(),
                'transferredAmount' => $row->getTransferredAmount(),
                'arrearsBefore' => $row->getArrearsBefore(),
                'arrearsAfter' => $row->getArrearsAfter(),
                'status' => $row->getStatus(),
                'statusLabel' => $row->getStatusEnum()->label(),
            ];
            $totalWithheld += $row->getWithheldAmount();
            $totalTransferred += $row->getTransferredAmount();
            $totalArrears += $row->getArrearsAfter();
        }

        if ($format === 'json') {
            return json_encode([
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'generatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
                'items' => $items,
                'totals' => [
                    'count' => count($items),
                    'withheldAmount' => $totalWithheld,
                    'transferredAmount' => $totalTransferred,
                    'arrearsAmount' => $totalArrears,
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new InvalidArgumentException('Failed to open temporary stream.');
        }
        fputcsv($stream, [
            'id', 'documentId', 'employeeId', 'employeeName', 'kind', 'recipient', 'basisDocument',
            'sourceType', 'sourceId', 'accrualDate', 'baseAmount', 'claimedAmount', 'withheldAmount',
            'transferredAmount', 'arrearsBefore', 'arrearsAfter', 'status',
        ], ',', '"', '');
        foreach ($items as $item) {
            fputcsv($stream, [
                $item['id'],
                $item['documentId'],
                $item['employeeId'],
                $item['employeeName'],
                $item['kind'],
                $item['recipient'],
                $item['basisDocument'],
                $item['sourceType'],
                $item['sourceId'],
                $item['accrualDate'],
                $item['baseAmount'],
                $item['claimedAmount'],
                $item['withheldAmount'],
                $item['transferredAmount'],
                $item['arrearsBefore'],
                $item['arrearsAfter'],
                $item['status'],
            ], ',', '"', '');
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return $contents === false ? '' : $contents;
    }

    public function previewForEmployee(
        int $employeeId,
        int $baseAmount,
        PayrollPolicyConfig $config,
        DateTimeImmutable $date,
    ): EnforcementCalculationResult {
        $documents = $this->documents->findActiveForEmployee($employeeId, $date->setTime(0, 0, 0));
        if ($documents === []) {
            return new EnforcementCalculationResult(0, max(0, $baseAmount), $config->enforcementMaxWithholdingBps, 0, []);
        }
        $infos = [];
        $arrears = [];
        foreach ($documents as $document) {
            $id = (int) $document->getId();
            $infos[] = new EnforcementDocumentInfo(
                $id,
                $document->getKind(),
                $document->getPercentBps(),
                $document->getFixedAmountKopecks(),
                $document->getPriority(),
                $document->getMaxWithholdingBps(),
                $document->getPeriodStart(),
                $document->getPeriodEnd(),
            );
            $latest = $this->withholdings->findLatestActiveForDocument($id);
            $arrears[$id] = $latest?->getArrearsAfter() ?? 0;
        }

        return $this->calculator->calculate($baseAmount, $infos, $arrears, $config);
    }

    public function applyToSource(
        string $sourceType,
        int $sourceId,
        int $employeeId,
        int $baseAmount,
        PayrollPolicyConfig $config,
        DateTimeImmutable $accrualDate,
    ): EnforcementCalculationResult {
        $this->withholdings->deleteBySource($sourceType, $sourceId);
        // Пересобираем долги после удаления старых строк этого источника.
        $documents = $this->documents->findActiveForEmployee($employeeId, $accrualDate->setTime(0, 0, 0));
        if ($documents === []) {
            return new EnforcementCalculationResult(0, max(0, $baseAmount), $config->enforcementMaxWithholdingBps, 0, []);
        }
        $infos = [];
        $arrears = [];
        $priorityByDocument = [];
        foreach ($documents as $document) {
            $id = (int) $document->getId();
            $priorityByDocument[$id] = $document->getPriority();
            $infos[] = new EnforcementDocumentInfo(
                $id,
                $document->getKind(),
                $document->getPercentBps(),
                $document->getFixedAmountKopecks(),
                $document->getPriority(),
                $document->getMaxWithholdingBps(),
                $document->getPeriodStart(),
                $document->getPeriodEnd(),
            );
            $latest = $this->withholdings->findLatestActiveForDocument($id);
            $arrears[$id] = $latest?->getArrearsAfter() ?? 0;
        }
        $result = $this->calculator->calculate($baseAmount, $infos, $arrears, $config);
        $accrualDate = $accrualDate->setTime(0, 0, 0);
        foreach ($result->items as $item) {
            $documentId = (int) $item['documentId'];
            $withholding = new EnforcementWithholding(
                $documentId,
                $employeeId,
                $sourceType,
                $sourceId,
                $accrualDate,
                (int) $item['baseAmount'],
                (int) $item['claimedAmount'],
                (int) $item['withheldAmount'],
                (int) $item['arrearsBefore'],
                (int) $item['arrearsAfter'],
                $priorityByDocument[$documentId] ?? 100,
            );
            $this->withholdings->save($withholding);
        }

        return $result;
    }

    public function cancelSource(string $sourceType, int $sourceId): void
    {
        foreach ($this->withholdings->findBySource($sourceType, $sourceId) as $withholding) {
            if ($withholding->getStatusEnum()->value === 'withheld') {
                $withholding->markCancelled();
                $this->withholdings->save($withholding);
            }
        }
    }

    public function markSourceTransferred(
        string $sourceType,
        int $sourceId,
        ?DateTimeImmutable $at = null,
    ): void {
        foreach ($this->withholdings->findBySource($sourceType, $sourceId) as $withholding) {
            if ($withholding->getStatusEnum()->value === 'withheld') {
                $withholding->markTransferred($at);
                $this->withholdings->save($withholding);
            }
        }
    }

    public function deleteSource(string $sourceType, int $sourceId): void
    {
        foreach ($this->withholdings->findBySource($sourceType, $sourceId) as $withholding) {
            $this->withholdings->delete($withholding);
        }
    }

    private function findEmployee(int $id): Employee
    {
        return $this->employees->findById($id)
            ?? throw EmployeeNotFoundException::forId($id);
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, mixed> $defaults
     * @return array{kind: string, recipient: string, basisDocument: string, percentBps: ?int, fixedAmountKopecks: ?int, periodStart: DateTimeImmutable, periodEnd: ?DateTimeImmutable, maxWithholdingBps: ?int, priority: int, scanAttachmentId: ?int, status: string}
     */
    private function normalizePayload(array $data, array $defaults, bool $isCreate): array
    {
        $get = static function (string $key) use ($data, $defaults): mixed {
            return array_key_exists($key, $data) ? $data[$key] : ($defaults[$key] ?? null);
        };
        $kindRaw = $get('kind');
        if (!is_string($kindRaw) || EnforcementDocumentKind::tryFrom($kindRaw) === null) {
            throw new InvalidArgumentException('kind must be one of: ' . implode(', ', EnforcementDocumentKind::values()) . '.');
        }
        $recipient = self::text($get('recipient'), 'recipient', 255);
        $basisDocument = self::text($get('basisDocument'), 'basisDocument', 255);
        $percent = self::nullableInt($get('percentBps'), 'percentBps');
        if ($percent !== null && ($percent < 1 || $percent > 10000)) {
            throw new InvalidArgumentException('percentBps must be between 1 and 10000.');
        }
        $fixed = self::nullableInt($get('fixedAmountKopecks'), 'fixedAmountKopecks');
        if ($fixed !== null && $fixed < 1) {
            throw new InvalidArgumentException('fixedAmountKopecks must be positive.');
        }
        if (($percent === null) === ($fixed === null)) {
            throw new InvalidArgumentException('Specify either percentBps or fixedAmountKopecks.');
        }
        $periodStartRaw = $get('periodStart');
        if ($periodStartRaw instanceof DateTimeImmutable) {
            $periodStart = $periodStartRaw->setTime(0, 0, 0);
        } elseif (is_string($periodStartRaw) && $periodStartRaw !== '') {
            $periodStart = self::date($periodStartRaw, 'periodStart');
        } else {
            throw new InvalidArgumentException('periodStart is required.');
        }
        $periodEndRaw = $get('periodEnd');
        $periodEnd = null;
        if ($periodEndRaw !== null && $periodEndRaw !== '') {
            $periodEnd = $periodEndRaw instanceof DateTimeImmutable
                ? $periodEndRaw->setTime(0, 0, 0)
                : self::date((string) $periodEndRaw, 'periodEnd');
        }
        if ($periodEnd !== null && $periodEnd < $periodStart) {
            throw new InvalidArgumentException('periodEnd must not be earlier than periodStart.');
        }
        $maxWithholding = self::nullableInt($get('maxWithholdingBps'), 'maxWithholdingBps');
        if ($maxWithholding !== null && ($maxWithholding < 1 || $maxWithholding > 10000)) {
            throw new InvalidArgumentException('maxWithholdingBps must be between 1 and 10000.');
        }
        $priority = $get('priority');
        if ($priority === null) {
            $priority = 100;
        }
        if (!is_int($priority) || $priority < 1) {
            throw new InvalidArgumentException('priority must be a positive integer.');
        }
        $scan = self::nullableInt($get('scanAttachmentId'), 'scanAttachmentId');
        if ($scan !== null) {
            if ($scan < 1) {
                throw new InvalidArgumentException('scanAttachmentId must be positive.');
            }
            if ($this->attachments !== null && $this->attachments->findById($scan) === null) {
                throw new InvalidArgumentException('scanAttachmentId: attachment not found.');
            }
        }
        $statusRaw = $get('status');
        if (!is_string($statusRaw) || EnforcementDocumentStatus::tryFrom($statusRaw) === null) {
            throw new InvalidArgumentException('status must be one of: ' . implode(', ', EnforcementDocumentStatus::values()) . '.');
        }
        if (!$isCreate && $statusRaw === '') {
            throw new InvalidArgumentException('status is invalid.');
        }

        return [
            'kind' => $kindRaw,
            'recipient' => $recipient,
            'basisDocument' => $basisDocument,
            'percentBps' => $percent,
            'fixedAmountKopecks' => $fixed,
            'periodStart' => $periodStart,
            'periodEnd' => $periodEnd,
            'maxWithholdingBps' => $maxWithholding,
            'priority' => $priority,
            'scanAttachmentId' => $scan,
            'status' => $statusRaw,
        ];
    }

    /**
     * @return array<int, string> employeeId => fullName
     */
    private function employeeNames(): array
    {
        $map = [];
        foreach ($this->employees->findAll(null, null) as $employee) {
            $id = $employee->getId();
            if ($id !== null) {
                $map[$id] = $employee->getFullName();
            }
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotDocument(EnforcementDocument $document): array
    {
        return [
            'employeeId' => $document->getEmployeeId(),
            'kind' => $document->getKind(),
            'recipient' => $document->getRecipient(),
            'basisDocument' => $document->getBasisDocument(),
            'percentBps' => $document->getPercentBps(),
            'fixedAmountKopecks' => $document->getFixedAmountKopecks(),
            'periodStart' => $document->getPeriodStart()->format('Y-m-d'),
            'periodEnd' => $document->getPeriodEnd()?->format('Y-m-d'),
            'maxWithholdingBps' => $document->getMaxWithholdingBps(),
            'priority' => $document->getPriority(),
            'status' => $document->getStatus(),
        ];
    }

    private static function requiredPositiveInt(mixed $value, string $field): int
    {
        if (!is_int($value) || $value < 1) {
            throw new InvalidArgumentException($field . ' must be a positive integer.');
        }

        return $value;
    }

    private static function nullableInt(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_int($value)) {
            throw new InvalidArgumentException($field . ' must be an integer or null.');
        }

        return $value;
    }

    private static function text(mixed $value, string $field, int $max): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException($field . ' must be a string.');
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max) {
            throw new InvalidArgumentException(sprintf('%s must be 1..%d characters.', $field, $max));
        }

        return $value;
    }

    private static function date(string $value, string $field): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($field . ' must be a Y-m-d date.');
        }

        return $date;
    }
}
