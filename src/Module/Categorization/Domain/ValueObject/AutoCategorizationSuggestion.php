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

final readonly class AutoCategorizationSuggestion
{
    /**
     * @param list<MatchedRuleRef> $matchedRules
     */
    public function __construct(
        private int $transactionId,
        private ?int $categoryId,
        private ?int $projectId,
        private float $confidence,
        private array $matchedRules,
    ) {
    }

    public function getTransactionId(): int
    {
        return $this->transactionId;
    }

    public function getCategoryId(): ?int
    {
        return $this->categoryId;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function getConfidence(): float
    {
        return $this->confidence;
    }

    /**
     * @return list<MatchedRuleRef>
     */
    public function getMatchedRules(): array
    {
        return $this->matchedRules;
    }

    /**
     * @return array{
     *     transactionId:int,
     *     categoryId:?int,
     *     projectId:?int,
     *     confidence:float,
     *     matchedRules:list<array{ruleId:int, matchedConditions:list<string>}>
     * }
     */
    public function toArray(): array
    {
        $matched = [];
        foreach ($this->matchedRules as $ref) {
            $matched[] = $ref->toArray();
        }

        return [
            'transactionId' => $this->transactionId,
            'categoryId' => $this->categoryId,
            'projectId' => $this->projectId,
            'confidence' => $this->confidence,
            'matchedRules' => $matched,
        ];
    }
}
