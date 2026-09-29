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

namespace App\Module\Currency\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'currency_rates')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class CurrencyRate
{
    public const SOURCE_CBR = 'cbr';
    public const SOURCE_MANUAL = 'manual';

    #[Column(type: 'primary')]
    private ?int $id = null;

    /** Код котируемой валюты (ISO 4217, 3 символа), например USD. */
    #[Column(type: 'string(3)')]
    private string $currency;

    /** Код базовой валюты пары (ISO 4217), например RUB. */
    #[Column(type: 'string(3)')]
    private string $baseCurrency;

    /** Курс в минорных единицах базовой валюты на 1 единицу котируемой: 1 USD = 92.50 RUB → 9250. */
    #[Column(type: 'bigInteger')]
    private int $rate;

    #[Column(type: 'date')]
    private DateTimeImmutable $rateDate;

    /** Источник курса: 'cbr' (ЦБ РФ) или 'manual' (загружен вручную). */
    #[Column(type: 'string(32)')]
    private string $source;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $currency,
        string $baseCurrency,
        int $rate,
        DateTimeImmutable $rateDate,
        string $source = self::SOURCE_MANUAL,
    ) {
        $this->currency = strtoupper($currency);
        $this->baseCurrency = strtoupper($baseCurrency);
        $this->rate = $rate;
        $this->rateDate = $rateDate;
        $this->source = $source;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getBaseCurrency(): string
    {
        return $this->baseCurrency;
    }

    public function getRate(): int
    {
        return $this->rate;
    }

    public function getRateDate(): DateTimeImmutable
    {
        return $this->rateDate;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeRate(int $rate): void
    {
        $this->rate = $rate;
    }

    public function changeRateDate(DateTimeImmutable $rateDate): void
    {
        $this->rateDate = $rateDate;
    }

    public function changeSource(string $source): void
    {
        $this->source = $source;
    }
}
