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

namespace App\Module\CrmAutomation\Domain\Condition;

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;

/**
 * Парсер/валидатор и вычислитель условий правила.
 */
interface ConditionEngineInterface
{
    /**
     * @param array<array-key, mixed> $conditions
     * @return list<ConditionValidationError>
     */
    public function validate(CrmAutomationEntity $entity, array $conditions): array;

    /**
     * @param array<array-key, mixed> $conditions
     */
    public function evaluate(array $conditions, ConditionContext $context): bool;

    /**
     * Список условий, которые фактически участвовали в вычислении.
     *
     * Используется dry-run для объяснения результата. Возвращает пути
     * `conditions.0`, `conditions.1.2` и т.п.
     *
     * @param array<array-key, mixed> $conditions
     * @return list<string>
     */
    public function matchedPaths(array $conditions, ConditionContext $context): array;
}
