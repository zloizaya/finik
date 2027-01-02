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

namespace App\Module\Pdf\Application\Service;

use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\Service\PlaceholderCatalogInterface;
use App\Module\DocumentTemplate\Domain\ValueObject\PlaceholderDefinition;

use function array_map;

/**
 * Справочник плейсхолдеров документов.
 *
 * Реализует контракт модуля шаблонов: он отдаёт справочник в API настроек и
 * используется при проверке загруженного файла. Только здесь перечислены ключи —
 * при добавлении нового поля документа ключ появляется здесь и в
 * {@see PlaceholderValuesBuilder}, который собирает значения.
 */
final class DocumentPlaceholderCatalog implements PlaceholderCatalogInterface
{
    public function definitions(DocumentType $documentType): array
    {
        $common = [
            new PlaceholderDefinition(
                'generated_at',
                'Дата формирования',
                'Момент выгрузки документа в PDF (не дата документа; для даты используйте document.issued_at).',
                '05.10.2026 14:30',
            ),
            new PlaceholderDefinition(
                'counterparty.name',
                'Контрагент',
                'Наименование контрагента; если не заполнено — прочерк.',
                'ООО «Ромашка»',
            ),
        ];

        $byType = match ($documentType) {
            DocumentType::INVOICE => [
                ...$this->invoiceDefinitions(),
                ...$this->paymentDefinitions(),
                ...$this->invoiceQrDefinitions(),
            ],
            DocumentType::ACT => $this->invoiceDefinitions(),
            DocumentType::VAT_INVOICE => $this->vatInvoiceDefinitions(),
            DocumentType::CONTRACT => $this->contractDefinitions(),
            DocumentType::DIVIDEND_DECISION => $this->dividendDecisionDefinitions(),
            DocumentType::RECONCILIATION_STATEMENT => $this->reconciliationStatementDefinitions(),
            DocumentType::UPD, DocumentType::TORG12, DocumentType::TTN, DocumentType::OTHER => $this->documentDefinitions(),
            DocumentType::HR_ORDER_HIRE, DocumentType::HR_ORDER_TRANSFER, DocumentType::HR_ORDER_PROMOTION,
            DocumentType::HR_ORDER_TERMINATION, DocumentType::HR_ORDER_VACATION => $this->hrOrderDefinitions(),
            DocumentType::PRODUCT_SKU, DocumentType::STOCK_RECEIPT => [],
        };

        if ($documentType === DocumentType::DIVIDEND_DECISION) {
            // В решении о дивидендах контрагента нет — не обещаем ключ,
            // который при подстановке остался бы пустым (см. paymentDefinitions).
            $common = array_values(array_filter(
                $common,
                static fn (PlaceholderDefinition $definition): bool => $definition->key !== 'counterparty.name',
            ));
        }

        return [...$common, ...$byType];
    }

    public function keys(DocumentType $documentType): array
    {
        return array_map(
            static fn(PlaceholderDefinition $definition): string => $definition->key,
            $this->definitions($documentType),
        );
    }

