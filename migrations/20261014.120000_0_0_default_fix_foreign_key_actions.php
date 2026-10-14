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
 * Исправление действий внешних ключей, созданных с неработающими опциями.
 *
 * В cycle/migrations опции FK читаются ключами `delete`/`update`, а написанные
 * в шести более ранних миграциях `onDelete`/`onUpdate` молча игнорировались —
 * ключи создавались как `NO ACTION`. Здесь пересоздаём затронутые ключи с
 * задуманными действиями (CASCADE / SET NULL). Сами исходные миграции тоже
 * исправлены — этот файл нужен только для уже применённых баз.
 */
class OrmDefaultFixForeignKeyActions extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('notifications')
            ->alterForeignKey(['user_id'], 'users', ['id'], ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->update();

        $this->table('notification_reads')
            ->alterForeignKey(['notification_id'], 'notifications', ['id'], ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->update();

        $this->table('payment_submissions')
            ->alterForeignKey(['payment_request_id'], 'payment_requests', ['id'], ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->alterForeignKey(['created_by'], 'users', ['id'], ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->update();

        $this->table('payment_exports')
            ->alterForeignKey(['payment_submission_id'], 'payment_submissions', ['id'], ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->alterForeignKey(['created_by'], 'users', ['id'], ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->update();

        $this->table('categorization_rules')
            ->alterForeignKey(['category_id'], 'category', ['id'], ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->alterForeignKey(['counterparty_id'], 'counterparties', ['id'], ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->alterForeignKey(['wallet_id'], 'wallet', ['id'], ['delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->alterForeignKey(['legal_entity_id'], 'legal_entities', ['id'], ['delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->alterForeignKey(['project_id'], 'projects', ['id'], ['delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->update();
    }

    public function down(): void
    {
        $noAction = ['delete' => 'NO ACTION', 'update' => 'NO ACTION'];

        $this->table('notifications')
            ->alterForeignKey(['user_id'], 'users', ['id'], $noAction)
            ->update();

        $this->table('notification_reads')
            ->alterForeignKey(['notification_id'], 'notifications', ['id'], $noAction)
            ->update();

        $this->table('payment_submissions')
            ->alterForeignKey(['payment_request_id'], 'payment_requests', ['id'], $noAction)
            ->alterForeignKey(['created_by'], 'users', ['id'], $noAction)
            ->update();

        $this->table('payment_exports')
            ->alterForeignKey(['payment_submission_id'], 'payment_submissions', ['id'], $noAction)
            ->alterForeignKey(['created_by'], 'users', ['id'], $noAction)
            ->update();

        $this->table('categorization_rules')
            ->alterForeignKey(['category_id'], 'category', ['id'], $noAction)
            ->alterForeignKey(['counterparty_id'], 'counterparties', ['id'], $noAction)
            ->alterForeignKey(['wallet_id'], 'wallet', ['id'], $noAction)
            ->alterForeignKey(['legal_entity_id'], 'legal_entities', ['id'], $noAction)
            ->alterForeignKey(['project_id'], 'projects', ['id'], $noAction)
            ->update();
    }
}
