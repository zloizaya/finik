<?php

declare(strict_types=1);

namespace App\Module\TransactionTemplate\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

#[Entity(table: 'transaction_templates')]
class TransactionTemplate
{
    public const TYPE_INCOME = 'income';
    public const TYPE_EXPENSE = 'expense';
    public const TYPE_TRANSFER = 'transfer';

    public const TYPES = [self::TYPE_INCOME, self::TYPE_EXPENSE, self::TYPE_TRANSFER];

    #[Column(type: 'primary')]
    private ?int $id = null;
    #[Column(type: 'string(255)')]
    private string $name;
    #[Column(type: 'string(16)')]
    private string $type;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $walletId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $toWalletId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $categoryId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $amount = null;
    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;
    #[Column(type: 'integer', nullable: true)]
    private ?int $vatRate = null;
    #[Column(type: 'boolean')]
    private bool $vatIncluded = true;
    #[Column(type: 'bigInteger')]
    private int $createdBy;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;
    #[Column(type: 'boolean')]
    private bool $isShared = false;
    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;
    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;
    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        string $name,
        string $type,
        int $createdBy,
        ?int $walletId = null,
        ?int $toWalletId = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?int $projectId = null,
        ?int $amount = null,
        ?string $description = null,
        ?int $vatRate = null,
        bool $vatIncluded = true,
        ?int $legalEntityId = null,
        bool $isShared = false,
    ) {
        $this->name = $name;
        $this->type = $type;
        $this->createdBy = $createdBy;
        $this->walletId = $walletId;
        $this->toWalletId = $toWalletId;
        $this->categoryId = $categoryId;
        $this->counterpartyId = $counterpartyId;
        $this->projectId = $projectId;
        $this->amount = $amount;
        $this->description = $description;
        $this->vatRate = $vatRate;
        $this->vatIncluded = $vatIncluded;
        $this->legalEntityId = $legalEntityId;
        $this->isShared = $isShared;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getType(): string { return $this->type; }
    public function getWalletId(): ?int { return $this->walletId; }
    public function getToWalletId(): ?int { return $this->toWalletId; }
    public function getCategoryId(): ?int { return $this->categoryId; }
    public function getCounterpartyId(): ?int { return $this->counterpartyId; }
    public function getProjectId(): ?int { return $this->projectId; }
    public function getAmount(): ?int { return $this->amount; }
    public function getDescription(): ?string { return $this->description; }
    public function getVatRate(): ?int { return $this->vatRate; }
    public function isVatIncluded(): bool { return $this->vatIncluded; }
    public function getCreatedBy(): int { return $this->createdBy; }
    public function getLegalEntityId(): ?int { return $this->legalEntityId; }
    public function isShared(): bool { return $this->isShared; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }
    public function getDeletedAt(): ?DateTimeImmutable { return $this->deletedAt; }
    public function isDeleted(): bool { return $this->deletedAt !== null; }
    public function isTransfer(): bool { return $this->type === self::TYPE_TRANSFER; }

    public function changeName(string $name): void { $this->name = $name; $this->touch(); }
    public function changeWallet(?int $walletId): void { $this->walletId = $walletId; $this->touch(); }
    public function changeToWallet(?int $toWalletId): void { $this->toWalletId = $toWalletId; $this->touch(); }
    public function changeCategory(?int $categoryId): void { $this->categoryId = $categoryId; $this->touch(); }
    public function changeCounterparty(?int $counterpartyId): void { $this->counterpartyId = $counterpartyId; $this->touch(); }
    public function changeProject(?int $projectId): void { $this->projectId = $projectId; $this->touch(); }
    public function changeAmount(?int $amount): void { $this->amount = $amount; $this->touch(); }
    public function changeDescription(?string $description): void { $this->description = $description; $this->touch(); }
    public function changeVatRate(?int $vatRate): void { $this->vatRate = $vatRate; $this->touch(); }
    public function changeVatIncluded(bool $vatIncluded): void { $this->vatIncluded = $vatIncluded; $this->touch(); }
    public function changeLegalEntity(?int $legalEntityId): void { $this->legalEntityId = $legalEntityId; $this->touch(); }
    public function changeShared(bool $isShared): void { $this->isShared = $isShared; $this->touch(); }
    public function markDeleted(): void { $this->deletedAt = new DateTimeImmutable(); $this->touch(); }
    public function restore(): void { $this->deletedAt = null; $this->touch(); }
    public function touch(): void { $this->updatedAt = new DateTimeImmutable(); }
}
