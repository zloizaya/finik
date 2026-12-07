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
 * Опциональная привязка сотрудника к системному пользователю.
 *
 * Не у каждого сотрудника есть учётная запись, поэтому `user_id` nullable.
 * Частичный уникальный индекс разрешает множеству сотрудников оставаться без
 * пользователя, но запрещает двум сотрудникам ссылаться на одного пользователя.
 */
class OrmDefaultAddEmployeeUser extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                ALTER TABLE public.employees ADD COLUMN user_id bigint
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX employees_user_id_unique ON public.employees USING btree (user_id) WHERE user_id IS NOT NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employees
                    ADD CONSTRAINT employees_foreign_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS public.employees_user_id_unique',
            'ALTER TABLE public.employees DROP CONSTRAINT IF EXISTS employees_foreign_user_id',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS user_id',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
