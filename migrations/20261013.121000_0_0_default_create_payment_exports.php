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
 * Таблица выгрузок платежных поручений в формате «Клиент-Банк» (канал
 * `file_1c`, этап P3).
 *
 * `payment_exports`: содержимое файла (UTF-8) хранится в БД — документ один
 * на поручение, объём небольшой; отдаётся сырьём через
 * `GET /payment-exports/{id}`.
 *
 * FK `payment_submission_id` → `payment_submissions.id` (CASCADE): при
 * удалении попытки передачи её файл уходит каскадом.
 */
class OrmDefaultCreatePaymentExports extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_exports')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('payment_submission_id', 'bigInteger', ['nullable' => false])
            ->addColumn('file_name', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('mime_type', 'string', ['size' => 120, 'nullable' => false, 'default' => 'text/plain'])
            ->addColumn('content', 'text', ['nullable' => false])
            ->addColumn('created_by', 'bigInteger', ['nullable' => false])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['payment_submission_id'], ['name' => 'payment_exports_index_submission'])
            ->addForeignKey(['payment_submission_id'], 'payment_submissions', ['id'], [
                'name' => 'payment_exports_fk_payment_submission',
                'onDelete' => 'CASCADE',
                'onUpdate' => 'CASCADE',
            ])
            ->addForeignKey(['created_by'], 'users', ['id'], [
                'name' => 'payment_exports_fk_created_by',
                'onDelete' => 'CASCADE',
                'onUpdate' => 'CASCADE',
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('payment_exports')->drop()->delete();
    }
}
