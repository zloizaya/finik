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

use function is_finite;
use function is_numeric;
use function mb_strlen;
use function number_format;
use function round;
use function trim;

/**
 * Эталонный день производственного календаря для операции «сбросить к базе».
 */
#[Entity(table: 'production_calendar_base_days')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class ProductionCalendarBaseDay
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
        ProductionCalendarDayType|string $dayType = ProductionCalendarDayType::WORKING,
        int|float|string|null $hours = null,
        ?string $note = null,
    ) {
        $type = $dayType instanceof ProductionCalendarDayType
            ? $dayType
            : ProductionCalendarDayType::from($dayType);
        $this->date = $date->setTime(0, 0, 0);
        $this->dayType = $type->value;
        $this->isWorking = $type->isWorking();
        $this->hours = self::normalizeHours($hours, $type);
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

    public static function normalizeHours(
        int|float|string|null $hours,
        ProductionCalendarDayType $type,
    ): string {
        if ($hours === null || $hours === '') {
            $hours = $type->defaultHours();
        }
        if (!is_numeric($hours)) {
            throw new InvalidArgumentException('Production calendar hours must be numeric.');
        }
        $value = (float) $hours;
        if (!is_finite($value) || $value < 0.0 || $value > 24.0) {
            throw new InvalidArgumentException('Production calendar hours must be between 0 and 24.');
        }

        return number_format(round($value, 2), 2, '.', '');
    }

    public static function normalizeNote(?string $note): ?string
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
