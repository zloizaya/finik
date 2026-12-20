<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Entity;

use App\Module\Payroll\Domain\Enum\EnforcementDocumentKind;
use App\Module\Payroll\Domain\Enum\EnforcementDocumentStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function mb_strlen;
use function trim;

#[Entity(table: 'enforcement_documents')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class EnforcementDocument
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[RefersTo(target: Employee::class, innerKey: 'employee_id', fkAction: 'CASCADE')]
    private Employee $employee;

    #[Column(type: 'string(16)')]
    private string $kind;

    #[Column(type: 'string(255)')]
    private string $recipient;

    #[Column(type: 'string(255)')]
    private string $basisDocument;

    #[Column(type: 'integer', nullable: true)]
    private ?int $percentBps = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $fixedAmountKopecks = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $periodStart;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $periodEnd = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $maxWithholdingBps = null;

    #[Column(type: 'integer', defaultValue: 100)]
    private int $priority = 100;

    #[Column(type: 'integer', nullable: true)]
    private ?int $scanAttachmentId = null;

    #[Column(type: 'string(16)', defaultValue: 'active')]
    private string $status = 'active';

    #[Column(type: 'integer', nullable: true)]
    private ?int $createdByUserId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        Employee $employee,
        EnforcementDocumentKind|string $kind,
        string $recipient,
        string $basisDocument,
        ?int $percentBps,
        ?int $fixedAmountKopecks,
        DateTimeImmutable $periodStart,
        ?DateTimeImmutable $periodEnd = null,
        ?int $maxWithholdingBps = null,
        int $priority = 100,
        ?int $scanAttachmentId = null,
        EnforcementDocumentStatus|string $status = EnforcementDocumentStatus::ACTIVE,
        ?int $createdByUserId = null,
    ) {
        $this->employee = $employee;
        $this->kind = $kind instanceof EnforcementDocumentKind ? $kind->value : EnforcementDocumentKind::from($kind)->value;
        $this->recipient = self::text($recipient, 'recipient', 255);
        $this->basisDocument = self::text($basisDocument, 'basisDocument', 255);
        $this->percentBps = self::percent($percentBps);
        $this->fixedAmountKopecks = self::nonNegativeNullable($fixedAmountKopecks, 'fixedAmountKopecks');
        if (($this->percentBps === null) === ($this->fixedAmountKopecks === null || $this->fixedAmountKopecks === 0)) {
            throw new InvalidArgumentException('Specify either percentBps or fixedAmountKopecks.');
        }
        $this->periodStart = $periodStart->setTime(0, 0, 0);
        $this->periodEnd = $periodEnd?->setTime(0, 0, 0);
        if ($this->periodEnd !== null && $this->periodEnd < $this->periodStart) {
            throw new InvalidArgumentException('Enforcement period end must not be earlier than start.');
        }
        $this->maxWithholdingBps = self::percent($maxWithholdingBps);
        if ($priority < 1) {
            throw new InvalidArgumentException('Priority must be positive.');
        }
        $this->priority = $priority;
        $this->scanAttachmentId = $scanAttachmentId;
        $this->status = $status instanceof EnforcementDocumentStatus ? $status->value : EnforcementDocumentStatus::from($status)->value;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEmployee(): Employee { return $this->employee; }
    public function getEmployeeId(): int
    {
        $id = $this->employee->getId();
        if ($id === null) {
            throw new InvalidArgumentException('Enforcement document employee must be persisted.');
        }
        return $id;
    }
    public function getKind(): string { return $this->kind; }
    public function getKindEnum(): EnforcementDocumentKind { return EnforcementDocumentKind::from($this->kind); }
    public function getRecipient(): string { return $this->recipient; }
    public function getBasisDocument(): string { return $this->basisDocument; }
    public function getPercentBps(): ?int { return $this->percentBps; }
    public function getFixedAmountKopecks(): ?int { return $this->fixedAmountKopecks; }
    public function getPeriodStart(): DateTimeImmutable { return $this->periodStart; }
    public function getPeriodEnd(): ?DateTimeImmutable { return $this->periodEnd; }
    public function getMaxWithholdingBps(): ?int { return $this->maxWithholdingBps; }
    public function getPriority(): int { return $this->priority; }
    public function getScanAttachmentId(): ?int { return $this->scanAttachmentId; }
    public function getStatus(): string { return $this->status; }
    public function getStatusEnum(): EnforcementDocumentStatus { return EnforcementDocumentStatus::from($this->status); }
    public function getCreatedByUserId(): ?int { return $this->createdByUserId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }

    public function isActiveOn(DateTimeImmutable $date): bool
    {
        if ($this->getStatusEnum() !== EnforcementDocumentStatus::ACTIVE) {
            return false;
        }
        $day = $date->setTime(0, 0, 0);

        return $this->periodStart <= $day && ($this->periodEnd === null || $this->periodEnd >= $day);
    }

    public function change(
        Employee $employee,
        EnforcementDocumentKind $kind,
        string $recipient,
        string $basisDocument,
        ?int $percentBps,
        ?int $fixedAmountKopecks,
        DateTimeImmutable $periodStart,
        ?DateTimeImmutable $periodEnd,
        ?int $maxWithholdingBps,
        int $priority,
        ?int $scanAttachmentId,
        EnforcementDocumentStatus $status,
    ): void {
        $percent = self::percent($percentBps);
        $fixed = self::nonNegativeNullable($fixedAmountKopecks, 'fixedAmountKopecks');
        if (($percent === null) === ($fixed === null || $fixed === 0)) {
            throw new InvalidArgumentException('Specify either percentBps or fixedAmountKopecks.');
        }
        if ($priority < 1) {
            throw new InvalidArgumentException('Priority must be positive.');
        }
        $start = $periodStart->setTime(0, 0, 0);
        $end = $periodEnd?->setTime(0, 0, 0);
        if ($end !== null && $end < $start) {
            throw new InvalidArgumentException('Enforcement period end must not be earlier than start.');
        }
        $this->employee = $employee;
        $this->kind = $kind->value;
        $this->recipient = self::text($recipient, 'recipient', 255);
        $this->basisDocument = self::text($basisDocument, 'basisDocument', 255);
        $this->percentBps = $percent;
        $this->fixedAmountKopecks = $fixed;
        $this->periodStart = $start;
        $this->periodEnd = $end;
        $this->maxWithholdingBps = self::percent($maxWithholdingBps);
        $this->priority = $priority;
        $this->scanAttachmentId = $scanAttachmentId;
        $this->status = $status->value;
    }

    private static function text(string $value, string $field, int $max): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max) {
            throw new InvalidArgumentException($field . ' must be 1..' . $max . ' characters.');
        }
        return $value;
    }

    private static function percent(?int $value): ?int
    {
        if ($value !== null && ($value < 1 || $value > 10000)) {
            throw new InvalidArgumentException('Percent rate in bps must be between 1 and 10000.');
        }
        return $value;
    }

    private static function nonNegativeNullable(?int $value, string $field): ?int
    {
        if ($value !== null && $value < 0) {
            throw new InvalidArgumentException($field . ' must be non-negative.');
        }
        return $value;
    }
}
