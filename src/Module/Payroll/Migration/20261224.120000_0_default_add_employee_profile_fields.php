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

namespace App\Module\Payroll\Migration;

use Cycle\Migrations\Migration;

/**
 * Расширенная карточка сотрудника: личные контакты, руководитель и условия работы.
 *
 * Все поля необязательные, поэтому существующие карточки и API-контракты
 * остаются обратносовместимыми. `manager_id` ссылается на другого сотрудника
 * и обнуляется при его удалении.
 */
class OrmDefaultAddEmployeeProfileFields extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                ALTER TABLE public.employees ADD COLUMN phone character varying(32)
            SQL,
            <<<'SQL'
                ALTER TABLE public.employees ADD COLUMN email character varying(255)
            SQL,
            <<<'SQL'
                ALTER TABLE public.employees ADD COLUMN birth_date date
            SQL,
            <<<'SQL'
                ALTER TABLE public.employees ADD COLUMN manager_id integer
            SQL,
            <<<'SQL'
                ALTER TABLE public.employees ADD COLUMN employment_type character varying(32)
            SQL,
            <<<'SQL'
                ALTER TABLE public.employees ADD COLUMN schedule character varying(64)
            SQL,
            <<<'SQL'
                ALTER TABLE public.employees ADD COLUMN probation_end_date date
            SQL,
            <<<'SQL'
                ALTER TABLE public.employees ADD COLUMN address character varying(255)
            SQL,
            <<<'SQL'
                CREATE INDEX employees_manager_id_idx ON public.employees USING btree (manager_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employees
                    ADD CONSTRAINT employees_foreign_manager_id FOREIGN KEY (manager_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'ALTER TABLE public.employees DROP CONSTRAINT IF EXISTS employees_foreign_manager_id',
            'DROP INDEX IF EXISTS public.employees_manager_id_idx',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS address',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS probation_end_date',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS schedule',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS employment_type',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS manager_id',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS birth_date',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS email',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS phone',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
