<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;
use function sprintf;

#[Entity(table: 'staff_units')]
class StaffUnit
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $positionId;

    #[Column(type: 'integer', nullable: true)]
    private ?int $employeeId = null;

    #[Column(type: 'string(8)')]
    private string $rate = '1.00';

    #[Column(type: 'integer')]
    private int $salaryKopecks = 0;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $startDate;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $endDate = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $positionId,
        string $rate,
        int $salaryKopecks,
        DateTimeImmutable $startDate,
        ?int $employeeId = null,
        ?DateTimeImmutable $endDate = null,
    ) {
        if ($positionId < 1) {
            throw new InvalidArgumentException('positionId is invalid.');
        }
        if ($salaryKopecks < 0) {
            throw new InvalidArgumentException('salaryKopecks must be non-negative.');
        }
        $this->positionId = $positionId;
        $this->employeeId = $employeeId;
        $this->rate = StaffPosition::normalizeRate($rate);
        $this->salaryKopecks = $salaryKopecks;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->assertDates();
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getPositionId(): int { return $this->positionId; }
    public function getEmployeeId(): ?int { return $this->employeeId; }
    public function getRate(): string { return $this->rate; }
    public function getSalaryKopecks(): int { return $this->salaryKopecks; }
    public function getStartDate(): DateTimeImmutable { return $this->startDate; }
    public function getEndDate(): ?DateTimeImmutable { return $this->endDate; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }

    public function isActiveOn(DateTimeImmutable $date): bool
    {
        return $this->startDate <= $date && ($this->endDate === null || $this->endDate >= $date);
    }

    public function isActiveAssignment(): bool
    {
        return $this->employeeId !== null && $this->endDate === null;
    }

    /** @param array<string, mixed> $fields */
    public function update(array $fields): void
    {
        if (array_key_exists('positionId', $fields)) {
            $positionId = (int) $fields['positionId'];
            if ($positionId < 1) {
                throw new InvalidArgumentException('positionId is invalid.');
            }
            $this->positionId = $positionId;
        }
        if (array_key_exists('employeeId', $fields)) {
            $this->employeeId = $fields['employeeId'] === null || $fields['employeeId'] === '' ? null : (int) $fields['employeeId'];
        }
        if (array_key_exists('rate', $fields)) {
            $this->rate = StaffPosition::normalizeRate($fields['rate']);
        }
        if (array_key_exists('salaryKopecks', $fields)) {
            $salary = (int) $fields['salaryKopecks'];
            if ($salary < 0) {
                throw new InvalidArgumentException('salaryKopecks must be non-negative.');
            }
            $this->salaryKopecks = $salary;
        }
        if (array_key_exists('startDate', $fields) && $fields['startDate'] instanceof DateTimeImmutable) {
            $this->startDate = $fields['startDate'];
        }
        if (array_key_exists('endDate', $fields)) {
            $this->endDate = $fields['endDate'] instanceof DateTimeImmutable ? $fields['endDate'] : null;
        }
        $this->assertDates();
        $this->updatedAt = new DateTimeImmutable();
    }

    public function assign(int $employeeId): void
    {
        if ($employeeId < 1) {
            throw new InvalidArgumentException('employeeId is invalid.');
        }
        $this->employeeId = $employeeId;
        $this->endDate = null;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function release(DateTimeImmutable $endDate): void
    {
        if ($endDate < $this->startDate) {
            throw new InvalidArgumentException('endDate must be greater than or equal to startDate.');
        }
        $this->endDate = $endDate;
        $this->updatedAt = new DateTimeImmutable();
    }

    private function assertDates(): void
    {
        if ($this->endDate !== null && $this->endDate < $this->startDate) {
            throw new InvalidArgumentException(sprintf('endDate must be greater than or equal to startDate.'));
        }
    }
}
