<?php

declare(strict_types=1);

namespace App\Module\Department\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'departments')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Department
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(150)')]
    private string $name;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $code = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $parentId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $responsibleUserId = null;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        string $name,
        ?string $code = null,
        ?int $legalEntityId = null,
        ?int $parentId = null,
        ?int $responsibleUserId = null,
        bool $isActive = true,
        ?string $description = null,
    ) {
        $this->name = $name;
        $this->code = $code;
        $this->legalEntityId = $legalEntityId;
        $this->parentId = $parentId;
        $this->responsibleUserId = $responsibleUserId;
        $this->isActive = $isActive;
        $this->description = $description;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function getParentId(): ?int
    {
        return $this->parentId;
    }

    public function getResponsibleUserId(): ?int
    {
        return $this->responsibleUserId;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function changeName(string $name): void
    {
        $this->name = $name;
        $this->touch();
    }

    public function changeCode(?string $code): void
    {
        $this->code = $code;
        $this->touch();
    }

    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
        $this->touch();
    }

    public function changeParent(?int $parentId): void
    {
        $this->parentId = $parentId;
        $this->touch();
    }

    public function changeResponsibleUser(?int $responsibleUserId): void
    {
        $this->responsibleUserId = $responsibleUserId;
        $this->touch();
    }

    public function changeActive(bool $isActive): void
    {
        $this->isActive = $isActive;
        $this->touch();
    }

    public function changeDescription(?string $description): void
    {
        $this->description = $description;
        $this->touch();
    }

    public function markDeleted(): void
    {
        $this->deletedAt = new DateTimeImmutable();
        $this->touch();
    }

    public function restore(): void
    {
        $this->deletedAt = null;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