    /**
     * Общая часть счёта и акта: реквизиты документа и сумма.
     * Платёжные поля (оплачено/остаток) есть только у счёта — они вынесены
     * в {@see self::paymentDefinitions()}, иначе справочник обещал бы акту
     * плейсхолдеры, которые при подстановке останутся пустыми.
     *
     * @return list<PlaceholderDefinition>
     */
    private function invoiceDefinitions(): array
    {
        $common = [
            new PlaceholderDefinition('document.number', 'Номер документа', 'Номер счёта.', 'INV-2026-0142'),
            new PlaceholderDefinition(
                'document.issued_at',
                'Дата выставления',
                'Дата выставления счёта.',
                '01.10.2026',
            ),
            new PlaceholderDefinition(
                'document.issued_at_label',
                'Подпись даты',
                'Название даты документа: «Дата счёта» или «Дата акта».',
                'Дата счёта',
            ),
            new PlaceholderDefinition('document.due_at', 'Дата оплаты', 'Срок оплаты по счёту.', '15.10.2026'),
            new PlaceholderDefinition(
                'document.status',
                'Статус (код)',
                'Технический код статуса — для машинной обработки.',
                'partially_paid',
            ),
            new PlaceholderDefinition('document.status_label', 'Статус', 'Статус счёта по-русски.', 'Частично оплачен'),
            new PlaceholderDefinition('document.kind', 'Вид (код)', 'Технический код вида счёта.', 'receivable'),
            new PlaceholderDefinition('document.kind_label', 'Вид', 'Вид счёта по-русски.', 'Счёт на оплату'),
            new PlaceholderDefinition(
                'document.description',
                'Описание',
                'Комментарий к счёту; если не заполнен — пусто.',
                'Оплата за март',
            ),
            new PlaceholderDefinition('document.currency', 'Валюта', 'Код валюты счёта.', 'RUB'),
            new PlaceholderDefinition('contract.number', 'Номер договора', 'Договор, к которому привязан счёт.', 'Д-2026-001'),
            new PlaceholderDefinition(
                'invoice.items_table',
                'Таблица позиций',
                'HTML-таблица позиций счёта; вставляется в PDF вместо плейсхолдера. В DOCX-экспорте не поддерживается.',
                'Таблица товаров',
            ),
            new PlaceholderDefinition(
                'invoice.items_table_extended',
                'Расширенная таблица позиций',
                'HTML-таблица позиций с колонками №/Артикул/Наименование/Количество/Ед./Цена/НДС/Сумма.',
                'Таблица товаров с артикулами',
            ),
            new PlaceholderDefinition(
                'legal_entity.name',
                'Наименование юрлица',
                'Наименование компании-поставщика (юрлица документа).',
                'ООО «Финик»',
            ),
            new PlaceholderDefinition(
                'legal_entity.inn',
                'ИНН юрлица',
                'ИНН поставщика.',
                '7701234567',
            ),
            new PlaceholderDefinition(
                'legal_entity.kpp',
                'КПП юрлица',
                'КПП поставщика.',
                '770101001',
            ),
            new PlaceholderDefinition(
                'legal_entity.ogrn',
                'ОГРН юрлица',
                'ОГРН/ОГРНИП поставщика.',
                '1027700000001',
            ),
            new PlaceholderDefinition(
                'legal_entity.bank_name',
                'Банк юрлица',
                'Наименование банка поставщика.',
                'ПАО «Сбербанк»',
            ),
            new PlaceholderDefinition(
                'legal_entity.bank_bik',
                'БИК банка юрлица',
                'БИК банка поставщика.',
                '044525225',
            ),
            new PlaceholderDefinition(
                'legal_entity.bank_account',
                'Расчётный счёт юрлица',
                'Расчётный счёт поставщика.',
                '40702810900000000000',
            ),
            new PlaceholderDefinition(
                'legal_entity.bank_correspondent_account',
                'Корреспондентский счёт юрлица',
                'Корреспондентский счёт банка поставщика.',
                '30101810400000000225',
            ),
            new PlaceholderDefinition(
                'legal_entity.director_name',
                'Руководитель юрлица',
                'ФИО руководителя поставщика.',
                'Иванов И.И.',
            ),
            new PlaceholderDefinition(
                'legal_entity.director_status',
                'Должность руководителя юрлица',
                'Должность руководителя поставщика.',
                'Генеральный директор',
            ),
            new PlaceholderDefinition(
                'legal_entity.director_basis',
                'Основание полномочий руководителя юрлица',
                'На основании чего действует руководитель поставщика.',
                'Устава',
            ),
            new PlaceholderDefinition(
                'legal_entity.logo',
                'Логотип юрлица',
                'Логотип поставщика в виде data:image/...;base64 (или пусто).',
                'data:image/png;base64,iVBORw0KGgo=',
            ),
            new PlaceholderDefinition(
                'legal_entity.signature',
                'Подпись юрлица',
                'Загруженная подпись юрлица в виде data:image/...;base64 (или пусто).',
                'data:image/png;base64,iVBORw0KGgo=',
            ),
            new PlaceholderDefinition(
                'legal_entity.stamp',
                'Печать юрлица',
                'Загруженная печать юрлица в виде data:image/...;base64 (или пусто).',
                'data:image/png;base64,iVBORw0KGgo=',
            ),
            new PlaceholderDefinition(
                'document.signature',
                'Подпись в документе',
                'Загруженная подпись выбранного юрлица в виде data:image/...;base64 (или пусто).',
                'data:image/png;base64,iVBORw0KGgo=',
            ),
            new PlaceholderDefinition(
                'document.stamp',
                'Печать в документе',
                'Загруженная печать выбранного юрлица в виде data:image/...;base64 (или пусто).',
                'data:image/png;base64,iVBORw0KGgo=',
            ),
            new PlaceholderDefinition(
                'counterparty.inn',
                'ИНН контрагента',
                'ИНН покупателя/заказчика.',
                '7709876543',
            ),
            new PlaceholderDefinition(
                'counterparty.kpp',
                'КПП контрагента',
                'КПП покупателя/заказчика.',
                '770901001',
            ),
            new PlaceholderDefinition(
                'counterparty.director_name',
                'Руководитель контрагента',
                'ФИО руководителя контрагента.',
                'Петров П.П.',
            ),
            new PlaceholderDefinition(
                'counterparty.director_status',
                'Должность руководителя контрагента',
                'Должность руководителя контрагента.',
                'Директор',
            ),
            new PlaceholderDefinition(
                'counterparty.director_basis',
                'Основание полномочий руководителя контрагента',
                'На основании чего действует руководитель контрагента.',
                'Устава',
            ),
            new PlaceholderDefinition(
                'counterparty.bank_name',
                'Банк контрагента',
                'Наименование банка выбранного реквизита контрагента (или реквизита по умолчанию).',
                'ПАО «Банк»',
            ),
            new PlaceholderDefinition(
                'counterparty.bank_bik',
                'БИК банка контрагента',
                'БИК банка выбранного реквизита контрагента (или реквизита по умолчанию).',
                '044525225',
            ),
            new PlaceholderDefinition(
                'counterparty.bank_account',
                'Расчётный счёт контрагента',
                'Расчётный счёт выбранного реквизита контрагента (или реквизита по умолчанию).',
                '40702810000000000001',
            ),
            new PlaceholderDefinition(
                'counterparty.bank_correspondent_account',
                'Корреспондентский счёт банка контрагента',
                'Корреспондентский счёт банка выбранного реквизита контрагента (или реквизита по умолчанию).',
                '30101810400000000225',
            ),
            new PlaceholderDefinition(
                'tax.vat_title',
                'Название налога',
                'Короткое название налога (НДС).',
                'НДС',
            ),
            new PlaceholderDefinition(
                'tax.vat_label',
                'Подпись НДС',
                'Подпись строки НДС в итогах.',
                'В том числе НДС',
            ),
        ];

        $amounts = [
            new PlaceholderDefinition('amount.total', 'Сумма', 'Сумма документа с разделителями: «1 234,56 ₽».', '1 234,56 ₽'),
            new PlaceholderDefinition(
                'amount.total_raw',
                'Сумма (числом)',
                'Сумма числом, без символа валюты.',
                '1 234,56',
            ),
            new PlaceholderDefinition(
                'amount.total_in_words',
                'Сумма прописью',
                'Сумма прописью по-русски.',
                'одна тысяча двести тридцать четыре рубля пятьдесят шесть копеек',
            ),
            new PlaceholderDefinition('amount.vat', 'Сумма НДС', 'Сумма НДС документа с разделителями.', '220,00 ₽'),
            new PlaceholderDefinition('amount.vat_raw', 'Сумма НДС (числом)', 'Сумма НДС документом.', '220,00'),
        ];

        return [...$common, ...$amounts];
    }

