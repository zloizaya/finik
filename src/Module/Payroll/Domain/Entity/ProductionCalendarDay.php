<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Payroll\Domain\Entity;

use App\Module\Payroll\Domain\Enum\ProductionCalendarDayType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function mb_strlen;
use function trim;

/**
 * День производственного календаря: тип дня, часы, флаг рабочего дня и примечание.
 *
 * Конструктор обратносовместим: старые вызовы с `bool $isWorking` дают
 * `working`/`weekend` и нормативные 8/0 часов.
 */
#[Entity(table: 'production_calendar_days')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class ProductionCalendarDay
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $date;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isWorking = true;

    #[Column(type: 'string(16)', defaultValue: 'working')]
    private string $dayType = 'working';

    #[Column(type: 'decimal(5,2)')]
    private string|float|int $hours = 8;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $note = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        DateTimeImmutable $date,
        bool $isWorking = true,
        ?string $note = null,
        ProductionCalendarDayType|string|null $dayType = null,
        int|float|string|null $hours = null,
    ) {
        $type = $dayType === null
            ? ($isWorking ? ProductionCalendarDayType::WORKING : ProductionCalendarDayType::WEEKEND)
            : ($dayType instanceof ProductionCalendarDayType
                ? $dayType
                : ProductionCalendarDayType::from($dayType));

        $this->date = $date->setTime(0, 0, 0);
        $this->dayType = $type->value;
        $this->isWorking = $type->isWorking();
        $this->hours = ProductionCalendarBaseDay::normalizeHours($hours, $type);
        $this->note = self::normalizeNote($note);
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): DateTimeImmutable
    {
        return $this->date;
    }

    public function isWorking(): bool
    {
        return $this->isWorking;
    }

    public function getDayType(): string
    {
        return $this->dayType;
    }

    public function getDayTypeEnum(): ProductionCalendarDayType
    {
        return ProductionCalendarDayType::from($this->dayType);
    }

    public function getHours(): float
    {
        return (float) $this->hours;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Изменить тип дня и часы. Явный `$hours = null` берёт норматив типа;
     * `$replaceNote = true` заменяет примечание (включая очистку).
     */
    public function change(
        ProductionCalendarDayType|string $dayType,
        int|float|string|null $hours = null,
        ?string $note = null,
        bool $replaceNote = false,
    ): void {
        $type = $dayType instanceof ProductionCalendarDayType
            ? $dayType
            : ProductionCalendarDayType::from($dayType);
        $this->dayType = $type->value;
        $this->isWorking = $type->isWorking();
        $this->hours = ProductionCalendarBaseDay::normalizeHours($hours, $type);
        if ($replaceNote) {
            $this->note = self::normalizeNote($note);
        }
        $this->updatedAt = new DateTimeImmutable();
    }

    private static function normalizeNote(?string $note): ?string
    {
        if ($note === null) {
            return null;
        }
        $note = trim($note);
        if ($note === '') {
            return null;
        }
        if (mb_strlen($note) > 255) {
            throw new InvalidArgumentException('Production calendar note must not exceed 255 characters.');
        }

        return $note;
    }
}
