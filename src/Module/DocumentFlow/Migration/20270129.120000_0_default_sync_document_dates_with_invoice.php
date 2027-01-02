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

namespace App\Module\DocumentFlow\Migration;

use Cycle\Migrations\Migration;

/**
 * Догоняющая синхронизация дат ранее сформированных документов со счётом.
 *
 * До появления `invoice.updated` документы, созданные по счёту, сохраняли
 * дату счёта на момент формирования и не обновлялись после inline-правки
 * даты счёта. Миграция приводит `issued_at` всех связанных не удалённых
 * документов к текущей дате счёта, не меняя номера и остальные поля.
 */
class OrmDefaultSyncDocumentDatesWithInvoice extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(<<<'SQL'
            UPDATE public.documents d
            SET issued_at = i.issued_at,
                updated_at = NOW()
            FROM public.invoices i
            WHERE d.invoice_id = i.id
              AND d.deleted_at IS NULL
              AND d.issued_at <> i.issued_at
            SQL);

        $this->database()->execute(<<<'SQL'
            UPDATE public.documents d
            SET issued_at = i.issued_at,
                updated_at = NOW()
            FROM public.invoices i
            WHERE d.invoice_id IS NULL
              AND d.source_entity_type = 'invoice'
              AND d.source_entity_id = i.id
              AND d.deleted_at IS NULL
              AND d.issued_at <> i.issued_at
            SQL);
    }

    public function down(): void
    {
        // Догоняющая синхронизация данных: прежние даты не восстанавливаются.
    }
}
