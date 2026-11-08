<?php

declare(strict_types=1);

namespace App\Module\Fund\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'funds')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Fund
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(150)')]
    private string $name;

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $targetAmount = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $walletId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $sortOrder = 0;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $name,
        ?string $description = null,
        ?int $targetAmount = null,
        ?int $walletId = null,
        ?int $legalEntityId = null,
        bool $isActive = true,
        int $sortOrder = 0,
    ) {
        $this->name = $name;
        $this->description = $description;
        $this->targetAmount = $targetAmount;
        $this->walletId = $walletId;
        $this->legalEntityId = $legalEntityId;
        $this->isActive = $isActive;
        $this->sortOrder = $sortOrder;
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getTargetAmount(): ?int
    {
        return $this->targetAmount;
    }

    public function getWalletId(): ?int
    {
        return $this->walletId;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeName(string $name): void
    {
        $this->name = $name;
        $this->touch();
    }

    public function changeDescription(?string $description): void
    {
        $this->description = $description;
        $this->touch();
    }

    public function changeTargetAmount(?int $targetAmount): void
    {
        $this->targetAmount = $targetAmount;
        $this->touch();
    }

    public function changeWallet(?int $walletId): void
    {
        $this->walletId = $walletId;
        $this->touch();
    }

    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
        $this->touch();
    }

    public function changeActive(bool $isActive): void
    {
        $this->isActive = $isActive;
        $this->touch();
    }

    public function changeSortOrder(int $sortOrder): void
    {
        $this->sortOrder = $sortOrder;
        $this->touch();
    }

    public function deactivate(): void
    {
        $this->changeActive(false);
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
