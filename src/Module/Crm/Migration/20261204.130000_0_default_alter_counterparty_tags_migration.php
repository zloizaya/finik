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

namespace App\Module\Crm\Migration;

use Cycle\Migrations\Migration;

/**
 * Теги компаний из amoCRM. У контактов jsonb-колонка уже есть, у
 * контрагентов — нет.
 */
final class OrmDefaultAlterCounterpartyTagsMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(<<<'SQL'
            ALTER TABLE public.counterparties ADD COLUMN tags jsonb
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE INDEX counterparties_tags_gin ON public.counterparties USING gin (tags)
        SQL);
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP INDEX IF EXISTS public.counterparties_tags_gin
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE public.counterparties DROP COLUMN IF EXISTS tags
        SQL);
    }
}
