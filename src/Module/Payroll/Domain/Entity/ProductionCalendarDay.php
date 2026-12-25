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
use App\Module\Payroll\Domain\Enum\ProductionCalendarSource;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function in_array;
use function mb_strlen;
use function trim;

/**
 * День производственного календаря: тип дня, часы, флаг рабочего дня,
 * примечание, источник и признак ручной правки.
 *
 * Конструктор обратносовместим: старые вызовы с `bool $isWorking` дают
 * `working`/`weekend`, нормативные 8/0 часов и источник `base`.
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

    #[Column(type: 'string(16)', defaultValue: 'base')]
    private string $source = 'base';

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $isOverride = false;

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
        ProductionCalendarSource|string $source = ProductionCalendarSource::BASE,
        bool $isOverride = false,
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
        $this->source = self::normalizeSource($source);
        $this->isOverride = $isOverride;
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

    public function getSource(): string
    {
        return $this->source;
    }

    public function isOverride(): bool
    {
        return $this->isOverride;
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
        ProductionCalendarSource|string|null $source = null,
        ?bool $isOverride = null,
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
        if ($source !== null) {
            $this->source = self::normalizeSource($source);
        }
        if ($isOverride !== null) {
            $this->isOverride = $isOverride;
        }
        $this->updatedAt = new DateTimeImmutable();
    }

    public function markSource(ProductionCalendarSource|string $source, bool $isOverride): void
    {
        $this->source = self::normalizeSource($source);
        $this->isOverride = $isOverride;
    }

    public static function normalizeSource(ProductionCalendarSource|string $source): string
    {
        $value = $source instanceof ProductionCalendarSource ? $source->value : $source;
        if (!in_array($value, ProductionCalendarSource::values(), true)) {
            throw new InvalidArgumentException('Unknown production calendar source.');
        }

        return $value;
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
