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

namespace App\Module\DocumentTemplate\Domain\Enum;

/**
 * Тип документа, для которого пользователь может загрузить свой шаблон.
 *
 * Набор расширяемый: значения совпадают с видами документов, которые уже
 * генерирует модуль Pdf (счёт, акт, договор, счёт-фактура, дивиденды, акт
 * сверки) и документооборот (УПД/ТОРГ-12/ТТН/прочие). Чтобы добавить новый
 * вид, достаточно дописать case — запись в БД хранится строкой, поэтому
 * миграция не нужна.
 */
enum DocumentType: string
{
    /** Счёт на оплату (`GET /invoices/{id}/pdf`). */
    case INVOICE = 'invoice';
    /** Акт выполненных работ (`GET /invoices/{id}/act/pdf`). */
    case ACT = 'act';
    /** Договор (`GET /contracts/{id}/pdf`). */
    case CONTRACT = 'contract';
    /** Счёт-фактура / УПД (`GET /vat-invoices/{id}/pdf`). */
    case VAT_INVOICE = 'vat-invoice';
    /** Решение о дивидендах (`GET /reports/dividend-decision/pdf`). */
    case DIVIDEND_DECISION = 'dividend-decision';
    /** Акт сверки с контрагентом (`GET /counterparties/{id}/reconciliation-statement?format=pdf`). */
    case RECONCILIATION_STATEMENT = 'reconciliation-statement';
    case UPD = 'upd';
    case TORG12 = 'torg12';
    case TTN = 'ttn';
    /** Прочие документы документооборота (`GET /documents/{id}/pdf`). */
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::INVOICE => 'Счёт на оплату',
            self::ACT => 'Акт выполненных работ',
            self::CONTRACT => 'Договор',
            self::VAT_INVOICE => 'Счёт-фактура (УПД)',
            self::DIVIDEND_DECISION => 'Решение о дивидендах',
            self::RECONCILIATION_STATEMENT => 'Акт сверки',
            self::UPD => 'УПД',
            self::TORG12 => 'ТОРГ-12',
            self::TTN => 'ТТН',
            self::OTHER => 'Документ',
        };
    }

    /** Подпись типа в шапке PDF. */
    public function documentTitle(): string
    {
        return $this->label();
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}