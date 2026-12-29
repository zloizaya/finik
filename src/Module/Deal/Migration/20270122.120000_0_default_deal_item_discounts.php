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

namespace App\Module\Deal\Migration;

use Cycle\Migrations\Migration;

/**
 * Скидка в процентах для строк сделки.
 *
 * Сумма строки (amount) остаётся итоговой суммой после скидки строки,
 * НДС (vat_amount) включён в неё. Для существующих строк значение по
 * умолчанию 0 сохраняет прежние суммы.
 */
final class OrmDefaultDealItemDiscounts extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.deal_items ADD COLUMN IF NOT EXISTS discount_percent integer NOT NULL DEFAULT 0',
            <<<'SQL'
                DO $$
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'deal_items_discount_percent_range'
                    ) THEN
                        ALTER TABLE public.deal_items
                            ADD CONSTRAINT deal_items_discount_percent_range
                            CHECK (discount_percent >= 0 AND discount_percent <= 100);
                    END IF;
                END
                $$
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'ALTER TABLE public.deal_items DROP CONSTRAINT IF EXISTS deal_items_discount_percent_range',
            'ALTER TABLE public.deal_items DROP COLUMN IF EXISTS discount_percent',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
