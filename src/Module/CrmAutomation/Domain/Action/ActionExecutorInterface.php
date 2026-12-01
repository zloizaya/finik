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

namespace App\Module\CrmAutomation\Domain\Action;

/**
 * Исполнитель «простых» действий (без branch/delay/run_rule).
 *
 * Движок исполнения отвечает за условное ветвление, отложенные задачи и
 * recursion guard; исполнитель — только за атомарные операции с сущностями
 * через порты модуля.
 */
interface ActionExecutorInterface
{
    public function supports(string $type): bool;

    /**
     * @param array<array-key, mixed> $params
     */
    public function execute(string $type, array $params, ActionContext $context): ActionExecutionResult;
}
