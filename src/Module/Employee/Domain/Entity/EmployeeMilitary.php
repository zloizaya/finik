<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
#[Entity(table: 'employee_military')]
class EmployeeMilitary
{
    #[Column(type: 'primary')] private ?int $id = null;
    #[Column(type: 'integer')] private int $employeeId;
    #[Column(type: 'string(128)', nullable: true)] private ?string $rank = null;
    #[Column(type: 'string(128)', nullable: true)] private ?string $category = null;
    #[Column(type: 'string(128)', nullable: true)] private ?string $vus = null;
    #[Column(type: 'string(16)', nullable: true)] private ?string $registrationType = null;
    #[Column(type: 'datetime', nullable: true)] private ?DateTimeImmutable $commissionDate = null;
    #[Column(type: 'text', nullable: true)] private ?string $unfitReason = null;
    #[Column(type: 'integer', nullable: true)] private ?int $fileAttachmentId = null;
    #[Column(type: 'datetime')] private DateTimeImmutable $createdAt;
    #[Column(type: 'datetime', nullable: true)] private ?DateTimeImmutable $updatedAt = null;

    public function __construct(int $employeeId, ?string $rank=null, ?string $category=null, ?string $vus=null, ?string $registrationType=null, ?DateTimeImmutable $commissionDate=null, ?string $unfitReason=null, ?int $fileAttachmentId=null)
    {
        $this->employeeId=$employeeId; $this->rank=self::opt($rank); $this->category=self::opt($category); $this->vus=self::opt($vus); $this->registrationType=$registrationType; $this->commissionDate=$commissionDate; $this->unfitReason=self::opt($unfitReason); $this->fileAttachmentId=$fileAttachmentId; $this->createdAt=new DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getEmployeeId(): int { return $this->employeeId; }
    public function getRank(): ?string { return $this->rank; }
    public function getCategory(): ?string { return $this->category; }
    public function getVus(): ?string { return $this->vus; }
    public function getRegistrationType(): ?string { return $this->registrationType; }
    public function getCommissionDate(): ?DateTimeImmutable { return $this->commissionDate; }
    public function getUnfitReason(): ?string { return $this->unfitReason; }
    public function getFileAttachmentId(): ?int { return $this->fileAttachmentId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }
    public function update(array $f): void
    {
        foreach (['rank','category','vus','unfitReason'] as $k) if (array_key_exists($k,$f)) $this->$k=self::opt(is_string($f[$k])?$f[$k]:null);
        if (array_key_exists('registrationType',$f)) $this->registrationType=$f['registrationType'];
        if (array_key_exists('commissionDate',$f)) $this->commissionDate=$f['commissionDate'];
        if (array_key_exists('fileAttachmentId',$f)) $this->fileAttachmentId=$f['fileAttachmentId'];
        $this->updatedAt=new DateTimeImmutable();
    }
    private static function opt(?string $v): ?string { $v=$v===null?null:trim($v); return $v===''?null:$v; }
}
