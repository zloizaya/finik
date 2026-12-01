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

use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRule;

/**
 * Движок исполнения правил: выбор, conditions, stopOnMatch, runOnce,
 * recursion guard, действия и журналирование.
 */
interface CrmAutomationExecutionServiceInterface
{
    public function execute(ExecutionRequest $request): ExecutionResult;

    /**
     * Сухой прогон без записи в БД и без внешних вызовов.
     *
     * @return array{
     *     matched: bool,
     *     skippedReason: string|null,
     *     matchedPaths: list<string>,
     *     conditionsValid: bool,
     *     conditionsErrors: list<array{path: string, message: string}>,
     *     plannedActions: list<array{index: int, type: string, params: array<array-key, mixed>, path: string, valid: bool, errors: list<array{path: string, message: string}>}>
     * }
     */
    public function dryRun(CrmAutomationRule $rule, ExecutionRequest $request): array;
}
