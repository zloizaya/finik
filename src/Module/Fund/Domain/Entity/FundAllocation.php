<?php

declare(strict_types=1);

namespace App\Module\Fund\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

#[Entity(table: 'fund_allocations')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class FundAllocation
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $fundId;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $date;

    #[Column(type: 'bigInteger')]
    private int $amount;

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $createdBy = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        int $fundId,
        DateTimeImmutable $date,
        int $amount,
        ?string $description = null,
        ?int $createdBy = null,
    ) {
        $this->fundId = $fundId;
        $this->date = $date;
        $this->amount = $amount;
        $this->description = $description;
        $this->createdBy = $createdBy;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFundId(): int
    {
        return $this->fundId;
    }

    public function getDate(): DateTimeImmutable
    {
        return $this->date;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getCreatedBy(): ?int
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
