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
 * E-mail и телефон контрагента (этап P2 — интеграция с CRM).
 *
 * `email` — дополнительный идентификатор контрагента для сопоставления
 * (CRM-сделка не всегда несёт ИНН), поэтому он уникален (`u_counterparties_email`,
 * множество NULL допускается). `phone` хранится справочно и для сопоставления
 * не используется.
 */
class OrmDefaultChangeCounterpartiesAddEmailPhone extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('counterparties')
            ->addColumn('email', 'string', ['nullable' => true, 'size' => 255, 'default' => null])
            ->addColumn('phone', 'string', ['nullable' => true, 'size' => 32, 'default' => null])
            ->addIndex(['email'], ['name' => 'u_counterparties_email', 'unique' => true])
            ->update();
    }

    public function down(): void
    {
        $this->table('counterparties')
            ->dropIndex('u_counterparties_email')
            ->dropColumn('email')
            ->dropColumn('phone')
            ->update();
    }
}
