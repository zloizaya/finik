<?php

declare(strict_types=1);

namespace App\Module\Article\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

/** Статья доходов/расходов — управленческая аналитика операций. */
#[Entity(table: 'articles')]
class Article
{
    public const TYPE_INCOME = 'income';
    public const TYPE_EXPENSE = 'expense';

    public const TYPES = [self::TYPE_INCOME, self::TYPE_EXPENSE];

    #[Column(type: 'primary')]
    private ?int $id = null;
    #[Column(type: 'string(255)')]
    private string $name;
    #[Column(type: 'string(16)')]
    private string $type;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $categoryId = null;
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
        string $type,
        ?int $categoryId = null,
        bool $isActive = true,
        ?string $description = null,
    ) {
        $this->name = $name;
        $this->type = $type;
        $this->categoryId = $categoryId;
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

    public function getType(): string
    {
        return $this->type;
    }

    public function getCategoryId(): ?int
    {
        return $this->categoryId;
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

    public function changeType(string $type): void
    {
        $this->type = $type;
        $this->touch();
    }

    public function changeCategory(?int $categoryId): void
    {
        $this->categoryId = $categoryId;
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
