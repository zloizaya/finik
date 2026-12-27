<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
#[Entity(table: 'employee_contacts')]
class EmployeeContact
{
    #[Column(type: 'primary')] private ?int $id = null;
    #[Column(type: 'integer')] private int $employeeId;
    #[Column(type: 'string(32)')] private string $type;
    #[Column(type: 'string(255)')] private string $name;
    #[Column(type: 'string(128)', nullable: true)] private ?string $relation = null;
    #[Column(type: 'string(32)')] private string $phone;
    #[Column(type: 'string(255)', nullable: true)] private ?string $email = null;
    #[Column(type: 'boolean', defaultValue: false)] private bool $isPrimary = false;
    #[Column(type: 'datetime')] private DateTimeImmutable $createdAt;
    #[Column(type: 'datetime', nullable: true)] private ?DateTimeImmutable $updatedAt = null;

    public function __construct(int $employeeId, string $type, string $name, ?string $relation, string $phone, ?string $email=null, bool $isPrimary=false)
    {
        $this->employeeId=$employeeId; $this->type=$type; $this->name=trim($name); $this->relation=$relation===null?null:(trim($relation)===''?null:trim($relation)); $this->phone=$phone; $this->email=$email===null?null:(trim($email)===''?null:trim($email)); $this->isPrimary=$isPrimary; $this->createdAt=new DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getEmployeeId(): int { return $this->employeeId; }
    public function getType(): string { return $this->type; }
    public function getName(): string { return $this->name; }
    public function getRelation(): ?string { return $this->relation; }
    public function getPhone(): string { return $this->phone; }
    public function getEmail(): ?string { return $this->email; }
    public function isPrimary(): bool { return $this->isPrimary; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }
    public function update(array $f): void
    {
        if (array_key_exists('type',$f)) $this->type=(string)$f['type'];
        if (array_key_exists('name',$f)) $this->name=trim((string)$f['name']);
        if (array_key_exists('relation',$f)) $this->relation=$f['relation']===null||trim((string)$f['relation'])===''?null:trim((string)$f['relation']);
        if (array_key_exists('phone',$f)) $this->phone=(string)$f['phone'];
        if (array_key_exists('email',$f)) $this->email=$f['email']===null||trim((string)$f['email'])===''?null:trim((string)$f['email']);
        if (array_key_exists('isPrimary',$f)) $this->isPrimary=(bool)$f['isPrimary'];
        $this->updatedAt=new DateTimeImmutable();
    }
}
