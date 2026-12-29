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

namespace App\Module\Invoice\Migration;

use Cycle\Migrations\Migration;

/**
 * Скидки в строках и по счёту, а также агрегаты счёта.
 *
 * Сумма счёта (amount) остаётся итоговой к оплате. subtotal — сумма до
 * скидок (для позиционного счёта — сумма баз строк, для ручного — введённая
 * сумма до скидки по счёту). Агрегаты line_discount_amount,
 * invoice_discount_amount и vat_amount денормализованы для презентации и
 * выгрузок.
 */
class OrmDefaultInvoiceDiscounts extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.invoice_items ADD COLUMN IF NOT EXISTS discount_percent integer NOT NULL DEFAULT 0',
            'ALTER TABLE public.invoices ADD COLUMN IF NOT EXISTS discount_percent integer NOT NULL DEFAULT 0',
            'ALTER TABLE public.invoices ADD COLUMN IF NOT EXISTS subtotal bigint NOT NULL DEFAULT 0',
            'ALTER TABLE public.invoices ADD COLUMN IF NOT EXISTS line_discount_amount bigint NOT NULL DEFAULT 0',
            'ALTER TABLE public.invoices ADD COLUMN IF NOT EXISTS invoice_discount_amount bigint NOT NULL DEFAULT 0',
            'ALTER TABLE public.invoices ADD COLUMN IF NOT EXISTS vat_amount bigint NOT NULL DEFAULT 0',
            'UPDATE public.invoices SET subtotal = amount WHERE subtotal = 0',
            <<<'SQL'
                UPDATE public.invoices i
                SET vat_amount = COALESCE((
                    SELECT SUM(ii.vat_amount)
                    FROM public.invoice_items ii
                    WHERE ii.invoice_id = i.id
                ), 0)
                WHERE i.vat_amount = 0
            SQL,
            <<<'SQL'
                DO $$
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'invoice_items_discount_percent_range'
                    ) THEN
                        ALTER TABLE public.invoice_items
                            ADD CONSTRAINT invoice_items_discount_percent_range
                            CHECK (discount_percent >= 0 AND discount_percent <= 100);
                    END IF;
                END
                $$
            SQL,
            <<<'SQL'
                DO $$
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'invoices_discount_percent_range'
                    ) THEN
                        ALTER TABLE public.invoices
                            ADD CONSTRAINT invoices_discount_percent_range
                            CHECK (discount_percent >= 0 AND discount_percent <= 100);
                    END IF;
                END
                $$
            SQL,
            <<<'SQL'
                DO $$
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'invoices_subtotal_non_negative'
                    ) THEN
                        ALTER TABLE public.invoices
                            ADD CONSTRAINT invoices_subtotal_non_negative
                            CHECK (subtotal >= 0);
                    END IF;
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'invoices_line_discount_amount_non_negative'
                    ) THEN
                        ALTER TABLE public.invoices
                            ADD CONSTRAINT invoices_line_discount_amount_non_negative
                            CHECK (line_discount_amount >= 0);
                    END IF;
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'invoices_invoice_discount_amount_non_negative'
                    ) THEN
                        ALTER TABLE public.invoices
                            ADD CONSTRAINT invoices_invoice_discount_amount_non_negative
                            CHECK (invoice_discount_amount >= 0);
                    END IF;
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'invoices_vat_amount_non_negative'
                    ) THEN
                        ALTER TABLE public.invoices
                            ADD CONSTRAINT invoices_vat_amount_non_negative
                            CHECK (vat_amount >= 0);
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
            'ALTER TABLE public.invoices DROP CONSTRAINT IF EXISTS invoices_vat_amount_non_negative',
            'ALTER TABLE public.invoices DROP CONSTRAINT IF EXISTS invoices_invoice_discount_amount_non_negative',
            'ALTER TABLE public.invoices DROP CONSTRAINT IF EXISTS invoices_line_discount_amount_non_negative',
            'ALTER TABLE public.invoices DROP CONSTRAINT IF EXISTS invoices_subtotal_non_negative',
            'ALTER TABLE public.invoices DROP CONSTRAINT IF EXISTS invoices_discount_percent_range',
            'ALTER TABLE public.invoice_items DROP CONSTRAINT IF EXISTS invoice_items_discount_percent_range',
            'ALTER TABLE public.invoices DROP COLUMN IF EXISTS vat_amount',
            'ALTER TABLE public.invoices DROP COLUMN IF EXISTS invoice_discount_amount',
            'ALTER TABLE public.invoices DROP COLUMN IF EXISTS line_discount_amount',
            'ALTER TABLE public.invoices DROP COLUMN IF EXISTS subtotal',
            'ALTER TABLE public.invoices DROP COLUMN IF EXISTS discount_percent',
            'ALTER TABLE public.invoice_items DROP COLUMN IF EXISTS discount_percent',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
