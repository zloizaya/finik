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
 * Вложения документов (Этап H1): файлы, привязанные к операции, счёту,
 * счёту-фактуре, договору или контрагенту. `entity_type`/`entity_id` —
 * полиморфная ссылка без FK (проверку существования сущности делает сервис).
 */
class OrmDefaultCreateAttachments extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('attachments')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('entity_type', 'string', [
                'nullable' => false,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('entity_id', 'string', [
                'nullable' => false,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('file_name', 'string', [
                'nullable' => false,
                'size' => 255,
                'default' => null,
            ])
            ->addColumn('mime_type', 'string', [
                'nullable' => false,
                'size' => 128,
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
            ->addColumn('uploaded_by', 'string', [
                'nullable' => false,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addIndex(['entity_type', 'entity_id'], ['name' => 'attachments_index_entity'])
            ->addIndex(['created_at'], ['name' => 'attachments_index_created_at'])
            ->create();
    }

    public function down(): void
    {
        $this->table('attachments')->drop()->run();
    }
}
