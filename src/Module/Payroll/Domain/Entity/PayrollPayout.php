<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

#[Entity(table: 'payroll_payouts')]
class PayrollPayout
{
    #[Column(type: 'primary')]
    private ?int $id = null;
    #[Column(type: 'bigInteger')]
    private int $employeeId;
    #[Column(type: 'string(32)')]
    private string $sourceType;
    #[Column(type: 'bigInteger')]
    private int $sourceId;
    #[Column(type: 'bigInteger')]
    private int $amount;
    #[Column(type: 'date')]
    private DateTimeImmutable $paidAt;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $walletId;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $transactionId;
    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        int $employeeId,
        string $sourceType,
        int $sourceId,
        int $amount,
        DateTimeImmutable $paidAt,
        ?int $walletId,
        ?int $transactionId,
    ) {
        $this->employeeId = $employeeId;
        $this->sourceType = $sourceType;
        $this->sourceId = $sourceId;
        $this->amount = $amount;
        $this->paidAt = $paidAt->setTime(0, 0, 0);
        $this->walletId = $walletId;
        $this->transactionId = $transactionId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployeeId(): int
    {
        return $this->employeeId;
    }

    public function getSourceType(): string
    {
        return $this->sourceType;
    }

    public function getSourceId(): int
    {
        return $this->sourceId;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getPaidAt(): DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getWalletId(): ?int
    {
        return $this->walletId;
    }

    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
