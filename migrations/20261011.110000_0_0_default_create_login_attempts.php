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
 * Rate limiting входа: таблица `login_attempts` (email_hash + ip +
 * attempted_at + success). E-mail хранится sha256-хешем — PII в таблице нет.
 * Счётчик неудач пары email+ip за 15 минут → 429 на POST /auth/tokens.
 */
class OrmDefaultCreateLoginAttempts extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('login_attempts')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('email_hash', 'string', [
                'nullable' => false,
                'default' => null,
                'size' => 64,
            ])
            ->addColumn('ip', 'string', [
                'nullable' => false,
                'default' => null,
                'size' => 45,
            ])
            ->addColumn('attempted_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('success', 'boolean', [
                'nullable' => false,
                'default' => false,
            ])
            ->addIndex(['email_hash', 'ip', 'attempted_at'], [
                'name' => 'login_attempts_index_pair_time',
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('login_attempts')->drop()->run();
    }
}
