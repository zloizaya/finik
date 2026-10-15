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

namespace App\Module\Job\OneC\Domain\Service;

use App\Module\Job\OneC\Domain\ValueObject\GeneratedDocument;

interface OneCBuhExportServiceInterface
{
    /**
     * Справочник контрагентов (Catalog_Контрагенты), участвовавших в операциях
     * периода.
     */
    public function exportCounterparties(string $from, string $to): GeneratedDocument;

    /**
     * Счета-фактуры выданные (Document_СчетФактураВыданный) за период.
     */
    public function exportInvoices(string $from, string $to): GeneratedDocument;

    /**
     * Поступления на расчётный счёт (Document_ПоступлениеНаРасчетныйСчет)
     * за период — только операции income.
     */
    public function exportBankDocuments(string $from, string $to): GeneratedDocument;

    /**
     * Выгрузка клиент-банка (формат 1CClientBankExchange) — сырой текстовый файл.
     */
    public function exportClientBank(string $from, string $to): GeneratedDocument;

    /**
     * Один well-formed документ EnterpriseData, объединяющий запрошенные типы.
     *
     * @param list<string> $types subset of counterparties|invoices|payments
     */
    public function exportEnterpriseData(string $from, string $to, array $types): GeneratedDocument;
}
