<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'benefit_accruals')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class BenefitAccrual
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $benefitId;

    #[Column(type: 'date')]
    private DateTimeImmutable $monthStart;

    #[Column(type: 'date')]
    private DateTimeImmutable $monthEnd;

    #[Column(type: 'date')]
    private DateTimeImmutable $periodStart;

    #[Column(type: 'date')]
    private DateTimeImmutable $periodEnd;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $days = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $grossAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $ndfl = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $contributions = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $netAmount = 0;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isInformational = true;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $benefitId,
        DateTimeImmutable $monthStart,
        DateTimeImmutable $monthEnd,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        int $days,
        int $grossAmount,
        int $ndfl,
        int $contributions,
        int $netAmount,
        bool $isInformational,
    ) {
        if ($benefitId < 1 || $days < 0 || $grossAmount < 0 || $ndfl < 0 || $contributions < 0 || $netAmount < 0) {
            throw new InvalidArgumentException('Invalid benefit accrual data.');
        }
        $this->benefitId = $benefitId;
        $this->monthStart = $monthStart->setTime(0, 0, 0);
        $this->monthEnd = $monthEnd->setTime(0, 0, 0);
        $this->periodStart = $periodStart->setTime(0, 0, 0);
        $this->periodEnd = $periodEnd->setTime(0, 0, 0);
        $this->days = $days;
        $this->grossAmount = $grossAmount;
        $this->ndfl = $ndfl;
        $this->contributions = $contributions;
        $this->netAmount = $netAmount;
        $this->isInformational = $isInformational;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getBenefitId(): int { return $this->benefitId; }
    public function getMonthStart(): DateTimeImmutable { return $this->monthStart; }
    public function getMonthEnd(): DateTimeImmutable { return $this->monthEnd; }
    public function getPeriodStart(): DateTimeImmutable { return $this->periodStart; }
    public function getPeriodEnd(): DateTimeImmutable { return $this->periodEnd; }
    public function getDays(): int { return $this->days; }
    public function getGrossAmount(): int { return $this->grossAmount; }
    public function getNdfl(): int { return $this->ndfl; }
    public function getContributions(): int { return $this->contributions; }
    public function getNetAmount(): int { return $this->netAmount; }
    public function isInformational(): bool { return $this->isInformational; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }
}
