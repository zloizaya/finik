<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'payroll_report_exports')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class PayrollReportExport
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /** 6-ndfl|2-ndfl */
    #[Column(type: 'string(32)')]
    private string $reportType;

    #[Column(type: 'integer')]
    private int $year;

    #[Column(type: 'integer', nullable: true)]
    private ?int $quarter = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $employeeId = null;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $params = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $attachmentId = null;

    #[Column(type: 'string(255)')]
    private string $fileName;

    #[Column(type: 'string(64)')]
    private string $mimeType;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $size = 0;

    #[Column(type: 'integer', nullable: true)]
    private ?int $createdByUserId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $reportType,
        int $year,
        string $fileName,
        string $mimeType,
        int $size,
        ?int $quarter = null,
        ?int $employeeId = null,
        ?array $params = null,
        ?int $createdByUserId = null,
    ) {
        if ($year < 2000 || $year > 2200 || $size < 0) {
            throw new InvalidArgumentException('Invalid report export values.');
        }
        $this->reportType = $reportType;
        $this->year = $year;
        $this->quarter = $quarter;
        $this->employeeId = $employeeId;
        $this->params = $params;
        $this->fileName = $fileName;
        $this->mimeType = $mimeType;
        $this->size = $size;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getReportType(): string { return $this->reportType; }
    public function getYear(): int { return $this->year; }
    public function getQuarter(): ?int { return $this->quarter; }
    public function getEmployeeId(): ?int { return $this->employeeId; }
    /** @return array<array-key, mixed>|null */
    public function getParams(): ?array { return $this->params; }
    public function getAttachmentId(): ?int { return $this->attachmentId; }
    public function setAttachmentId(?int $attachmentId): void { $this->attachmentId = $attachmentId; }
    public function getFileName(): string { return $this->fileName; }
    public function getMimeType(): string { return $this->mimeType; }
    public function getSize(): int { return $this->size; }
    public function getCreatedByUserId(): ?int { return $this->createdByUserId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
}
