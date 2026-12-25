<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'payroll_income_entries')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PayrollIncomeEntry
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $employeeId;

    /** payroll|vacation|severance|benefit */
    #[Column(type: 'string(32)')]
    private string $sourceType;

    #[Column(type: 'integer')]
    private int $sourceId;

    #[Column(type: 'string(16)')]
    private string $incomeCode;

    #[Column(type: 'date')]
    private DateTimeImmutable $period;

    #[Column(type: 'date')]
    private DateTimeImmutable $incomeDate;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $paymentDate = null;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $amountKopecks = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $deductionKopecks = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $taxableBaseKopecks = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $taxAssessedKopecks = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $taxWithheldKopecks = 0;

    #[Column(type: 'integer', defaultValue: 1300)]
    private int $rateBps = 1300;

    #[Column(type: 'string(16)', defaultValue: 'calculated')]
    private string $sourceStatus = 'calculated';

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $legacy = false;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $meta = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $employeeId,
        string $sourceType,
        int $sourceId,
        string $incomeCode,
        DateTimeImmutable $period,
        DateTimeImmutable $incomeDate,
        ?DateTimeImmutable $paymentDate,
        int $amountKopecks,
        int $deductionKopecks,
        int $taxableBaseKopecks,
        int $taxAssessedKopecks,
        int $taxWithheldKopecks,
        int $rateBps,
        string $sourceStatus,
        bool $legacy = false,
        ?array $meta = null,
    ) {
        if (
            $employeeId < 1 || $sourceId < 1
            || $amountKopecks < 0 || $deductionKopecks < 0 || $taxableBaseKopecks < 0
            || $taxAssessedKopecks < 0 || $taxWithheldKopecks < 0
            || $rateBps < 0 || $rateBps > 10000
        ) {
            throw new InvalidArgumentException('Invalid payroll income entry values.');
        }
        $this->employeeId = $employeeId;
        $this->sourceType = $sourceType;
        $this->sourceId = $sourceId;
        $this->incomeCode = $incomeCode;
        $this->period = $period->setTime(0, 0, 0);
        $this->incomeDate = $incomeDate->setTime(0, 0, 0);
        $this->paymentDate = $paymentDate?->setTime(0, 0, 0);
        $this->amountKopecks = $amountKopecks;
        $this->deductionKopecks = $deductionKopecks;
        $this->taxableBaseKopecks = $taxableBaseKopecks;
        $this->taxAssessedKopecks = $taxAssessedKopecks;
        $this->taxWithheldKopecks = $taxWithheldKopecks;
        $this->rateBps = $rateBps;
        $this->sourceStatus = $sourceStatus;
        $this->legacy = $legacy;
        $this->meta = $meta;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEmployeeId(): int { return $this->employeeId; }
    public function getSourceType(): string { return $this->sourceType; }
    public function getSourceId(): int { return $this->sourceId; }
    public function getIncomeCode(): string { return $this->incomeCode; }
    public function getPeriod(): DateTimeImmutable { return $this->period; }
    public function getIncomeDate(): DateTimeImmutable { return $this->incomeDate; }
    public function getPaymentDate(): ?DateTimeImmutable { return $this->paymentDate; }
    public function getAmountKopecks(): int { return $this->amountKopecks; }
    public function getDeductionKopecks(): int { return $this->deductionKopecks; }
    public function getTaxableBaseKopecks(): int { return $this->taxableBaseKopecks; }
    public function getTaxAssessedKopecks(): int { return $this->taxAssessedKopecks; }
    public function getTaxWithheldKopecks(): int { return $this->taxWithheldKopecks; }
    public function getRateBps(): int { return $this->rateBps; }
    public function getSourceStatus(): string { return $this->sourceStatus; }
    public function isLegacy(): bool { return $this->legacy; }
    /** @return array<array-key, mixed>|null */
    public function getMeta(): ?array { return $this->meta; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }

    /**
     * @param array<array-key, mixed>|null $meta
     */
    public function updateFromSource(
        int $employeeId,
        string $incomeCode,
        DateTimeImmutable $period,
        DateTimeImmutable $incomeDate,
        ?DateTimeImmutable $paymentDate,
        int $amountKopecks,
        int $deductionKopecks,
        int $taxableBaseKopecks,
        int $taxAssessedKopecks,
        int $taxWithheldKopecks,
        int $rateBps,
        string $sourceStatus,
        bool $legacy = false,
        ?array $meta = null,
    ): void {
        if ($rateBps < 0 || $rateBps > 10000) {
            throw new InvalidArgumentException('Invalid income entry rate.');
        }
        $this->employeeId = $employeeId;
        $this->incomeCode = $incomeCode;
        $this->period = $period->setTime(0, 0, 0);
        $this->incomeDate = $incomeDate->setTime(0, 0, 0);
        $this->paymentDate = $paymentDate?->setTime(0, 0, 0);
        $this->amountKopecks = max(0, $amountKopecks);
        $this->deductionKopecks = max(0, $deductionKopecks);
        $this->taxableBaseKopecks = max(0, $taxableBaseKopecks);
        $this->taxAssessedKopecks = max(0, $taxAssessedKopecks);
        $this->taxWithheldKopecks = max(0, $taxWithheldKopecks);
        $this->rateBps = $rateBps;
        $this->sourceStatus = $sourceStatus;
        $this->legacy = $legacy;
        $this->meta = $meta;
    }
}
