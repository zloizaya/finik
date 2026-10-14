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
 * Отпечатки строк импорта: защита от повторного импорта одного и того же
 * файла (двойная загрузка / повторный commit).
 *
 * Отпечаток — sha256 нормализованного содержимого строки (см.
 * `ImportRow::fingerprint()`). Уникальность по `fingerprint` делает строку
 * глобально неимпортируемой повторно, пока существует её отпечаток.
 *
 * `session_id` привязан к сессии (ON DELETE SET NULL): журнальные записи
 * `import:purge` не должны воскрешать уже импортированные строки.
 * `transaction_id` привязан к операции (ON DELETE CASCADE): каскад срабатывает
 * только при физическом удалении; штатное удаление операции — мягкое
 * (`deleted_at`), отпечаток при нём сохраняется, и вернуть операцию можно
 * через `POST /transactions/{id}/restore`, а не повторным импортом.
 */
class OrmDefaultCreateImportRowFingerprints extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('import_row_fingerprints')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('fingerprint', 'string', [
                'nullable' => false,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('session_id', 'integer', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('transaction_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addIndex(['fingerprint'], [
                'name' => 'import_row_fingerprints_index_fingerprint',
                'unique' => true,
            ])
            ->addForeignKey(['session_id'], 'import_sessions', ['id'], [
                'name' => 'import_row_fingerprints_foreign_session_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['transaction_id'], 'transactions', ['id'], [
                'name' => 'import_row_fingerprints_foreign_transaction_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('import_row_fingerprints')->drop()->run();
    }
}
