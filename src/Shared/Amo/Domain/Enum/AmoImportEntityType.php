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

namespace App\Shared\Amo\Domain\Enum;

/**
 * Сущности amoCRM, которые переносятся в Finik.
 *
 * Список расширяется по мере подключения новых загрузчиков: extract-фаза
 * умеет сохранять любую сущность, для которой есть read-only метод в SDK.
 */
enum AmoImportEntityType: string
{
    case USERS = 'users';
    case PIPELINES = 'pipelines';
    case CUSTOM_FIELDS = 'custom_fields';
    case TAGS = 'tags';
    case COMPANIES = 'companies';
    case CONTACTS = 'contacts';
    case LEADS = 'leads';
    case TASKS = 'tasks';
    case CALLS = 'calls';
    case NOTES = 'notes';
    case EVENTS = 'events';
    case UNSORTED = 'unsorted';
    case CUSTOMERS = 'customers';
    case CATALOGS = 'catalogs';
    case CATALOG_ELEMENTS = 'catalog_elements';

    public function isReference(): bool
    {
        return match ($this) {
            self::USERS, self::PIPELINES, self::CUSTOM_FIELDS, self::TAGS => true,
            default => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::USERS => 'Пользователи',
            self::PIPELINES => 'Воронки',
            self::CUSTOM_FIELDS => 'Дополнительные поля',
            self::TAGS => 'Теги',
            self::COMPANIES => 'Компании',
            self::CONTACTS => 'Контакты',
            self::LEADS => 'Сделки',
            self::TASKS => 'Задачи',
            self::NOTES => 'Примечания',
            self::CALLS => 'Звонки',
            self::EVENTS => 'События',
            self::UNSORTED => 'Неразобранное',
            self::CUSTOMERS => 'Покупатели',
            self::CATALOGS => 'Каталоги',
            self::CATALOG_ELEMENTS => 'Элементы каталогов',
        };
    }
}
