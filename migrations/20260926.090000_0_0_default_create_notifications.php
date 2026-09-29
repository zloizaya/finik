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
 * Уведомления и правила уведомлений: `notifications` — очередь
 * доставки и in-app inbox (`user_id` NULL = broadcast), `notification_rules` —
 * правила «событие → канал → получатели».
 */
class OrmDefaultCreateNotifications extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('notifications')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('user_id', 'integer', [
                'nullable' => true,
                'default' => null,
                'signed' => false,
            ])
            ->addColumn('channel', 'string', [
                'nullable' => false,
                'size' => 32,
                'default' => 'in_app',
            ])
            ->addColumn('event', 'string', [
                'nullable' => true,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('subject', 'string', [
                'nullable' => false,
                'size' => 255,
                'default' => null,
            ])
            ->addColumn('body', 'text', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('status', 'string', [
                'nullable' => false,
                'size' => 16,
                'default' => 'pending',
            ])
            ->addColumn('recipient', 'string', [
                'nullable' => true,
                'size' => 255,
                'default' => null,
            ])
            ->addColumn('dedupe_key', 'string', [
                'nullable' => true,
                'size' => 255,
                'default' => null,
            ])
            ->addColumn('payload', 'text', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('error', 'text', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('read_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('sent_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addForeignKey(['user_id'], 'users', ['id'], [
                'name' => 'notifications_fk_user',
                'onDelete' => 'CASCADE',
                'onUpdate' => 'CASCADE',
            ])
            ->addIndex(['user_id', 'created_at'], ['name' => 'notifications_index_user_created'])
            ->addIndex(['status', 'channel'], ['name' => 'notifications_index_status_channel'])
            ->addIndex(['dedupe_key', 'created_at'], ['name' => 'notifications_index_dedupe'])
            ->create();

        $this->table('notification_rules')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('name', 'string', [
                'nullable' => false,
                'size' => 128,
                'default' => null,
            ])
            ->addColumn('event', 'string', [
                'nullable' => false,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('conditions', 'text', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('channel', 'string', [
                'nullable' => false,
                'size' => 32,
                'default' => 'in_app',
            ])
            ->addColumn('recipients', 'text', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('subject', 'string', [
                'nullable' => true,
                'size' => 255,
                'default' => null,
            ])
            ->addColumn('is_active', 'boolean', [
                'nullable' => false,
                'default' => true,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addIndex(['event', 'is_active'], ['name' => 'notification_rules_index_event_active'])
            ->create();
    }

    public function down(): void
    {
        $this->table('notification_rules')->drop()->run();
        $this->table('notifications')->drop()->run();
    }
}
