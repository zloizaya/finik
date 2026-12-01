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

/**
 * Операторы условий автоматизации.
 *
 * `field_ref` — сравнение с другим полем той же сущности (не константой).
 * Дополнительно любой оператор сравнения принимает значение вида
 * `{"field_ref": "otherField"}` — это удобно для конструктора, где оператор
 * выбирается отдельно от источника правого операнда.
 */
enum ConditionOperator: string
{
    case Eq = 'eq';
    case Neq = 'neq';
    case Gt = 'gt';
    case Gte = 'gte';
    case Lt = 'lt';
    case Lte = 'lte';
    case In = 'in';
    case NotIn = 'not_in';
    case Contains = 'contains';
    case NotContains = 'not_contains';
    case StartsWith = 'starts_with';
    case EndsWith = 'ends_with';
    case IsNull = 'is_null';
    case IsNotNull = 'is_not_null';
    case Between = 'between';
    case ChangedFrom = 'changed_from';
    case ChangedTo = 'changed_to';
    case FieldRef = 'field_ref';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $operator): string => $operator->value, self::cases());
    }

    public function isUnary(): bool
    {
        return $this === self::IsNull || $this === self::IsNotNull;
    }

    public function isChangeOperator(): bool
    {
        return $this === self::ChangedFrom || $this === self::ChangedTo;
    }

    public function label(): string
    {
        return match ($this) {
            self::Eq => 'равно',
            self::Neq => 'не равно',
            self::Gt => 'больше',
            self::Gte => 'больше или равно',
            self::Lt => 'меньше',
            self::Lte => 'меньше или равно',
            self::In => 'в списке',
            self::NotIn => 'не в списке',
            self::Contains => 'содержит',
            self::NotContains => 'не содержит',
            self::StartsWith => 'начинается с',
            self::EndsWith => 'заканчивается на',
            self::IsNull => 'пусто',
            self::IsNotNull => 'не пусто',
            self::Between => 'между',
            self::ChangedFrom => 'изменилось с',
            self::ChangedTo => 'изменилось на',
            self::FieldRef => 'равно полю',
        };
    }
}
