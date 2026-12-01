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

use App\Module\CrmAutomation\Domain\Action\ActionExecutionResult;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationLogStatus;

/**
 * Результат исполнения одного правила.
 */
final readonly class RuleExecutionResult
{
    /**
     * @param list<ActionExecutionResult> $actions
     */
    public function __construct(
        public int $ruleId,
        public CrmAutomationLogStatus $status,
        public bool $matched,
        public array $actions = [],
        public ?string $skippedReason = null,
        public ?string $error = null,
    ) {}

    /**
     * @return array{ruleId: int, status: string, matched: bool, skippedReason: string|null, error: string|null, actions: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'ruleId' => $this->ruleId,
            'status' => $this->status->value,
            'matched' => $this->matched,
            'skippedReason' => $this->skippedReason,
            'error' => $this->error,
            'actions' => array_map(
                static fn(ActionExecutionResult $action): array => $action->toArray(),
                $this->actions,
            ),
        ];
    }
}
