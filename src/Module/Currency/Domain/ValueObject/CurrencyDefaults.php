<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Currency\Domain\ValueObject;

/**
 * Базовый справочник валют ISO 4217.
 *
 * Значения используются миграцией (таблица `currencies` должна быть заполнена
 * и в production) и командой `db:seed`. `minorUnits` задаёт масштаб денежных
 * сумм (JPY — 0, KWD — 3). Менять состав можно только вместе с новой
 * миграцией: уже применённая миграция должна оставаться воспроизводимой.
 */
final class CurrencyDefaults
{
    /**
     * @return list<array{
     *     code: string,
     *     name: string,
     *     symbol: string,
     *     minorUnits: int,
     *     sortOrder: int
     * }>
     */
    public static function definitions(): array
    {
        return [
            ['code' => 'RUB', 'name' => 'Российский рубль', 'symbol' => '₽', 'minorUnits' => 2, 'sortOrder' => 10],
            ['code' => 'USD', 'name' => 'Доллар США', 'symbol' => '$', 'minorUnits' => 2, 'sortOrder' => 20],
            ['code' => 'EUR', 'name' => 'Евро', 'symbol' => '€', 'minorUnits' => 2, 'sortOrder' => 30],
            ['code' => 'CNY', 'name' => 'Китайский юань', 'symbol' => '¥', 'minorUnits' => 2, 'sortOrder' => 40],
            ['code' => 'KZT', 'name' => 'Казахстанский тенге', 'symbol' => '₸', 'minorUnits' => 2, 'sortOrder' => 50],
            ['code' => 'BYN', 'name' => 'Белорусский рубль', 'symbol' => 'Br', 'minorUnits' => 2, 'sortOrder' => 60],
            ['code' => 'UAH', 'name' => 'Украинская гривна', 'symbol' => '₴', 'minorUnits' => 2, 'sortOrder' => 70],
            ['code' => 'TRY', 'name' => 'Турецкая лира', 'symbol' => '₺', 'minorUnits' => 2, 'sortOrder' => 80],
            ['code' => 'AED', 'name' => 'Дирхам ОАЭ', 'symbol' => 'د.إ', 'minorUnits' => 2, 'sortOrder' => 90],
            ['code' => 'GBP', 'name' => 'Фунт стерлингов', 'symbol' => '£', 'minorUnits' => 2, 'sortOrder' => 100],
            ['code' => 'CHF', 'name' => 'Швейцарский франк', 'symbol' => '₣', 'minorUnits' => 2, 'sortOrder' => 110],
            ['code' => 'JPY', 'name' => 'Японская иена', 'symbol' => '¥', 'minorUnits' => 0, 'sortOrder' => 120],
            ['code' => 'KWD', 'name' => 'Кувейтский динар', 'symbol' => 'د.ك', 'minorUnits' => 3, 'sortOrder' => 130],
        ];
    }
}
