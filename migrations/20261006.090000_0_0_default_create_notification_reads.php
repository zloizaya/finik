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
 * Per-user состояние прочтения: `notification_reads` (notification_id +
 * user_id — уникально). Раньше `notifications.read_at` был один на запись,
 * и broadcast-запись прочитанная одним пользователем исчезала из непрочитанных
 * у всех. Колонка `notifications.read_at` убирается — единственным источником
 * истины становится таблица notification_reads.
 */
class OrmDefaultCreateNotificationReads extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('notification_reads')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('notification_id', 'integer', [
                'nullable' => false,
                'signed' => false,
            ])
            ->addColumn('user_id', 'integer', [
                'nullable' => false,
                'signed' => false,
            ])
            ->addColumn('read_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addForeignKey(['notification_id'], 'notifications', ['id'], [
                'name' => 'notification_reads_fk_notification',
                'onDelete' => 'CASCADE',
                'onUpdate' => 'CASCADE',
            ])
            ->addIndex(['notification_id', 'user_id'], ['name' => 'u_notification_reads_notification_user', 'unique' => true])
            ->addIndex(['user_id', 'read_at'], ['name' => 'notification_reads_index_user_read'])
            ->create();

        $this->table('notifications')->dropColumn('read_at')->update();
    }

    public function down(): void
    {
        $this->table('notification_reads')->drop()->run();
        $this->table('notifications')->addColumn('read_at', 'datetime', [
            'nullable' => true,
            'default' => null,
        ])->update();
    }
}
