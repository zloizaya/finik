<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Entity;

use App\Module\Accounting\Domain\Enum\PeriodStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Учётный период `YYYY-MM`; закрытый период запрещает новые проводки.
 */
#[Entity(table: 'accounting_periods')]
class AccountingPeriod
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(7)')]
    private string $period;

    #[Column(type: 'string(16)', defaultValue: PeriodStatus::Open->value)]
    private string $status = PeriodStatus::Open->value;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $closedBy = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(string $period)
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
            throw new InvalidArgumentException('Accounting period must match YYYY-MM.');
        }

        $this->period = $period;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPeriod(): string
    {
        return $this->period;
    }

    public function getStatus(): PeriodStatus
    {
        return PeriodStatus::from($this->status);
    }

    public function isClosed(): bool
    {
        return $this->getStatus() === PeriodStatus::Closed;
    }

    public function getClosedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function getClosedBy(): ?int
    {
        return $this->closedBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function close(?int $closedBy = null): void
    {
        $this->status = PeriodStatus::Closed->value;
        $this->closedAt = new DateTimeImmutable();
        $this->closedBy = $closedBy;
        $this->touch();
    }

    public function reopen(): void
    {
        $this->status = PeriodStatus::Open->value;
        $this->closedAt = null;
        $this->closedBy = null;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
