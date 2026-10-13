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

namespace App\Module\Report\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Планируемое денежное событие прогноза (источник «culprit»).
 *
 * Дата уже приведена к прогнозному окну [from; to]: просроченные события
 * прижимаются к `from` — неоплаченный долг так или иначе «съест» остаток
 * в первый же день прогноза.
 */
final readonly class ForecastEvent
{
    /**
     * @param string $source  Источник: scheduled_payment|payment_request|invoice|recurring
     * @param string $entityType Тип сущности-виновника: scheduled_payment|payment_request|invoice|recurring_rule
     * @param string $direction  'in' (поступление) или 'out' (платёж)
     * @param int    $amount     Сумма в копейках, всегда > 0 (знак задаётся direction)
     */
    public function __construct(
        public DateTimeImmutable $date,
        public string $source,
        public string $entityType,
        public int $entityId,
        public string $direction,
        public int $amount,
        public ?string $currency = null,
        public ?string $description = null,
        public ?int $walletId = null,
    ) {
    }

    /** Знаковая сумма события: приход +, расход −. */
    public function signedAmount(): int
    {
        return $this->direction === 'in' ? $this->amount : -$this->amount;
    }

    /**
     * @return array{
     *     date: string,
     *     source: string,
     *     entityType: string,
     *     entityId: int,
     *     direction: string,
     *     amount: int,
     *     currency: string|null,
     *     description: string|null,
     *     walletId: int|null
     * }
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date->format('Y-m-d'),
            'source' => $this->source,
            'entityType' => $this->entityType,
            'entityId' => $this->entityId,
            'direction' => $this->direction,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'description' => $this->description,
            'walletId' => $this->walletId,
        ];
    }
}
