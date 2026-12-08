<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function sprintf;
use function trim;

/**
 * Отсутствие сотрудника на период (даты включительно).
 *
 * В домене хранится только числовой идентификатор сотрудника: модуль Absence
 * не зависит от сущности Payroll/Employee, имя резолвится презентером через
 * контракт репозитория сотрудников. Системный пользователь не обязателен —
 * сотрудник может существовать без учётной записи.
 *
 * Удаление мягкое (`deleted_at`): все читающие запросы и проверки пересечений
 * игнорируют удалённые строки.
 */
#[Entity(table: 'absences')]
class Absence
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $employeeId;

    #[Column(type: 'integer')]
    private int $typeId;

    #[Column(type: 'date')]
    private DateTimeImmutable $startDate;

    #[Column(type: 'date')]
    private DateTimeImmutable $endDate;

    #[Column(type: 'text', nullable: true)]
    private ?string $comment = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $createdByUserId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        int $employeeId,
        int $typeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
        ?string $comment = null,
        ?int $createdByUserId = null,
    ) {
        if ($employeeId < 1) {
            throw new InvalidArgumentException('Absence employee id must be positive.');
        }
        if ($typeId < 1) {
            throw new InvalidArgumentException('Absence type id must be positive.');
        }

        $this->employeeId = $employeeId;
        $this->typeId = $typeId;
        $this->startDate = self::normalizeDate($startDate);
        $this->endDate = self::normalizeDate($endDate);
        $this->assertRange($this->startDate, $this->endDate);
        $this->comment = self::normalizeComment($comment);
        $this->createdByUserId = $createdByUserId;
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

    public function getTypeId(): int
    {
        return $this->typeId;
    }

    public function getStartDate(): DateTimeImmutable
    {
        return $this->startDate;
    }

    public function getEndDate(): DateTimeImmutable
    {
        return $this->endDate;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getCreatedByUserId(): ?int
    {
        return $this->createdByUserId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function changeEmployee(int $employeeId): void
    {
        if ($employeeId < 1) {
            throw new InvalidArgumentException('Absence employee id must be positive.');
        }

        $this->employeeId = $employeeId;
        $this->touch();
    }

    public function changeType(int $typeId): void
    {
        if ($typeId < 1) {
            throw new InvalidArgumentException('Absence type id must be positive.');
        }

        $this->typeId = $typeId;
        $this->touch();
    }

    public function changeDates(DateTimeImmutable $startDate, DateTimeImmutable $endDate): void
    {
        $startDate = self::normalizeDate($startDate);
        $endDate = self::normalizeDate($endDate);
        $this->assertRange($startDate, $endDate);

        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->touch();
    }

    public function changeComment(?string $comment): void
    {
        $this->comment = self::normalizeComment($comment);
        $this->touch();
    }

    public function markDeleted(): void
    {
        $this->deletedAt = new DateTimeImmutable();
        $this->touch();
    }

    public function restore(): void
    {
        $this->deletedAt = null;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    /**
     * Пересечение периодов включительно: `start1 <= end2 && start2 <= end1`.
     */
    public function overlaps(DateTimeImmutable $startDate, DateTimeImmutable $endDate): bool
    {
        $startDate = self::normalizeDate($startDate);
        $endDate = self::normalizeDate($endDate);

        return $this->startDate <= $endDate && $startDate <= $this->endDate;
    }

    private static function normalizeDate(DateTimeImmutable $date): DateTimeImmutable
    {
        return $date->setTime(0, 0, 0);
    }

    private static function assertRange(DateTimeImmutable $startDate, DateTimeImmutable $endDate): void
    {
        if ($startDate > $endDate) {
            throw new InvalidArgumentException(sprintf(
                'Absence start date %s must not be after end date %s.',
                $startDate->format('Y-m-d'),
                $endDate->format('Y-m-d'),
            ));
        }
    }

    private static function normalizeComment(?string $comment): ?string
    {
        if ($comment === null) {
            return null;
        }

        $comment = trim($comment);

        return $comment === '' ? null : $comment;
    }
}
