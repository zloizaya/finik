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
 * Ключи идемпотентности (`idempotency_keys`): middleware запоминает ключ клиента,
 * хеш запроса и первый успешный ответ POST-эндпоинта. Повтор с тем же ключом и
 * тем же телом отдаёт сохранённый ответ без повторного выполнения операции.
 */
class OrmDefaultCreateIdempotencyKeys extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('idempotency_keys')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('idempotency_key', 'string', [
                'length' => 255,
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('endpoint', 'string', [
                'length' => 255,
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('request_hash', 'string', [
                'length' => 64,
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('response_status', 'integer', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('response_body', 'text', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('response_content_type', 'string', [
                'length' => 255,
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('expires_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addIndex(['idempotency_key'], ['name' => 'idempotency_keys_index_key', 'unique' => true])
            ->addIndex(['expires_at'], ['name' => 'idempotency_keys_index_expires_at'])
            ->create();
    }

    public function down(): void
    {
        $this->table('idempotency_keys')->drop()->run();
    }
}
