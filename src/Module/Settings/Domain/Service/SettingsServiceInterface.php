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

namespace App\Module\Settings\Domain\Service;

/**
 * Управление настройками системы.
 *
 * Значения по умолчанию — fallback в коде (SettingKey); в БД хранятся только
 * явно переопределённые значения. Неизвестный ключ бросает UnknownSettingKeyException.
 */
interface SettingsServiceInterface
{
    public function getVatRate(): int;

    public function setVatRate(int $rate): void;

    public function getDefaultCurrency(): string;

    public function setDefaultCurrency(string $currency): void;

    public function getExportFormat(): string;

    public function setExportFormat(string $format): void;

    public function getBudgetWarningThreshold(): int;

    /**
     * Правила ретро-разбора НДС (JSON-объект) из ключа `vat.retro_rules`.
     *
     * @return array<string, mixed>
     */
    public function getVatRetroRules(): array;

    /**
     * Известен ли ключ системе.
     */
    public function has(string $key): bool;

    /**
     * Текущее значение настройки в исходном типе (int|string).
     */
    public function get(string $key): int|string;

    /**
     * Переопределить значение настройки.
     */
    public function set(string $key, int|string $value): void;

    /**
     * Вернуть настройку к значению по умолчанию (удалить оверрайд).
     */
    public function reset(string $key): void;

    /**
     * Полный срез: известные ключи со значениями (дефолты + оверрайды).
     *
     * @return list<array{
     *     key: string,
     *     label: string,
     *     type: string,
     *     default: int|string,
     *     value: int|string
     * }>
     */
    public function all(): array;

    /**
     * Описание одного ключа (значение + метаданные).
     *
     * @return array{
     *     key: string,
     *     label: string,
     *     type: string,
     *     default: int|string,
     *     value: int|string
     * }
     */
    public function describe(string $key): array;
}