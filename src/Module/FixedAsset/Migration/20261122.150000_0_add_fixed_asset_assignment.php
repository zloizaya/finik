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

namespace App\Module\FixedAsset\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль FixedAsset: модель, серийный номер, цвет и ответственный сотрудник.
 */
class OrmAddFixedAssetAssignment extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                ALTER TABLE public.fixed_assets
                    ADD COLUMN model character varying(255),
                    ADD COLUMN serial_number character varying(255),
                    ADD COLUMN color character varying(64),
                    ADD COLUMN assigned_employee_id bigint
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fixed_assets
                    ADD CONSTRAINT fixed_assets_foreign_assigned_employee_id
                    FOREIGN KEY (assigned_employee_id) REFERENCES public.employees(id)
                    ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX fixed_assets_index_assigned_employee_id
                    ON public.fixed_assets USING btree (assigned_employee_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            ALTER TABLE public.fixed_assets
                DROP CONSTRAINT IF EXISTS fixed_assets_foreign_assigned_employee_id,
                DROP COLUMN IF EXISTS model,
                DROP COLUMN IF EXISTS serial_number,
                DROP COLUMN IF EXISTS color,
                DROP COLUMN IF EXISTS assigned_employee_id;
            DROP INDEX IF EXISTS public.fixed_assets_index_assigned_employee_id;
            SQL);
    }
}