    /** @return list<PlaceholderDefinition> */
    private function invoiceQrDefinitions(): array
    {
        return [
            new PlaceholderDefinition(
                'invoice.qr_code',
                'QR-код счёта',
                'QR-код (data URI PNG) с реквизитами счёта и банковскими реквизитами поставщика.',
                'data:image/png;base64,iVBORw0KGgo=',
            ),
        ];
    }

    /**
     * Платёжная часть — только у счёта на оплату.
     *
     * @return list<PlaceholderDefinition>
     */
    private function paymentDefinitions(): array
    {
        return [
            new PlaceholderDefinition('amount.paid', 'Оплачено', 'Оплаченная сумма с разделителями.', '500,00 ₽'),
            new PlaceholderDefinition('amount.paid_raw', 'Оплачено (числом)', 'Оплаченная сумма числом.', '500,00'),
            new PlaceholderDefinition('amount.outstanding', 'Остаток', 'Неоплаченный остаток с разделителями.', '734,56 ₽'),
            new PlaceholderDefinition(
                'amount.outstanding_raw',
                'Остаток (числом)',
                'Неоплаченный остаток числом.',
                '734,56',
            ),
        ];
    }

    /**
     * Реквизиты контрагента (кроме имени — оно в общих плейсхолдерах).
     *
     * @return list<PlaceholderDefinition>
     */
    private function counterpartyDetailsDefinitions(): array
    {
        return [
            new PlaceholderDefinition('counterparty.inn', 'ИНН контрагента', 'ИНН покупателя/заказчика.', '7709876543'),
            new PlaceholderDefinition('counterparty.kpp', 'КПП контрагента', 'КПП покупателя/заказчика.', '770901001'),
            new PlaceholderDefinition('counterparty.director_name', 'Руководитель контрагента', 'ФИО руководителя контрагента.', 'Петров П.П.'),
            new PlaceholderDefinition('counterparty.director_status', 'Должность руководителя контрагента', 'Должность руководителя контрагента.', 'Директор'),
            new PlaceholderDefinition('counterparty.director_basis', 'Основание полномочий руководителя контрагента', 'На основании чего действует руководитель контрагента.', 'Устава'),
            new PlaceholderDefinition('counterparty.bank_name', 'Банк контрагента', 'Наименование банка выбранного реквизита контрагента (или реквизита по умолчанию).', 'ПАО «Банк»'),
            new PlaceholderDefinition('counterparty.bank_bik', 'БИК банка контрагента', 'БИК банка выбранного реквизита контрагента (или реквизита по умолчанию).', '044525225'),
            new PlaceholderDefinition('counterparty.bank_account', 'Расчётный счёт контрагента', 'Расчётный счёт выбранного реквизита контрагента (или реквизита по умолчанию).', '40702810000000000001'),
            new PlaceholderDefinition('counterparty.bank_correspondent_account', 'Корреспондентский счёт банка контрагента', 'Корреспондентский счёт банка выбранного реквизита контрагента (или реквизита по умолчанию).', '30101810400000000225'),
        ];
    }

