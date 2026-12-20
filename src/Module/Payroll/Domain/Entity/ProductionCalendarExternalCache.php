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

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

/**
 * Кеш последнего ответа внешнего источника производственного календаря.
 *
 * `expires_at = null` означает бессрочное хранение (прошлые годы).
 */
#[Entity(table: 'payroll_calendar_external_cache')]
class ProductionCalendarExternalCache
{
    #[Column(type: 'integer', primary: true)]
    private int $year;

    #[Column(type: 'string(64)')]
    private string $source;

    /**
     * Нормализованные дни года: `{date: Y-m-d, dayType, hours, note}`.
     *
     * @var list<array{date: string, dayType: string, hours: float, note: string|null}>
     */
    #[Column(type: 'jsonb', typecast: 'json')]
    private array $days;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $fetchedAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $expiresAt = null;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $forecast = false;

    #[Column(type: 'string(64)', nullable: true)]
    private ?string $fetchedBy = null;

    /**
     * @param list<array{date: string, dayType: string, hours: float, note: string|null}> $days
     */
    public function __construct(
        int $year,
        string $source,
        array $days,
        DateTimeImmutable $fetchedAt,
        ?DateTimeImmutable $expiresAt = null,
        bool $forecast = false,
        ?string $fetchedBy = null,
    ) {
        $this->year = $year;
        $this->source = $source;
        $this->days = $days;
        $this->fetchedAt = $fetchedAt;
        $this->expiresAt = $expiresAt;
        $this->forecast = $forecast;
        $this->fetchedBy = $fetchedBy;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    /**
     * @return list<array{date: string, dayType: string, hours: float, note: string|null}>
     */
    public function getDays(): array
    {
        $days = [];
        foreach ($this->days as $day) {
            $days[] = [
                'date' => $day['date'],
                'dayType' => $day['dayType'],
                'hours' => $day['hours'],
                'note' => $day['note'],
            ];
        }

        return $days;
    }

    public function getFetchedAt(): DateTimeImmutable
    {
        return $this->fetchedAt;
    }

    public function getExpiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function isForecast(): bool
    {
        return $this->forecast;
    }

    public function getFetchedBy(): ?string
    {
        return $this->fetchedBy;
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expiresAt !== null && $this->expiresAt <= $now;
    }

    /**
     * @param list<array{date: string, dayType: string, hours: float, note: string|null}> $days
     */
    public function update(
        string $source,
        array $days,
        DateTimeImmutable $fetchedAt,
        ?DateTimeImmutable $expiresAt,
        bool $forecast,
        ?string $fetchedBy,
    ): void {
        $this->source = $source;
        $this->days = $days;
        $this->fetchedAt = $fetchedAt;
        $this->expiresAt = $expiresAt;
        $this->forecast = $forecast;
        $this->fetchedBy = $fetchedBy;
    }
}
