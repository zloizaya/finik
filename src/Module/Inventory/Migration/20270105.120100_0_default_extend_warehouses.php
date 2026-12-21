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
 */
class OrmDefaultExtendWarehouses extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.warehouses ADD COLUMN code character varying(64)',
            'ALTER TABLE public.warehouses ADD COLUMN is_active boolean DEFAULT true NOT NULL',
            'ALTER TABLE public.warehouses ADD COLUMN legal_entity_id bigint',
            <<<'SQL'
            ALTER TABLE ONLY public.warehouses ADD CONSTRAINT warehouses_legal_entity_fk FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            'CREATE INDEX warehouses_index_legal_entity_id ON public.warehouses USING btree (legal_entity_id)',
            'CREATE INDEX warehouses_index_code ON public.warehouses USING btree (code)',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS public.warehouses_index_code',
            'DROP INDEX IF EXISTS public.warehouses_index_legal_entity_id',
            'ALTER TABLE ONLY public.warehouses DROP CONSTRAINT IF EXISTS warehouses_legal_entity_fk',
            'ALTER TABLE public.warehouses DROP COLUMN IF EXISTS legal_entity_id',
            'ALTER TABLE public.warehouses DROP COLUMN IF EXISTS is_active',
            'ALTER TABLE public.warehouses DROP COLUMN IF EXISTS code',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
