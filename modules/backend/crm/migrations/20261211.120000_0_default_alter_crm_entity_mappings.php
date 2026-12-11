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
 * У одной сущности Finik может быть несколько примечаний amoCRM: они
 * дописываются в текстовое поле контакта/контрагента. Поэтому уникальность
 * по finik-стороне снимается — каждая заметка получает отдельную mapping-
 * запись, а уникальность по amo-стороне остаётся.
 */
class OrmDefaultAlterCrmEntityMappingsMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(
            'DROP INDEX IF EXISTS public.crm_entity_mappings_unique_finik',
        );
    }

    public function down(): void
    {
        $this->database()->execute(
            'CREATE UNIQUE INDEX crm_entity_mappings_unique_finik '
            . 'ON public.crm_entity_mappings USING btree '
            . '(provider, account_id, finik_entity_type, finik_entity_id)',
        );
    }
}