    /** @return list<PlaceholderDefinition> */
    private function vatInvoiceDefinitions(): array
    {
        return [
            ...$this->counterpartyDetailsDefinitions(),
            new PlaceholderDefinition('document.number', 'Номер счёта-фактуры', 'Номер документа.', 'УПД-2026-0142'),
            new PlaceholderDefinition('document.issued_at', 'Дата выставления', 'Дата выставления.', '01.10.2026'),
            new PlaceholderDefinition('document.status', 'Статус (код)', 'Технический код статуса.', 'issued'),
            new PlaceholderDefinition('document.status_label', 'Статус', 'Статус по-русски.', 'Выставлен'),
            new PlaceholderDefinition('document.kind', 'Вид (код)', 'Технический код вида.', 'sale'),
            new PlaceholderDefinition('document.kind_label', 'Вид', 'Вид по-русски.', 'Счёт-фактура (продажа)'),
            new PlaceholderDefinition('contract.number', 'Номер договора', 'Договор, к которому привязан документ.', 'Д-2026-001'),
            new PlaceholderDefinition('invoice.number', 'Номер счёта', 'Счёт, на который выставлена реализация.', 'INV-2026-0142'),
            new PlaceholderDefinition('amount.net', 'Сумма без НДС', 'База налога с разделителями.', '1 000,00 ₽'),
            new PlaceholderDefinition('amount.net_raw', 'Сумма без НДС (числом)', 'База налога числом.', '1 000,00'),
            new PlaceholderDefinition('amount.vat', 'Сумма НДС', 'НДС с разделителями.', '220,00 ₽'),
            new PlaceholderDefinition('amount.vat_raw', 'Сумма НДС (числом)', 'НДС числом.', '220,00'),
            new PlaceholderDefinition('amount.gross', 'Итого', 'Итого с НДС с разделителями.', '1 220,00 ₽'),
            new PlaceholderDefinition('amount.gross_raw', 'Итого (числом)', 'Итого числом.', '1 220,00'),
            new PlaceholderDefinition('amount.vat_rate', 'Ставка НДС', 'Ставка НДС в процентах.', '22'),
        ];
    }

