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

namespace App\Module\Vat\Domain\ValueObject;

/**
 * Результат dry-run ретро-разбора НДС: предложения + сводка.
 *
 * `total` — сколько операций периода просмотрено; `suggested` — есть
 * изменение; `unchanged` — правило совпало с текущим состоянием;
 * `noRule` — ни одно правило не сработало; `truncated` — период
 * ограничен лимитом строк.
 */
final readonly class VatRetroReport
{
    /**
     * @param list<VatRetroSuggestion> $suggestions
     */
    public function __construct(
        public array $suggestions,
        public int $total,
        public int $suggested,
        public int $unchanged,
        public int $noRule,
        public bool $truncated,
    ) {
    }

    /**
     * @return array{
     *     suggestions: list<array{
     *         transactionId: int,
     *         date: string,
     *         amount: int,
     *         description: string|null,
     *         currentRate: int|null,
     *         currentIncluded: bool,
     *         suggestedRate: int,
     *         suggestedIncluded: bool,
     *         confidence: float,
     *         matchedRule: string,
     *         reason: string
     *     }>,
     *     summary: array{
     *         total: int,
     *         suggested: int,
     *         unchanged: int,
     *         noRule: int,
     *         truncated: bool
     *     }
     * }
     */
    public function toArray(): array
    {
        $suggestions = [];

        foreach ($this->suggestions as $suggestion) {
            $suggestions[] = $suggestion->toArray();
        }

        return [
            'suggestions' => $suggestions,
            'summary' => [
                'total' => $this->total,
                'suggested' => $this->suggested,
                'unchanged' => $this->unchanged,
                'noRule' => $this->noRule,
                'truncated' => $this->truncated,
            ],
        ];
    }
}
