<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Бэкфилл справочника валют.
 *
 * Сначала базовый набор с корректным масштабом (JPY — 0, KWD — 3), затем
 * все коды, уже встречающиеся в данных: курсы, настройки, переводы, счета
 * и договоры. Незнакомые коды получают `minor_units = 2` и `name = code`.
 * Повторный запуск безопасен (`ON CONFLICT DO NOTHING`).
 */
class OrmDefaultBackfillCurrencies extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(
            <<<'SQL'
            INSERT INTO currencies (code, name, symbol, minor_units, is_active, sort_order, created_at)
            VALUES
                ('RUB', 'Российский рубль', '₽', 2, TRUE, 10, now()),
                ('USD', 'Доллар США', '$', 2, TRUE, 20, now()),
                ('EUR', 'Евро', '€', 2, TRUE, 30, now()),
                ('CNY', 'Китайский юань', '¥', 2, TRUE, 40, now()),
                ('KZT', 'Казахстанский тенге', '₸', 2, TRUE, 50, now()),
                ('BYN', 'Белорусский рубль', 'Br', 2, TRUE, 60, now()),
                ('UAH', 'Украинская гривна', '₴', 2, TRUE, 70, now()),
                ('TRY', 'Турецкая лира', '₺', 2, TRUE, 80, now()),
                ('AED', 'Дирхам ОАЭ', 'د.إ', 2, TRUE, 90, now()),
                ('GBP', 'Фунт стерлингов', '£', 2, TRUE, 100, now()),
                ('CHF', 'Швейцарский франк', 'CHF', 2, TRUE, 110, now()),
                ('JPY', 'Японская иена', '¥', 0, TRUE, 120, now()),
                ('KWD', 'Кувейтский динар', 'د.ك', 3, TRUE, 130, now())
            ON CONFLICT (code) DO NOTHING
            SQL,
        );

        $this->database()->execute(
            <<<'SQL'
            WITH codes AS (
                SELECT UPPER(BTRIM(currency)) AS code FROM currency_rates
                UNION
                SELECT UPPER(BTRIM(base_currency)) FROM currency_rates
                UNION
                SELECT UPPER(BTRIM(value)) FROM settings
                    WHERE key IN ('currency.default', 'crm.default_currency')
                UNION
                SELECT UPPER(BTRIM(to_currency)) FROM transactions
                UNION
                SELECT UPPER(BTRIM(currency)) FROM invoices
                UNION
                SELECT UPPER(BTRIM(currency)) FROM contracts
            )
            INSERT INTO currencies (code, name, symbol, minor_units, is_active, sort_order, created_at)
            SELECT code, code, NULL, 2, TRUE, 0, now()
            FROM codes
            WHERE code ~ '^[A-Z]{3}$'
            ON CONFLICT (code) DO NOTHING
            SQL,
        );
    }

    public function down(): void
    {
        // Бэкфилл данных не откатывается: коды могли стать объектами ссылок.
    }
}
