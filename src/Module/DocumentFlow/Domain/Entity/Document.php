<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Entity;

use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentFlow\Domain\Enum\DocumentStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

#[Entity(table: 'documents')]
class Document
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $number;

    #[Column(type: 'string(16)')]
    private string $kind;

    #[Column(type: 'string(16)')]
    private string $status;

    #[Column(type: 'date')]
    private DateTimeImmutable $issuedAt;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contractId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $invoiceId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityRequisiteId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyRequisiteId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $amount = null;

    #[Column(type: 'string(3)')]
    private string $currency;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $title = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[Column(type: 'jsonb', nullable: true, typecast: 'json')]
    private ?array $extra = null;

    #[Column(type: 'jsonb', nullable: true, typecast: 'json')]
    private ?array $signatures = null;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $sourceEntityType = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $sourceEntityId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $createdBy = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $archivedAt = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $archiveReason = null;

    public function __construct(
        string $number,
        DocumentKind $kind,
        DateTimeImmutable $issuedAt,
        ?int $counterpartyId = null,
        ?int $contractId = null,
        ?int $invoiceId = null,
        ?int $projectId = null,
        ?int $legalEntityId = null,
        ?int $amount = null,
        string $currency = 'RUB',
        ?string $title = null,
        ?string $description = null,
        ?array $extra = null,
        ?array $signatures = null,
        ?string $sourceEntityType = null,
        ?int $sourceEntityId = null,
        ?int $createdBy = null,
        DocumentStatus $status = DocumentStatus::Draft,
        ?int $legalEntityRequisiteId = null,
        ?int $counterpartyRequisiteId = null,
    ) {
        $this->number = $number;
        $this->kind = $kind->value;
        $this->status = $status->value;
        $this->issuedAt = $issuedAt;
        $this->counterpartyId = $counterpartyId;
        $this->contractId = $contractId;
        $this->invoiceId = $invoiceId;
        $this->projectId = $projectId;
        $this->legalEntityId = $legalEntityId;
        $this->legalEntityRequisiteId = $legalEntityRequisiteId;
        $this->counterpartyRequisiteId = $counterpartyRequisiteId;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->title = $title;
        $this->description = $description;
        $this->extra = $extra;
        $this->signatures = $signatures;
        $this->sourceEntityType = $sourceEntityType;
        $this->sourceEntityId = $sourceEntityId;
        $this->createdBy = $createdBy;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getNumber(): string { return $this->number; }
    public function getKind(): DocumentKind { return DocumentKind::from($this->kind); }
    public function getStatus(): DocumentStatus { return DocumentStatus::from($this->status); }
    public function getIssuedAt(): DateTimeImmutable { return $this->issuedAt; }
    public function getCounterpartyId(): ?int { return $this->counterpartyId; }
    public function getContractId(): ?int { return $this->contractId; }
    public function getInvoiceId(): ?int { return $this->invoiceId; }
    public function getProjectId(): ?int { return $this->projectId; }
    public function getLegalEntityId(): ?int { return $this->legalEntityId; }
    public function getLegalEntityRequisiteId(): ?int { return $this->legalEntityRequisiteId; }
    public function getCounterpartyRequisiteId(): ?int { return $this->counterpartyRequisiteId; }
    public function getAmount(): ?int { return $this->amount; }
    public function getCurrency(): string { return $this->currency; }
    public function getTitle(): ?string { return $this->title; }
    public function getDescription(): ?string { return $this->description; }
    public function getExtra(): ?array { return $this->extra; }
    public function getSignatures(): ?array { return $this->signatures; }
    public function getSourceEntityType(): ?string { return $this->sourceEntityType; }
    public function getSourceEntityId(): ?int { return $this->sourceEntityId; }
    public function getCreatedBy(): ?int { return $this->createdBy; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }
    public function getDeletedAt(): ?DateTimeImmutable { return $this->deletedAt; }
    public function getArchivedAt(): ?DateTimeImmutable { return $this->archivedAt; }
    public function getArchiveReason(): ?string { return $this->archiveReason; }

    public function changeNumber(string $number): void { $this->number = $number; }
    public function changeKind(DocumentKind $kind): void { $this->kind = $kind->value; }
    public function changeStatus(DocumentStatus $status): void { $this->status = $status->value; }
    public function changeIssuedAt(DateTimeImmutable $issuedAt): void { $this->issuedAt = $issuedAt; }
    public function changeCounterpartyId(?int $id): void { $this->counterpartyId = $id; }
    public function changeContractId(?int $id): void { $this->contractId = $id; }
    public function changeInvoiceId(?int $id): void { $this->invoiceId = $id; }
    public function changeProjectId(?int $id): void { $this->projectId = $id; }
    public function changeLegalEntityId(?int $id): void { $this->legalEntityId = $id; }
    public function changeLegalEntityRequisiteId(?int $id): void { $this->legalEntityRequisiteId = $id; }
    public function changeCounterpartyRequisiteId(?int $id): void { $this->counterpartyRequisiteId = $id; }
    public function changeAmount(?int $amount): void { $this->amount = $amount; }
    public function changeCurrency(string $currency): void { $this->currency = $currency; }
    public function changeTitle(?string $title): void { $this->title = $title; }
    public function changeDescription(?string $description): void { $this->description = $description; }
    public function changeExtra(?array $extra): void { $this->extra = $extra; }
    public function changeSignatures(?array $signatures): void { $this->signatures = $signatures; }
    public function touch(): void { $this->updatedAt = new DateTimeImmutable(); }

    public function archive(string $reason): void
    {
        $this->status = DocumentStatus::Archived->value;
        $this->archivedAt = new DateTimeImmutable();
        $this->archiveReason = $reason;
        $this->touch();
    }

    public function unarchive(): void
    {
        $this->status = DocumentStatus::Draft->value;
        $this->archivedAt = null;
        $this->archiveReason = null;
        $this->touch();
    }

    public function markDeleted(): void { $this->deletedAt = new DateTimeImmutable(); }
    public function restore(): void { $this->deletedAt = null; }
    public function isDeleted(): bool { return $this->deletedAt !== null; }
}