    /** @return list<PlaceholderDefinition> */
    private function contractDefinitions(): array
    {
        return [
            ...$this->counterpartyDetailsDefinitions(),
            new PlaceholderDefinition('document.number', 'Номер договора', 'Номер договора.', 'Д-2026-001'),
            new PlaceholderDefinition('document.signed_at', 'Дата подписания', 'Дата подписания договора.', '01.10.2026'),
            new PlaceholderDefinition('document.valid_from', 'Действует с', 'Начало срока действия.', '01.10.2026'),
            new PlaceholderDefinition('document.valid_to', 'Действует по', 'Конец срока действия.', '31.12.2026'),
            new PlaceholderDefinition('document.subject', 'Предмет', 'Предмет договора.', 'Поставка товаров'),
            new PlaceholderDefinition(
                'document.description',
                'Описание',
                'Комментарий к договору; если не заполнен — пусто.',
                'Поставка по спецификации №1',
            ),
            new PlaceholderDefinition('document.status', 'Статус (код)', 'Технический код статуса.', 'active'),
            new PlaceholderDefinition('document.status_label', 'Статус', 'Статус по-русски.', 'Действует'),
            new PlaceholderDefinition('document.currency', 'Валюта', 'Код валюты договора.', 'RUB'),
            new PlaceholderDefinition('amount.total', 'Сумма договора', 'Сумма с разделителями.', '120 000,00 ₽'),
            new PlaceholderDefinition('amount.total_raw', 'Сумма (числом)', 'Сумма числом.', '120 000,00'),
        ];
    }

    /** @return list<PlaceholderDefinition> */
    private function documentDefinitions(): array
    {
        return [
            ...$this->counterpartyDetailsDefinitions(),
            new PlaceholderDefinition('document.number', 'Номер документа', 'Номер документа.', 'UPD-2026-0001'),
            new PlaceholderDefinition('document.issued_at', 'Дата документа', 'Дата выставления.', '01.10.2026'),
            new PlaceholderDefinition('document.kind', 'Вид (код)', 'Технический код вида.', 'upd'),
            new PlaceholderDefinition('document.kind_label', 'Вид', 'Вид документа по-русски.', 'УПД'),
            new PlaceholderDefinition('document.status', 'Статус (код)', 'Технический код статуса.', 'draft'),
            new PlaceholderDefinition('document.status_label', 'Статус', 'Статус по-русски.', 'Черновик'),
            new PlaceholderDefinition('document.title', 'Заголовок', 'Заголовок документа.', 'Поставка товаров'),
            new PlaceholderDefinition('document.description', 'Описание', 'Комментарий.', 'По договору №1'),
            new PlaceholderDefinition('document.currency', 'Валюта', 'Код валюты.', 'RUB'),
            new PlaceholderDefinition('amount.total', 'Сумма', 'Сумма с разделителями.', '1 234,56 ₽'),
            new PlaceholderDefinition('amount.total_raw', 'Сумма (числом)', 'Сумма числом.', '1 234,56'),
        ];
    }

