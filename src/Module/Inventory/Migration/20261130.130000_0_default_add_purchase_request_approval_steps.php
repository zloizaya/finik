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

namespace App\Module\Inventory\Migration;

use Cycle\Migrations\Migration;

/**
 * Многошаговое согласование заявок на закупку.
 *
 * Одна заявка может иметь несколько строк согласования, упорядоченных
 * полем `step`. Существующие строки получают шаг 1, поэтому поведение
 * ранее созданных заявок не меняется.
 */
class OrmDefaultAddPurchaseRequestApprovalSteps extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                ALTER TABLE public.purchase_request_approvals
                    ADD COLUMN step integer DEFAULT 1 NOT NULL
            SQL,
            <<<'SQL'
                ALTER TABLE public.purchase_request_approvals
                    ADD CONSTRAINT purchase_request_approvals_check_step CHECK (step > 0)
            SQL,
            <<<'SQL'
                DROP INDEX IF EXISTS public.u_purchase_request_approvals_request
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_purchase_request_approvals_request_step
                    ON public.purchase_request_approvals USING btree (purchase_request_id, step)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_request_approvals_index_request_id
                    ON public.purchase_request_approvals USING btree (purchase_request_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            // В одну строку на заявку можно свернуть только MVP-данные:
            // дополнительные шаги удаляются, иначе уникальный индекс не создать.
            <<<'SQL'
                DELETE FROM public.purchase_request_approvals WHERE step > 1
            SQL,
            <<<'SQL'
                DROP INDEX IF EXISTS public.purchase_request_approvals_index_request_id
            SQL,
            <<<'SQL'
                DROP INDEX IF EXISTS public.u_purchase_request_approvals_request_step
            SQL,
            <<<'SQL'
                ALTER TABLE public.purchase_request_approvals
                    DROP CONSTRAINT IF EXISTS purchase_request_approvals_check_step
            SQL,
            <<<'SQL'
                ALTER TABLE public.purchase_request_approvals DROP COLUMN step
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_purchase_request_approvals_request
                    ON public.purchase_request_approvals USING btree (purchase_request_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
