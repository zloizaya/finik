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
 * Журнал CRM-событий (webhook'и amoCRM/Битрикс24) — этап P2.
 *
 * Ключ дедупликации — тройка `provider + external_id + event_type`
 * (уникальный индекс `crm_events_unique_key`): повторный webhook по той же
 * сделке не создаёт второй плановый платёж.
 *
 * `counterparty_id` и `scheduled_payment_id` — скалярные ссылки; заданы
 * внешними ключами с ON DELETE SET NULL, чтобы событие переживало удаление
 * связанных сущностей (журнал остаётся для разбора).
 */
class OrmDefaultCreateCrmEvents extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('crm_events')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('provider', 'string', ['size' => 20, 'nullable' => false])
            ->addColumn('external_id', 'string', ['size' => 64, 'nullable' => false])
            ->addColumn('event_type', 'string', ['size' => 24, 'nullable' => false])
            ->addColumn('status', 'string', ['size' => 16, 'nullable' => false, 'default' => 'received'])
            ->addColumn('amount', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('currency', 'string', ['size' => 3, 'nullable' => true, 'default' => null])
            ->addColumn('counterparty_name', 'string', ['size' => 500, 'nullable' => true, 'default' => null])
            ->addColumn('counterparty_email', 'string', ['size' => 255, 'nullable' => true, 'default' => null])
            ->addColumn('counterparty_phone', 'string', ['size' => 32, 'nullable' => true, 'default' => null])
            ->addColumn('counterparty_inn', 'string', ['size' => 32, 'nullable' => true, 'default' => null])
            ->addColumn('counterparty_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('scheduled_payment_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('deal_name', 'string', ['size' => 500, 'nullable' => true, 'default' => null])
            ->addColumn('closes_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('message', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('raw_payload', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['provider', 'external_id', 'event_type'], [
                'name' => 'crm_events_unique_key',
                'unique' => true,
            ])
            ->addIndex(['status'], ['name' => 'crm_events_index_status'])
            ->addIndex(['counterparty_id'], ['name' => 'crm_events_index_counterparty_id'])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], [
                'name' => 'crm_events_fk_counterparty',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->addForeignKey(['scheduled_payment_id'], 'scheduled_payments', ['id'], [
                'name' => 'crm_events_fk_scheduled_payment',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('crm_events')->drop()->delete();
    }
}
