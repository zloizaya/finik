<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Entity;

use App\Module\Tax\Domain\Enum\TaxObligationKind;
use App\Module\Tax\Domain\Enum\TaxObligationStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

#[Entity(table: 'tax_obligations')]
class TaxObligation
{
    #[Column(type: 'primary')]
    private ?int $id = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $taxProfileId = null;
    #[Column(type: 'string(20)')]
    private string $kind;
    #[Column(type: 'date')]
    private DateTimeImmutable $periodStart;
    #[Column(type: 'date')]
    private DateTimeImmutable $periodEnd;
    #[Column(type: 'date')]
    private DateTimeImmutable $dueDate;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $amount = null;
    #[Column(type: 'string(16)')]
    private string $status = 'planned';
    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $paidAt = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $transactionId = null;
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $note = null;
    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;
    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        TaxObligationKind $kind,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        DateTimeImmutable $dueDate,
        ?int $amount = null,
        ?int $taxProfileId = null,
        ?string $note = null,
        TaxObligationStatus $status = TaxObligationStatus::Planned,
    ) {
        $this->kind = $kind->value;
        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->dueDate = $dueDate;
        $this->amount = $amount;
        $this->taxProfileId = $taxProfileId;
        $this->note = $note;
        $this->status = $status->value;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getTaxProfileId(): ?int { return $this->taxProfileId; }
    public function getKind(): TaxObligationKind { return TaxObligationKind::from($this->kind); }
    public function getPeriodStart(): DateTimeImmutable { return $this->periodStart; }
    public function getPeriodEnd(): DateTimeImmutable { return $this->periodEnd; }
    public function getDueDate(): DateTimeImmutable { return $this->dueDate; }
    public function getAmount(): ?int { return $this->amount; }
    public function getStatus(): TaxObligationStatus { return TaxObligationStatus::from($this->status); }
    public function getPaidAt(): ?DateTimeImmutable { return $this->paidAt; }
    public function getTransactionId(): ?int { return $this->transactionId; }
    public function getNote(): ?string { return $this->note; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }
    public function changeStatus(TaxObligationStatus $status): void { $this->status = $status->value; }
    public function changeAmount(?int $amount): void { $this->amount = $amount; }
    public function changeNote(?string $note): void { $this->note = $note; }
    public function markPaid(int $transactionId, DateTimeImmutable $paidAt): void
    {
        $this->status = TaxObligationStatus::Paid->value;
        $this->transactionId = $transactionId;
        $this->paidAt = $paidAt;
        $this->updatedAt = new DateTimeImmutable();
    }
    public function cancel(): void { $this->status = TaxObligationStatus::Cancelled->value; $this->updatedAt = new DateTimeImmutable(); }
    public function markOverdue(): void { $this->status = TaxObligationStatus::Overdue->value; $this->updatedAt = new DateTimeImmutable(); }
}
