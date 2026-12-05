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
 * amoCRM переиспользует id статусов между воронками (например, 142/143 —
 * «успешно/закрыто»). Уникальность должна включать воронку, иначе сделки
 * одной воронки получают стадию из другой.
 */
class OrmDefaultAlterCrmStatusMappingsMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(
            'DROP INDEX IF EXISTS public.crm_status_mappings_unique_amo',
        );
        $this->database()->execute(
            'CREATE UNIQUE INDEX crm_status_mappings_unique_amo '
            . 'ON public.crm_status_mappings USING btree '
            . '(account_id, amo_pipeline_id, amo_status_id)',
        );
    }

    public function down(): void
    {
        $this->database()->execute(
            'DROP INDEX IF EXISTS public.crm_status_mappings_unique_amo',
        );
        $this->database()->execute(
            'CREATE UNIQUE INDEX crm_status_mappings_unique_amo '
            . 'ON public.crm_status_mappings USING btree (account_id, amo_status_id)',
        );
    }
}
