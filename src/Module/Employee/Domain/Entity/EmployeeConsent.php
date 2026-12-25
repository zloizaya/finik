<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
#[Entity(table: 'employee_consents')]
class EmployeeConsent
{
    #[Column(type: 'primary')] private ?int $id = null;
    #[Column(type: 'integer')] private int $employeeId;
    #[Column(type: 'string(32)')] private string $type;
    #[Column(type: 'datetime')] private DateTimeImmutable $signedAt;
    #[Column(type: 'datetime', nullable: true)] private ?DateTimeImmutable $expiresAt = null;
    #[Column(type: 'datetime', nullable: true)] private ?DateTimeImmutable $revokedAt = null;
    #[Column(type: 'integer', nullable: true)] private ?int $fileAttachmentId = null;
    #[Column(type: 'datetime')] private DateTimeImmutable $createdAt;
    #[Column(type: 'datetime', nullable: true)] private ?DateTimeImmutable $updatedAt = null;

    public function __construct(int $employeeId, string $type, DateTimeImmutable $signedAt, ?DateTimeImmutable $expiresAt=null, ?DateTimeImmutable $revokedAt=null, ?int $fileAttachmentId=null)
    {
        $this->employeeId=$employeeId; $this->type=$type; $this->signedAt=$signedAt; $this->expiresAt=$expiresAt; $this->revokedAt=$revokedAt; $this->fileAttachmentId=$fileAttachmentId; $this->createdAt=new DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getEmployeeId(): int { return $this->employeeId; }
    public function getType(): string { return $this->type; }
    public function getSignedAt(): DateTimeImmutable { return $this->signedAt; }
    public function getExpiresAt(): ?DateTimeImmutable { return $this->expiresAt; }
    public function getRevokedAt(): ?DateTimeImmutable { return $this->revokedAt; }
    public function getFileAttachmentId(): ?int { return $this->fileAttachmentId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }
    public function update(array $f): void
    {
        if (array_key_exists('type',$f)) $this->type=(string)$f['type'];
        if (array_key_exists('signedAt',$f)) $this->signedAt=$f['signedAt'];
        if (array_key_exists('expiresAt',$f)) $this->expiresAt=$f['expiresAt'];
        if (array_key_exists('revokedAt',$f)) $this->revokedAt=$f['revokedAt'];
        if (array_key_exists('fileAttachmentId',$f)) $this->fileAttachmentId=$f['fileAttachmentId'];
        $this->updatedAt=new DateTimeImmutable();
    }
    public function revoke(DateTimeImmutable $at): void { $this->revokedAt=$at; $this->updatedAt=new DateTimeImmutable(); }
}
