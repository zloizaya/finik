<?php

declare(strict_types=1);

namespace App\Module\Employee\Application\Service;

use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Employee\Domain\Entity\EmployeeDocument;
use App\Module\Employee\Domain\Entity\EmployeeDocumentKind;
use App\Module\Employee\Domain\Exception\EmployeeDocumentConflictException;
use App\Module\Employee\Domain\Exception\EmployeeDocumentKindConflictException;
use App\Module\Employee\Domain\Exception\EmployeeDocumentKindNotFoundException;
use App\Module\Employee\Domain\Exception\EmployeeDocumentNotFoundException;
use App\Module\Employee\Domain\Repository\EmployeeDocumentKindRepositoryInterface;
use App\Module\Employee\Domain\Repository\EmployeeDocumentRepositoryInterface;
use App\Module\Employee\Domain\Service\EmployeeDocumentServiceInterface;
use App\Module\Employee\Domain\ValueObject\EmployeeDocumentDatePolicy;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;

final readonly class EmployeeDocumentService implements EmployeeDocumentServiceInterface
{
    private const ENTITY_DOCUMENT = 'employee-document';
    private const ENTITY_KIND = 'employee-document-kind';

    public function __construct(
        private EmployeeDocumentRepositoryInterface $documents,
        private EmployeeDocumentKindRepositoryInterface $kinds,
        private EmployeeRepositoryInterface $employees,
        private AttachmentRepositoryInterface $attachments,
        private AuditServiceInterface $auditService,
    ) {
    }

    public function findKinds(bool $activeOnly = false): array
    {
        return array_map(
            fn(EmployeeDocumentKind $kind): array => $this->presentKind($kind),
            $this->kinds->findAll($activeOnly),
        );
    }

    public function createKind(array $data, ?int $actorId): array
    {
        $code = (string) ($data['code'] ?? '');
        $this->assertCode($code);
        if ($this->kinds->findByCode($code) !== null) {
            throw EmployeeDocumentKindConflictException::duplicateCode($code);
        }

        $kind = new EmployeeDocumentKind(
            code: $code,
            name: (string) ($data['name'] ?? ''),
            requiresExpiry: (bool) ($data['requiresExpiry'] ?? false),
            sortOrder: (int) ($data['sort'] ?? 0),
            isActive: (bool) ($data['isActive'] ?? true),
        );
        $this->kinds->save($kind);
        $this->auditService->log(self::ENTITY_KIND, (string) $kind->getId(), AuditAction::Create, $actorId, [
            'code' => $kind->getCode(),
            'name' => $kind->getName(),
        ]);

        return $this->presentKind($kind);
    }

    public function updateKind(int $id, array $data, ?int $actorId): array
    {
        $kind = $this->kinds->findById($id)
            ?? throw EmployeeDocumentKindNotFoundException::forId($id);

        $code = array_key_exists('code', $data) ? (string) $data['code'] : null;
        if ($code !== null) {
            $this->assertCode($code);
            $existing = $this->kinds->findByCode($code);
            if ($existing !== null && $existing->getId() !== $kind->getId()) {
                throw EmployeeDocumentKindConflictException::duplicateCode($code);
            }
        }

        $kind->update(
            code: $code,
            name: array_key_exists('name', $data) ? (string) $data['name'] : null,
            requiresExpiry: array_key_exists('requiresExpiry', $data) ? (bool) $data['requiresExpiry'] : null,
            sortOrder: array_key_exists('sort', $data) ? (int) $data['sort'] : null,
            isActive: array_key_exists('isActive', $data) ? (bool) $data['isActive'] : null,
        );
        $this->kinds->save($kind);
        $this->auditService->log(self::ENTITY_KIND, (string) $id, AuditAction::Update, $actorId, [
            'code' => $kind->getCode(),
            'name' => $kind->getName(),
        ]);

        return $this->presentKind($kind);
    }

    public function findDocuments(int $employeeId, bool $activeOnly = false): array
    {
        $this->employee($employeeId);
        $kinds = $this->kindsById();

        return array_map(
            fn(EmployeeDocument $document): array => $this->presentDocument(
                $document,
                $kinds[$document->getKindId()] ?? null,
            ),
            $this->documents->findByEmployee($employeeId, $activeOnly),
        );
    }

    public function findDocument(int $employeeId, int $documentId): array
    {
        $document = $this->documents->findForEmployee($employeeId, $documentId)
            ?? throw EmployeeDocumentNotFoundException::forId($documentId);

        return $this->presentDocument(
            $document,
            $this->kinds->findById($document->getKindId()),
        );
    }

    public function createDocument(int $employeeId, array $data, ?int $actorId): array
    {
        $employee = $this->employee($employeeId);
        $kindId = (int) ($data['kindId'] ?? 0);
        $kind = $this->kinds->findById($kindId)
            ?? throw EmployeeDocumentKindNotFoundException::forId($kindId);

        $expiresAt = $data['expiresAt'] ?? null;
        $this->assertExpiry($kind, $expiresAt, true);

        $number = (string) ($data['number'] ?? '');
        $this->assertDuplicate($employeeId, $kindId, $number);

        $fileAttachmentId = $data['fileAttachmentId'] ?? null;
        if ($fileAttachmentId !== null) {
            $this->assertAttachment($employee, (int) $fileAttachmentId);
        }

        $document = new EmployeeDocument(
            employeeId: $employeeId,
            kindId: $kindId,
            number: $number,
            series: $this->stringOrNull($data['series'] ?? null),
            issuedAt: $data['issuedAt'] ?? null,
            issuedBy: $this->stringOrNull($data['issuedBy'] ?? null),
            expiresAt: $expiresAt,
            fileAttachmentId: $fileAttachmentId !== null ? (int) $fileAttachmentId : null,
            status: isset($data['status']) ? (string) $data['status'] : EmployeeDocument::STATUS_ACTIVE,
            comment: $this->stringOrNull($data['comment'] ?? null),
        );
        $this->documents->save($document);
        $this->auditService->log(self::ENTITY_DOCUMENT, (string) $document->getId(), AuditAction::Create, $actorId, [
            'employeeId' => $employeeId,
            'kindId' => $kindId,
            'number' => $document->getNumber(),
        ]);

        return $this->presentDocument($document, $kind);
    }

    public function updateDocument(int $employeeId, int $documentId, array $data, ?int $actorId): array
    {
        $employee = $this->employee($employeeId);
        $document = $this->documents->findForEmployee($employeeId, $documentId)
            ?? throw EmployeeDocumentNotFoundException::forId($documentId);

        $kindId = array_key_exists('kindId', $data) ? (int) $data['kindId'] : $document->getKindId();
        $kind = $this->kinds->findById($kindId)
            ?? throw EmployeeDocumentKindNotFoundException::forId($kindId);

        $expiresAt = array_key_exists('expiresAt', $data)
            ? $data['expiresAt']
            : $document->getExpiresAt();
        if ($expiresAt !== null && !$expiresAt instanceof DateTimeImmutable) {
            throw new InvalidArgumentException('expiresAt: must be a date or null.');
        }
        $this->assertExpiry($kind, $expiresAt, array_key_exists('expiresAt', $data));

        $number = array_key_exists('number', $data) ? (string) $data['number'] : $document->getNumber();
        $this->assertDuplicate($employeeId, $kindId, $number, $documentId);

        if (array_key_exists('fileAttachmentId', $data) && $data['fileAttachmentId'] !== null) {
            $this->assertAttachment($employee, (int) $data['fileAttachmentId']);
        }

        $changes = ['kindId' => $kindId, 'number' => $number, 'expiresAt' => $expiresAt];
        foreach (['series', 'issuedAt', 'issuedBy', 'fileAttachmentId', 'status', 'comment'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = $field === 'fileAttachmentId' && $data[$field] !== null
                    ? (int) $data[$field]
                    : $data[$field];
            }
        }
        $document->update($changes);
        $this->documents->save($document);
        $this->auditService->log(self::ENTITY_DOCUMENT, (string) $documentId, AuditAction::Update, $actorId, [
            'employeeId' => $employeeId,
            'kindId' => $kind->getId(),
            'number' => $document->getNumber(),
        ]);

        return $this->presentDocument($document, $kind);
    }

    public function deleteDocument(int $employeeId, int $documentId, ?int $actorId): void
    {
        $document = $this->documents->findForEmployee($employeeId, $documentId)
            ?? throw EmployeeDocumentNotFoundException::forId($documentId);
        $this->documents->delete($document);
        $this->auditService->log(self::ENTITY_DOCUMENT, (string) $documentId, AuditAction::Delete, $actorId, [
            'employeeId' => $employeeId,
            'number' => $document->getNumber(),
        ]);
    }

    public function findExpiring(int $days): array
    {
        $today = new DateTimeImmutable('today');
        $until = $today->modify('+' . $days . ' days');
        $kinds = $this->kindsById();
        $employees = [];
        foreach ($this->employees->findAll() as $employee) {
            if ($employee->getId() !== null) {
                $employees[$employee->getId()] = $employee;
            }
        }

        return array_map(
            function (EmployeeDocument $document) use ($kinds, $employees, $today): array {
                $presented = $this->presentDocument(
                    $document,
                    $kinds[$document->getKindId()] ?? null,
                );
                $employee = $employees[$document->getEmployeeId()] ?? null;
                $expiresAt = $document->getExpiresAt();
                $presented['employeeName'] = $employee?->getFullName();
                $presented['daysLeft'] = $expiresAt !== null
                    ? (int) $today->diff($expiresAt)->format('%r%a')
                    : null;

                return $presented;
            },
            $this->documents->findExpiring($until),
        );
    }

    private function employee(int $employeeId): Employee
    {
        return $this->employees->findById($employeeId)
            ?? throw EmployeeNotFoundException::forId($employeeId);
    }

    private function assertCode(string $code): void
    {
        if (preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $code) !== 1) {
            throw new InvalidArgumentException('code: must match [a-z][a-z0-9_-]{1,63}.');
        }
    }

    private function assertExpiry(EmployeeDocumentKind $kind, ?DateTimeImmutable $expiresAt, bool $checkFuture): void
    {
        EmployeeDocumentDatePolicy::assertExpiry(
            $kind->getRequiresExpiry(),
            $expiresAt,
            null,
            $checkFuture,
        );
    }

    private function assertDuplicate(int $employeeId, int $kindId, string $number, ?int $exceptId = null): void
    {
        $number = EmployeeDocument::normalizeNumber($number);
        if ($this->documents->findDuplicate($employeeId, $kindId, $number, $exceptId) !== null) {
            throw EmployeeDocumentConflictException::duplicate($number);
        }
    }

    private function assertAttachment(Employee $employee, int $attachmentId): void
    {
        $attachment = $this->attachments->findById($attachmentId);
        if (
            $attachment === null
            || $attachment->getEntityType() !== 'employee'
            || $attachment->getEntityId() !== (string) $employee->getId()
        ) {
            throw new InvalidArgumentException('fileAttachmentId: attachment must belong to the employee.');
        }
    }

    /**
     * @return array<int, EmployeeDocumentKind>
     */
    private function kindsById(): array
    {
        $result = [];
        foreach ($this->kinds->findAll() as $kind) {
            if ($kind->getId() !== null) {
                $result[$kind->getId()] = $kind;
            }
        }

        return $result;
    }

    private function presentKind(EmployeeDocumentKind $kind): array
    {
        return [
            'id' => $kind->getId(),
            'code' => $kind->getCode(),
            'name' => $kind->getName(),
            'requiresExpiry' => $kind->getRequiresExpiry(),
            'sort' => $kind->getSortOrder(),
            'isActive' => $kind->getIsActive(),
            'createdAt' => $kind->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $kind->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    private function presentDocument(EmployeeDocument $document, ?EmployeeDocumentKind $kind): array
    {
        return [
            'id' => $document->getId(),
            'employeeId' => $document->getEmployeeId(),
            'kindId' => $document->getKindId(),
            'kindCode' => $kind?->getCode(),
            'kindName' => $kind?->getName(),
            'requiresExpiry' => $kind?->getRequiresExpiry() ?? false,
            'series' => $document->getSeries(),
            'number' => $document->getNumber(),
            'issuedAt' => $document->getIssuedAt()?->format('Y-m-d'),
            'issuedBy' => $document->getIssuedBy(),
            'expiresAt' => $document->getExpiresAt()?->format('Y-m-d'),
            'fileAttachmentId' => $document->getFileAttachmentId(),
            'status' => $document->getStatus(),
            'comment' => $document->getComment(),
            'createdAt' => $document->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $document->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
