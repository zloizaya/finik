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

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Счётчик пропущенных дублей в сессии импорта.
 *
 * При повторном импорте того же файла строки не создаются повторно, а
 * считаются `skipped_duplicates_count` (см. `ImportRowFingerprint`), чтобы
 * итог в журнале отличал дубли от построчных ошибок.
 */
class OrmDefaultChangeImportSessionsAddSkippedDuplicates extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('import_sessions')
            ->addColumn('skipped_duplicates_count', 'integer', [
                'nullable' => false,
                'default' => 0,
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('import_sessions')
            ->dropColumn('skipped_duplicates_count')
            ->update();
    }
}
