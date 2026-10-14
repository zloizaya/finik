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
 * Таблица попыток передачи платежа в банк (этап P3, без ЭЦП).
 *
 * `payment_submissions`: каждая попытка передачи согласованной заявки на
 * оплату (`payment_requests`) отдельной строкой. `external_id` — идентификатор
 * платежа у банка (для канала `file_1c` всегда null); `payload` — сырой ответ
 * провайдера для журнала.
 *
 * FK `payment_request_id` → `payment_requests.id` (CASCADE): заявка не может
 * существовать без платежа; при удалении заявки её передачи уходят каскадом.
 */
class OrmDefaultCreatePaymentSubmissions extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_submissions')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('payment_request_id', 'bigInteger', ['nullable' => false])
            ->addColumn('channel', 'string', ['size' => 32, 'nullable' => false])
            ->addColumn('status', 'string', ['size' => 32, 'nullable' => false, 'default' => 'pending_signature'])
            ->addColumn('external_id', 'string', ['size' => 128, 'nullable' => true, 'default' => null])
            ->addColumn('export_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('message', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('payload', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('created_by', 'bigInteger', ['nullable' => false])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['payment_request_id', 'created_at'], ['name' => 'payment_submissions_index_request_created'])
            ->addIndex(['external_id'], ['name' => 'payment_submissions_index_external_id'])
            ->addIndex(['status'], ['name' => 'payment_submissions_index_status'])
            ->addForeignKey(['payment_request_id'], 'payment_requests', ['id'], [
                'name' => 'payment_submissions_fk_payment_request',
                'onDelete' => 'CASCADE',
                'onUpdate' => 'CASCADE',
            ])
            ->addForeignKey(['created_by'], 'users', ['id'], [
                'name' => 'payment_submissions_fk_created_by',
                'onDelete' => 'CASCADE',
                'onUpdate' => 'CASCADE',
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('payment_submissions')->drop()->delete();
    }
}
