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
 * Метаданные платежа: источник, способ и статус.
 *
 * Старые платежи считаются завершёнными (completed), созданными по счёту
 * (invoice) и проведёнными вручную (manual). Это сохраняет обратную
 * совместимость и позволяет ленте сделки показывать историю.
 */
class OrmDefaultInvoicePaymentMeta extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                ALTER TABLE public.invoice_payments
                    ADD COLUMN source varchar(16) NOT NULL DEFAULT 'invoice'
            SQL,
            <<<'SQL'
                ALTER TABLE public.invoice_payments
                    ADD COLUMN method varchar(32) NOT NULL DEFAULT 'manual'
            SQL,
            <<<'SQL'
                ALTER TABLE public.invoice_payments
                    ADD COLUMN status varchar(16) NOT NULL DEFAULT 'completed'
            SQL,
            <<<'SQL'
                ALTER TABLE public.invoice_payments
                    ADD CONSTRAINT invoice_payments_check_source CHECK (source IN ('invoice', 'deal', 'bank'))
            SQL,
            <<<'SQL'
                ALTER TABLE public.invoice_payments
                    ADD CONSTRAINT invoice_payments_check_status CHECK (status IN ('completed', 'reversed', 'failed'))
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'ALTER TABLE public.invoice_payments DROP CONSTRAINT IF EXISTS invoice_payments_check_status',
            'ALTER TABLE public.invoice_payments DROP CONSTRAINT IF EXISTS invoice_payments_check_source',
            'ALTER TABLE public.invoice_payments DROP COLUMN IF EXISTS status',
            'ALTER TABLE public.invoice_payments DROP COLUMN IF EXISTS method',
            'ALTER TABLE public.invoice_payments DROP COLUMN IF EXISTS source',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
