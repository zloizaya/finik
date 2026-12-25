<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use App\Module\Employee\Domain\Enum\EmploymentContractStatus;
use App\Module\Employee\Domain\Enum\EmploymentContractType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'employment_contracts')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class EmploymentContract
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $employeeId;

    #[Column(type: 'string(64)')]
    private string $number;

    #[Column(type: 'string(16)')]
    private string $type;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $signedAt = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $startDate;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $endDate = null;

    #[Column(type: 'string(255)')]
    private string $position;

    #[Column(type: 'bigInteger')]
    private int $salaryKopecks;

    #[Column(type: 'integer')]
    private int $probationMonths = 0;

    #[Column(type: 'string(16)')]
    private string $status = 'draft';

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $terminationDate = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $terminationReason = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $orderId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $employeeId,
        string $number,
        EmploymentContractType|string $type,
        DateTimeImmutable $startDate,
        string $position,
        int $salaryKopecks,
        ?DateTimeImmutable $signedAt = null,
        ?DateTimeImmutable $endDate = null,
        int $probationMonths = 0,
        EmploymentContractStatus|string $status = EmploymentContractStatus::DRAFT,
        ?int $orderId = null,
    ) {
        $this->employeeId = $employeeId;
        $this->number = self::assertText($number, 'number', 64);
        $this->type = $type instanceof EmploymentContractType ? $type->value : EmploymentContractType::from($type)->value;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->assertDates();
        $this->position = self::assertText($position, 'position', 255);
        $this->salaryKopecks = self::assertNonNegative($salaryKopecks, 'salaryKopecks');
        $this->signedAt = $signedAt;
        $this->probationMonths = self::assertProbation($probationMonths);
        $this->status = $status instanceof EmploymentContractStatus ? $status->value : EmploymentContractStatus::from($status)->value;
        $this->orderId = $orderId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEmployeeId(): int { return $this->employeeId; }
    public function getNumber(): string { return $this->number; }
    public function getType(): EmploymentContractType { return EmploymentContractType::from($this->type); }
    public function getSignedAt(): ?DateTimeImmutable { return $this->signedAt; }
    public function getStartDate(): DateTimeImmutable { return $this->startDate; }
    public function getEndDate(): ?DateTimeImmutable { return $this->endDate; }
    public function getPosition(): string { return $this->position; }
    public function getSalaryKopecks(): int { return $this->salaryKopecks; }
    public function getProbationMonths(): int { return $this->probationMonths; }
    public function getStatus(): EmploymentContractStatus { return EmploymentContractStatus::from($this->status); }
    public function getTerminationDate(): ?DateTimeImmutable { return $this->terminationDate; }
    public function getTerminationReason(): ?string { return $this->terminationReason; }
    public function getOrderId(): ?int { return $this->orderId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }

    /** @param array<string, mixed> $fields */
    public function update(array $fields): void
    {
        if (array_key_exists('number', $fields)) {
            $this->number = self::assertText((string) $fields['number'], 'number', 64);
        }
        if (array_key_exists('type', $fields)) {
            $this->type = $fields['type'] instanceof EmploymentContractType ? $fields['type']->value : EmploymentContractType::from((string) $fields['type'])->value;
        }
        if (array_key_exists('signedAt', $fields)) {
            $this->signedAt = $fields['signedAt'] instanceof DateTimeImmutable ? $fields['signedAt'] : null;
        }
        if (array_key_exists('startDate', $fields) && $fields['startDate'] instanceof DateTimeImmutable) {
            $this->startDate = $fields['startDate'];
        }
        if (array_key_exists('endDate', $fields)) {
            $this->endDate = $fields['endDate'] instanceof DateTimeImmutable ? $fields['endDate'] : null;
        }
        if (array_key_exists('position', $fields)) {
            $this->position = self::assertText((string) $fields['position'], 'position', 255);
        }
        if (array_key_exists('salaryKopecks', $fields)) {
            $this->salaryKopecks = self::assertNonNegative((int) $fields['salaryKopecks'], 'salaryKopecks');
        }
        if (array_key_exists('probationMonths', $fields)) {
            $this->probationMonths = self::assertProbation((int) $fields['probationMonths']);
        }
        if (array_key_exists('orderId', $fields)) {
            $this->orderId = $fields['orderId'] === null ? null : (int) $fields['orderId'];
        }
        $this->assertDates();
        $this->updatedAt = new DateTimeImmutable();
    }

    public function activate(): void
    {
        if ($this->status === EmploymentContractStatus::TERMINATED->value) {
            throw new InvalidArgumentException('terminated contract cannot be activated');
        }
        $this->status = EmploymentContractStatus::ACTIVE->value;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function terminate(DateTimeImmutable $date, string $reason, ?int $orderId = null): void
    {
        if ($this->status !== EmploymentContractStatus::ACTIVE->value) {
            throw new InvalidArgumentException('Only active contract can be terminated.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('terminationReason is required.');
        }
        $this->status = EmploymentContractStatus::TERMINATED->value;
        $this->terminationDate = $date;
        $this->terminationReason = $reason;
        if ($orderId !== null) {
            $this->orderId = $orderId;
        }
        $this->updatedAt = new DateTimeImmutable();
    }

    public function linkOrder(?int $orderId): void
    {
        $this->orderId = $orderId;
        $this->updatedAt = new DateTimeImmutable();
    }

    private function assertDates(): void
    {
        if ($this->endDate !== null && $this->endDate < $this->startDate) {
            throw new InvalidArgumentException('endDate must not be earlier than startDate.');
        }
    }

    private static function assertText(string $value, string $field, int $max): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max) {
            throw new InvalidArgumentException($field . ' is invalid.');
        }
        return $value;
    }

    private static function assertNonNegative(int $value, string $field): int
    {
        if ($value < 0) {
            throw new InvalidArgumentException($field . ' must be non-negative.');
        }
        return $value;
    }

    private static function assertProbation(int $value): int
    {
        if ($value < 0 || $value > 24) {
            throw new InvalidArgumentException('probationMonths must be between 0 and 24.');
        }
        return $value;
    }
}
