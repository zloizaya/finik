<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
#[Entity(table: 'employee_certifications')]
class EmployeeCertification
{
    #[Column(type: 'primary')] private ?int $id = null;
    #[Column(type: 'integer')] private int $employeeId;
    #[Column(type: 'string(255)')] private string $name;
    #[Column(type: 'string(255)')] private string $issuer;
    #[Column(type: 'datetime')] private DateTimeImmutable $issuedAt;
    #[Column(type: 'datetime', nullable: true)] private ?DateTimeImmutable $expiresAt = null;
    #[Column(type: 'string(128)', nullable: true)] private ?string $number = null;
    #[Column(type: 'integer', nullable: true)] private ?int $fileAttachmentId = null;
    #[Column(type: 'datetime')] private DateTimeImmutable $createdAt;
    #[Column(type: 'datetime', nullable: true)] private ?DateTimeImmutable $updatedAt = null;

    public function __construct(int $employeeId, string $name, string $issuer, DateTimeImmutable $issuedAt, ?DateTimeImmutable $expiresAt = null, ?string $number = null, ?int $fileAttachmentId = null)
    {
        $this->employeeId=$employeeId; $this->name=trim($name); $this->issuer=trim($issuer); $this->issuedAt=$issuedAt; $this->expiresAt=$expiresAt; $this->number=$number===null?null:(trim($number)===''?null:trim($number)); $this->fileAttachmentId=$fileAttachmentId; $this->createdAt=new DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getEmployeeId(): int { return $this->employeeId; }
    public function getName(): string { return $this->name; }
    public function getIssuer(): string { return $this->issuer; }
    public function getIssuedAt(): DateTimeImmutable { return $this->issuedAt; }
    public function getExpiresAt(): ?DateTimeImmutable { return $this->expiresAt; }
    public function getNumber(): ?string { return $this->number; }
    public function getFileAttachmentId(): ?int { return $this->fileAttachmentId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }
    public function update(array $f): void
    {
        if (array_key_exists('name',$f)) $this->name=trim((string)$f['name']);
        if (array_key_exists('issuer',$f)) $this->issuer=trim((string)$f['issuer']);
        if (array_key_exists('issuedAt',$f)) $this->issuedAt=$f['issuedAt'];
        if (array_key_exists('expiresAt',$f)) $this->expiresAt=$f['expiresAt'];
        if (array_key_exists('number',$f)) $this->number=$f['number']===null||trim((string)$f['number'])===''?null:trim((string)$f['number']);
        if (array_key_exists('fileAttachmentId',$f)) $this->fileAttachmentId=$f['fileAttachmentId'];
        $this->updatedAt=new DateTimeImmutable();
    }
}
