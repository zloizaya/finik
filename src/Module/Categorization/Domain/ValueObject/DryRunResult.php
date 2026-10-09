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

namespace App\Module\Categorization\Domain\ValueObject;

final readonly class DryRunResult
{
    /**
     * @param list<AutoCategorizationSuggestion> $suggestions
     */
    public function __construct(
        private array $suggestions,
        private int $total,
        private int $matched,
        private int $unmatched,
    ) {
    }

    /**
     * @return list<AutoCategorizationSuggestion>
     */
    public function getSuggestions(): array
    {
        return $this->suggestions;
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    public function getMatched(): int
    {
        return $this->matched;
    }

    public function getUnmatched(): int
    {
        return $this->unmatched;
    }

    /**
     * @return array{
     *     suggestions: list<array{
     *         transactionId:int,
     *         categoryId:?int,
     *         projectId:?int,
     *         confidence:float,
     *         matchedRules:list<array{ruleId:int, matchedConditions:list<string>}>
     *     }>,
     *     summary: array{total:int, matched:int, unmatched:int}
     * }
     */
    public function toArray(): array
    {
        $suggestions = [];
        foreach ($this->suggestions as $s) {
            $suggestions[] = $s->toArray();
        }

        return [
            'suggestions' => $suggestions,
            'summary' => [
                'total' => $this->total,
                'matched' => $this->matched,
                'unmatched' => $this->unmatched,
            ],
        ];
    }
}
