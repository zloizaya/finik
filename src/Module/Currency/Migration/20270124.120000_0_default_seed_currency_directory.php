<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Currency\Migration;

use App\Module\Currency\Domain\ValueObject\CurrencyDefaults;
use Cycle\Migrations\Migration;

/**
 * Заполняет базовый справочник валют.
 *
 * Справочник нужен production-окружению без запуска dev/test-команды `db:seed`,
 * иначе создание сделок и импорт курсов ЦБ РФ не находят базовую валюту.
 * Повторный запуск безопасен: существующие коды не перезаписываются.
 */
class OrmDefaultSeedCurrencyDirectory extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        foreach (CurrencyDefaults::definitions() as $definition) {
            $this->database()->execute(
                <<<'SQL'
                    INSERT INTO public.currencies
                        (code, name, symbol, minor_units, is_active, sort_order, created_at)
                    SELECT
                        :code, :name, :symbol, :minorUnits, true, :sortOrder, NOW()
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM public.currencies
                        WHERE code = :existingCode
                    )
                SQL,
                [
                    'code' => $definition['code'],
                    'name' => $definition['name'],
                    'symbol' => $definition['symbol'],
                    'minorUnits' => $definition['minorUnits'],
                    'sortOrder' => $definition['sortOrder'],
                    'existingCode' => $definition['code'],
                ],
            );
        }
    }

    public function down(): void
    {
        foreach (CurrencyDefaults::definitions() as $definition) {
            $this->database()->execute(
                <<<'SQL'
                    DELETE FROM public.currencies
                    WHERE code = :code
                SQL,
                ['code' => $definition['code']],
            );
        }
    }
}
