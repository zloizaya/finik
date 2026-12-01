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

namespace App\Module\CrmAutomation\Domain\Execution;

/**
 * Результат обработки запроса: по одному элементу на сработавшее правило.
 */
final readonly class ExecutionResult
{
    /**
     * @param list<RuleExecutionResult> $rules
     */
    public function __construct(
        public array $rules = [],
        public bool $idempotentSkip = false,
        public ?string $skipReason = null,
    ) {}

    public function matchedCount(): int
    {
        $count = 0;
        foreach ($this->rules as $rule) {
            if ($rule->matched) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return array{rules: list<array<string, mixed>>, matched: int, idempotentSkip: bool, skipReason: string|null}
     */
    public function toArray(): array
    {
        return [
            'rules' => array_map(
                static fn(RuleExecutionResult $rule): array => $rule->toArray(),
                $this->rules,
            ),
            'matched' => $this->matchedCount(),
            'idempotentSkip' => $this->idempotentSkip,
            'skipReason' => $this->skipReason,
        ];
    }
}
