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
 * Сессии импорта операций: загруженный CSV/XLSX-файл, состояние разбора
 * (previewed/committed), предложенный маппинг и итоги импорта.
 * Файл хранится отдельно (IMPORT_STORAGE_PATH) и удаляется после commit.
 */
class OrmDefaultCreateImportSessions extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('import_sessions')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('file_name', 'string', [
                'nullable' => false,
                'size' => 255,
                'default' => null,
            ])
            ->addColumn('size', 'integer', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('storage_path', 'string', [
                'nullable' => false,
                'size' => 512,
                'default' => null,
            ])
            ->addColumn('columns', 'json', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('suggested_mapping', 'json', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('status', 'string', [
                'nullable' => false,
                'size' => 16,
                'default' => 'previewed',
            ])
            ->addColumn('imported_count', 'integer', [
                'nullable' => false,
                'default' => 0,
            ])
            ->addColumn('skipped_count', 'integer', [
                'nullable' => false,
                'default' => 0,
            ])
            ->addColumn('errors', 'json', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('created_by', 'string', [
                'nullable' => false,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('committed_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addIndex(['created_at'], ['name' => 'import_sessions_index_created_at'])
            ->create();
    }

    public function down(): void
    {
        $this->table('import_sessions')->drop()->run();
    }
}
