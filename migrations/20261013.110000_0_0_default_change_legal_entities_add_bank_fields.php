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
 * Банковские реквизиты юрлица (этап P3 — передача платежей в банк).
 *
 * Плательщиком в платёжном поручении выступает юрлицо: расчётный счёт, БИК
 * и наименование банка хранятся здесь и подставляются в `PaymentOrder`
 * (см. `LegalEntity::getBankAccount()` и `PaymentOrder`-билдер).
 *
 * Все колонки nullable — реквизиты заполняются по мере подготовки передачи
 * платежей; существующие юрлица не затронуты.
 */
class OrmDefaultChangeLegalEntitiesAddBankFields extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('legal_entities')
            ->addColumn('bank_account', 'string', ['nullable' => true, 'size' => 34, 'default' => null])
            ->addColumn('bank_bik', 'string', ['nullable' => true, 'size' => 9, 'default' => null])
            ->addColumn('bank_name', 'string', ['nullable' => true, 'size' => 255, 'default' => null])
            ->update();
    }

    public function down(): void
    {
        $this->table('legal_entities')
            ->dropColumn('bank_account')
            ->dropColumn('bank_bik')
            ->dropColumn('bank_name')
            ->update();
    }
}
