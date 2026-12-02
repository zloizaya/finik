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
 * Порт динамических пользовательских полей для условий и действий.
 *
 * Реализация живёт в Infrastructure и переиспользует контракт модуля-владельца
 * сущности. Домен автоматизации видит только `FieldDefinition` и строки ошибок,
 * без чужих сущностей.
 */
interface CustomFieldDefinitionProviderInterface
{
    /**
     * Поля, доступные для новых правил: активные и неархивные.
     *
     * @return array<string, FieldDefinition> ключ — полное имя `custom.<code>`
     */
    public function activeDefinitions(CrmAutomationEntity $entity): array;

    /**
     * Все определения, включая неактивные и архивные — для старых правил.
     *
     * @return array<string, FieldDefinition> ключ — полное имя `custom.<code>`
     */
    public function allDefinitions(CrmAutomationEntity $entity): array;

    /**
     * Проверяет значение по типу/опциям/reference-белому списку.
     *
     * @return string|null текст ошибки или null, если значение валидно
     */
    public function validateValue(CrmAutomationEntity $entity, string $field, mixed $value): ?string;
}
