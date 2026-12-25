<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
#[Entity(table: 'employee_education')]
class EmployeeEducation
{
    #[Column(type: 'primary')] private ?int $id = null;
    #[Column(type: 'integer')] private int $employeeId;
    #[Column(type: 'string(32)')] private string $level;
    #[Column(type: 'string(255)')] private string $institution;
    #[Column(type: 'string(255)', nullable: true)] private ?string $faculty = null;
    #[Column(type: 'string(255)', nullable: true)] private ?string $specialty = null;
    #[Column(type: 'integer')] private int $graduationYear;
    #[Column(type: 'string(128)', nullable: true)] private ?string $documentNumber = null;
    #[Column(type: 'integer', nullable: true)] private ?int $fileAttachmentId = null;
    #[Column(type: 'datetime')] private DateTimeImmutable $createdAt;
    #[Column(type: 'datetime', nullable: true)] private ?DateTimeImmutable $updatedAt = null;

    public function __construct(int $employeeId, string $level, string $institution, ?string $faculty, ?string $specialty, int $graduationYear, ?string $documentNumber = null, ?int $fileAttachmentId = null)
    {
        $this->employeeId=$employeeId; $this->level=$level; $this->institution=trim($institution); $this->faculty=self::opt($faculty); $this->specialty=self::opt($specialty); $this->graduationYear=$graduationYear; $this->documentNumber=self::opt($documentNumber); $this->fileAttachmentId=$fileAttachmentId; $this->createdAt=new DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getEmployeeId(): int { return $this->employeeId; }
    public function getLevel(): string { return $this->level; }
    public function getInstitution(): string { return $this->institution; }
    public function getFaculty(): ?string { return $this->faculty; }
    public function getSpecialty(): ?string { return $this->specialty; }
    public function getGraduationYear(): int { return $this->graduationYear; }
    public function getDocumentNumber(): ?string { return $this->documentNumber; }
    public function getFileAttachmentId(): ?int { return $this->fileAttachmentId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }
    public function update(array $f): void
    {
        foreach (['level','institution','faculty','specialty','graduationYear','documentNumber','fileAttachmentId'] as $k) {
            if (array_key_exists($k,$f)) { $this->$k = in_array($k,['faculty','specialty','documentNumber'],true) ? self::opt(is_string($f[$k])?$f[$k]:null) : $f[$k]; }
        }
        $this->updatedAt=new DateTimeImmutable();
    }
    private static function opt(?string $v): ?string { $v=$v===null?null:trim($v); return $v===''?null:$v; }
}