    /** @return list<PlaceholderDefinition> */
    private function reconciliationStatementDefinitions(): array
    {
        return [
            new PlaceholderDefinition('document.period_start', 'Период с', 'Начало периода акта сверки.', '01.01.2026'),
            new PlaceholderDefinition('document.period_end', 'Период по', 'Конец периода акта сверки.', '31.12.2026'),
            new PlaceholderDefinition('document.currency', 'Валюта', 'Валюта акта сверки.', 'RUB'),
            new PlaceholderDefinition('opening_balance', 'Входящее сальдо', 'Сальдо на начало периода.', '0,00 ₽'),
            new PlaceholderDefinition('closing_balance', 'Исходящее сальдо', 'Сальдо на конец периода.', '1 234,56 ₽'),
            new PlaceholderDefinition('totals.income', 'Обороты: приход', 'Сумма приходных операций.', '10 000,00 ₽'),
            new PlaceholderDefinition('totals.expense', 'Обороты: расход', 'Сумма расходных операций.', '8 765,44 ₽'),
            new PlaceholderDefinition('totals.net', 'Обороты: итого', 'Приход минус расход.', '1 234,56 ₽'),
            new PlaceholderDefinition('rows.count', 'Операций', 'Количество операций в периоде.', '42'),
        ];
    }

    /** @return list<PlaceholderDefinition> */
    private function dividendDecisionDefinitions(): array
    {
        return [
            new PlaceholderDefinition('document.date', 'Дата решения', 'Дата среза дашборда (asOf).', '13.10.2026'),
            new PlaceholderDefinition('document.base_currency', 'Базовая валюта', 'Код базовой валюты расчёта.', 'RUB'),
            new PlaceholderDefinition('document.period_start', 'Прибыль с', 'Начало окна P&L (3 месяца).', '13.07.2026'),
            new PlaceholderDefinition('document.period_end', 'Прибыль по', 'Конец окна P&L.', '13.10.2026'),
            new PlaceholderDefinition('cash.total', 'Остатки кошельков', 'Суммарный остаток всех кошельков.', '500 000,00 ₽'),
            new PlaceholderDefinition('cash.free', 'Свободные деньги', 'Остатки минус резервы (freeCash).', '320 000,00 ₽'),
            new PlaceholderDefinition('reserved.total', 'Резерв (итого)', 'Сумма всех резервов.', '180 000,00 ₽'),
            new PlaceholderDefinition('reserved.vat', 'Резерв: НДС', 'НДС к уплате за текущий квартал.', '44 000,00 ₽'),
            new PlaceholderDefinition('reserved.payroll', 'Резерв: НДФЛ/взносы ФОТ', 'НДФЛ и взносы за текущий месяц.', '60 000,00 ₽'),
            new PlaceholderDefinition('reserved.payroll_payable', 'Резерв: ФОТ к выплате', 'Невыплаченный net ФОТ за месяц.', '90 000,00 ₽'),
            new PlaceholderDefinition('reserved.scheduled', 'Резерв: плановые платежи', 'Плановые платежи в горизонте 30 дней.', '50 000,00 ₽'),
            new PlaceholderDefinition('reserved.approvals', 'Резерв: согласованные заявки', 'Одобренные заявки на оплату в горизонте.', '20 000,00 ₽'),
            new PlaceholderDefinition('reserved.payables', 'Резерв: кредиторка', 'Счета к оплате со сроком ≤ 30 дней.', '30 000,00 ₽'),
            new PlaceholderDefinition('profit.window', 'Прибыль за окно', 'Чистая прибыль (3 месяца + выплаченные дивиденды).', '150 000,00 ₽'),
            new PlaceholderDefinition('profit.ytd', 'Прибыль с начала года', 'Чистая прибыль YTD (netProfit YTD).', '600 000,00 ₽'),
            new PlaceholderDefinition('dividends.potential', 'Можно вывести', 'Рекомендуемая сумма выплаты (potential).', '160 000,00 ₽'),
            new PlaceholderDefinition('dividends.paid', 'Выплачено', 'Уже выплачено дивидендов с начала года.', '100 000,00 ₽'),
            new PlaceholderDefinition('dividends.declared', 'Объявлено', 'Выплачено + открытые плановые дивиденды.', '120 000,00 ₽'),
            new PlaceholderDefinition('dividends.safe_ratio', 'Безопасная доля', 'Доля свободного кэша под выплату (настройка).', '0,50'),
            new PlaceholderDefinition('safety_months', 'Запас прочности', 'Месяцев жизни при текущем темпе расходов.', '7'),
        ];
    }

