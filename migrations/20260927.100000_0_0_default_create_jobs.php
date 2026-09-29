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
 * Очередь отложенных операций: `jobs` хранит payload (JSON), результат и счётчики
 * попыток. Воркер (`queue:listen`) забирает записи в статусе pending, у которых
 * `available_at` не в будущем, переводит их в running и заполняет result/error.
 */
class OrmDefaultCreateJobs extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('jobs')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('type', 'string', [
                'length' => 64,
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('status', 'string', [
                'length' => 16,
                'nullable' => false,
                'default' => 'pending',
            ])
            ->addColumn('payload', 'text', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('result', 'text', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('error', 'text', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('attempts', 'integer', [
                'nullable' => false,
                'default' => 0,
                'signed' => false,
            ])
            ->addColumn('max_attempts', 'integer', [
                'nullable' => false,
                'default' => 3,
                'signed' => false,
            ])
            ->addColumn('available_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('started_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('finished_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addIndex(['status', 'available_at'], ['name' => 'jobs_index_status_available'])
            ->addIndex(['type'], ['name' => 'jobs_index_type'])
            ->create();
    }

    public function down(): void
    {
        $this->table('jobs')->drop()->run();
    }
}
