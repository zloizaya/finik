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

namespace App\Module\Settings\Domain\Enum;

/**
 * Известные ключи настроек системы.
 *
 * Дефолтные значения — fallback в коде: запись в БД создаётся только при
 * явном переопределении через SettingsService (см. SettingsService).
 */
enum SettingKey: string
{
    case VatRate = 'vat.rate';
    case DefaultCurrency = 'currency.default';
    case ExportFormat = 'export.format';

    public const DEFAULT_VAT_RATE = 22;
    public const DEFAULT_CURRENCY = 'RUB';
    public const DEFAULT_EXPORT_FORMAT = 'csv';

    public const TYPE_INT = 'int';
    public const TYPE_STRING = 'string';

    public const EXPORT_FORMATS = ['csv', 'json'];

    public function label(): string
    {
        return match ($this) {
            self::VatRate => 'Ставка НДС',
            self::DefaultCurrency => 'Валюта по умолчанию',
            self::ExportFormat => 'Формат экспорта',
        };
    }

    public function type(): string
    {
        return match ($this) {
            self::VatRate => self::TYPE_INT,
            self::DefaultCurrency, self::ExportFormat => self::TYPE_STRING,
        };
    }

    public function isInt(): bool
    {
        return $this->type() === self::TYPE_INT;
    }

    /**
     * Значение по умолчанию для ключа.
     */
    public function default(): int|string
    {
        return match ($this) {
            self::VatRate => self::DEFAULT_VAT_RATE,
            self::DefaultCurrency => self::DEFAULT_CURRENCY,
            self::ExportFormat => self::DEFAULT_EXPORT_FORMAT,
        };
    }
}