    /** @return list<PlaceholderDefinition> */
    private function hrOrderDefinitions(): array
    {
        return [
            new PlaceholderDefinition('document.number', 'Номер приказа', 'Номер кадрового приказа.', 'ПР-2026-001'),
            new PlaceholderDefinition('document.issued_at', 'Дата приказа', 'Дата кадрового приказа.', '01.10.2026'),
            new PlaceholderDefinition('document.title', 'Заголовок', 'Название документа.', 'Приказ о приёме на работу'),
            new PlaceholderDefinition('document.status', 'Статус (код)', 'Технический код статуса.', 'signed'),
            new PlaceholderDefinition('document.status_label', 'Статус', 'Статус приказа по-русски.', 'Подписан'),
            new PlaceholderDefinition('document.kind', 'Вид (код)', 'Технический код вида.', 'hire'),
            new PlaceholderDefinition('document.kind_label', 'Вид', 'Вид приказа по-русски.', 'Приём на работу'),
            new PlaceholderDefinition('employee.full_name', 'Сотрудник', 'ФИО сотрудника.', 'Иванов Иван Иванович'),
            new PlaceholderDefinition('employee.position', 'Должность', 'Должность сотрудника.', 'Менеджер'),
            new PlaceholderDefinition('employee.salary', 'Оклад', 'Оклад с разделителями.', '100 000,00 ₽'),
            new PlaceholderDefinition('employee.salary_raw', 'Оклад (числом)', 'Оклад числом.', '100 000,00'),
            new PlaceholderDefinition('order.number', 'Номер приказа', 'Номер приказа.', 'ПР-2026-001'),
            new PlaceholderDefinition('order.date', 'Дата приказа', 'Дата приказа.', '01.10.2026'),
            new PlaceholderDefinition('order.type', 'Тип (код)', 'Технический код типа.', 'hire'),
            new PlaceholderDefinition('order.type_label', 'Тип', 'Тип приказа по-русски.', 'Приём на работу'),
            new PlaceholderDefinition('order.status', 'Статус (код)', 'Статус (код).', 'signed'),
            new PlaceholderDefinition('order.status_label', 'Статус', 'Статус по-русски.', 'Подписан'),
            new PlaceholderDefinition('order.reason', 'Основание', 'Основание/комментарий.', 'Штатное расписание'),
            new PlaceholderDefinition('order.new_position', 'Новая должность', 'Новая должность/позиция.', 'Ведущий менеджер'),
            new PlaceholderDefinition('order.new_salary', 'Новый оклад', 'Новый оклад с разделителями.', '120 000,00 ₽'),
            new PlaceholderDefinition('order.termination_date', 'Дата увольнения', 'Дата увольнения.', '31.10.2026'),
        ];
    }
}