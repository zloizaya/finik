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

namespace App\Module\Job\OneC\Infrastructure\Format;

use DateTimeImmutable;
use DateTimeInterface;
use DOMDocument;
use DOMElement;

/**
 * Выгрузка в 1С:Бухгалтерию (формат EnterpriseData, подмножество XDTO):
 * Catalog_Контрагенты, Document_СчетФактураВыданный,
 * Document_ПоступлениеНаРасчетныйСчет.
 *
 * Суммы — в рублях с копейками (в отличие от CommerceML, где суммы
 * выгружаются целыми копейками).
 */
final class EnterpriseDataFormatter
{
    private const VERSION = '1.0';

    /**
     * @param list<array{name: string, inn: string, kpp: string}> $counterparties
     */
    public function formatCatalogCounterparties(string $from, string $to, array $counterparties = []): string
    {
        $doc = $this->createDocument();
        $root = $doc->documentElement;
        $catalog = $doc->createElement('Catalog');
        $catalog->setAttribute('type', 'Catalog_Контрагенты');
        $root->appendChild($catalog);
        $catalog->appendChild($this->text($doc, 'Ид', 'catalog-counterparties-' . $from . '-' . $to));
        $catalog->appendChild($this->text($doc, 'Наименование', 'Контрагенты'));
        $catalog->appendChild($this->text($doc, 'ДатаФормирования', (new DateTimeImmutable())->format('Y-m-d')));
        $catalog->appendChild($this->text($doc, 'ПериодС', $from));
        $catalog->appendChild($this->text($doc, 'ПериодПо', $to));
        $elements = $doc->createElement('СправочникЭлементы');
        foreach ($counterparties as $row) {
            $element = $doc->createElement('Элемент');
            $element->appendChild($this->text($doc, 'Наименование', $row['name']));
            $element->appendChild($this->text($doc, 'ИНН', $row['inn']));
            $element->appendChild($this->text($doc, 'КПП', $row['kpp']));
            $elements->appendChild($element);
        }
        $catalog->appendChild($elements);

        return (string) $doc->saveXML();
    }

    /**
     * @param list<array{number: string, date: DateTimeImmutable, amountKopecks: int, counterpartyName: string, items?: list<array{name: string, quantity: string, unit: string, priceKopecks: int, amountKopecks: int, vatRate: int|null, vatAmountKopecks: int}>}> $invoices
     */
    public function formatInvoices(string $from, string $to, array $invoices = []): string
    {
        $doc = $this->createDocument();
        $root = $doc->documentElement;
        $docs = $doc->createElement('Documents');
        $docs->setAttribute('type', 'Document_СчетФактураВыданный');
        $root->appendChild($docs);
        $docs->appendChild($this->text($doc, 'Ид', 'invoices-' . $from . '-' . $to));
        $docs->appendChild($this->text($doc, 'Наименование', 'СчетФактураВыданный'));
        $docs->appendChild($this->text($doc, 'ДатаФормирования', (new DateTimeImmutable())->format('Y-m-d')));
        $docs->appendChild($this->text($doc, 'ПериодС', $from));
        $docs->appendChild($this->text($doc, 'ПериодПо', $to));
        $list = $doc->createElement('Документы');
        foreach ($invoices as $row) {
            $node = $this->paymentNode($doc, $row, addPurpose: false);
            $items = $row['items'] ?? [];
            if ($items !== []) {
                $itemsNode = $doc->createElement('Товары');
                foreach ($items as $item) {
                    $itemNode = $doc->createElement('Товар');
                    $itemNode->appendChild($this->text($doc, 'Наименование', $item['name']));
                    $itemNode->appendChild($this->text($doc, 'Количество', $item['quantity']));
                    $itemNode->appendChild($this->text($doc, 'Единица', $item['unit']));
                    $itemNode->appendChild($this->text($doc, 'Цена', $this->rubles($item['priceKopecks'])));
                    $itemNode->appendChild($this->text($doc, 'Сумма', $this->rubles($item['amountKopecks'])));
                    $itemNode->appendChild($this->text($doc, 'СтавкаНДС', $item['vatRate'] === null ? '' : (string) $item['vatRate']));
                    $itemNode->appendChild($this->text($doc, 'СуммаНДС', $this->rubles($item['vatAmountKopecks'])));
                    $itemsNode->appendChild($itemNode);
                }
                $node->appendChild($itemsNode);
            }
            $list->appendChild($node);
        }
        $docs->appendChild($list);

        return (string) $doc->saveXML();
    }

    /**
     * @param list<array{number: string, date: DateTimeImmutable, amountKopecks: int, purpose: string, counterpartyName: string}> $payments
     */
    public function formatBankDocuments(string $from, string $to, array $payments = []): string
    {
        $doc = $this->createDocument();
        $root = $doc->documentElement;
        $docs = $doc->createElement('Documents');
        $docs->setAttribute('type', 'Document_ПоступлениеНаРасчетныйСчет');
        $root->appendChild($docs);
        $docs->appendChild($this->text($doc, 'Ид', 'bankdocs-' . $from . '-' . $to));
        $docs->appendChild($this->text($doc, 'Наименование', 'ПоступлениеНаРасчетныйСчет'));
        $docs->appendChild($this->text($doc, 'ДатаФормирования', (new DateTimeImmutable())->format('Y-m-d')));
        $docs->appendChild($this->text($doc, 'ПериодС', $from));
        $docs->appendChild($this->text($doc, 'ПериодПо', $to));
        $list = $doc->createElement('Документы');
        foreach ($payments as $row) {
            $list->appendChild($this->paymentNode($doc, $row, addPurpose: true));
        }
        $docs->appendChild($list);

        return (string) $doc->saveXML();
    }

    /**
     * Склеивает несколько документов <EnterpriseData> в один: у результата
     * единственный корневой узел, иначе XML не будет well-formed.
     *
     * @param list<string> $documents
     */
    public function combine(array $documents): string
    {
        if ($documents === []) {
            return (string) $this->createDocument()->saveXML();
        }
        if (\count($documents) === 1) {
            return $documents[0];
        }

        $combined = $this->createDocument();
        $root = $combined->documentElement;
        foreach ($documents as $xml) {
            $part = new DOMDocument();
            if (!$part->loadXML($xml) || $part->documentElement === null) {
                continue;
            }
            foreach ($part->documentElement->childNodes as $child) {
                // ДатаФормирования уже есть в общем корне — не дублируем.
                if ($child instanceof DOMElement && $child->tagName !== 'ДатаФормирования') {
                    $root->appendChild($combined->importNode($child, true));
                }
            }
        }

        return (string) $combined->saveXML();
    }

    /**
     * @param array{number: string, date: DateTimeImmutable, amountKopecks: int, counterpartyName: string, purpose?: string, items?: list<array{name: string, quantity: string, unit: string, priceKopecks: int, amountKopecks: int, vatRate: int|null, vatAmountKopecks: int}>} $row
     */
    private function paymentNode(DOMDocument $doc, array $row, bool $addPurpose): DOMElement
    {
        $node = $doc->createElement('Документ');
        $node->appendChild($this->text($doc, 'Номер', $row['number']));
        $node->appendChild($this->text($doc, 'Дата', $row['date']->format('Y-m-d')));
        $node->appendChild($this->text($doc, 'Сумма', $this->rubles($row['amountKopecks'])));
        $node->appendChild($this->text($doc, 'Контрагент', $row['counterpartyName']));
        if ($addPurpose) {
            $node->appendChild($this->text($doc, 'Назначение', $row['purpose'] ?? ''));
        }

        return $node;
    }

    /**
     * Копейки → рубли с копейками, строкой ("1234.50").
     */
    private function rubles(int $kopecks): string
    {
        return sprintf('%d.%02d', intdiv($kopecks, 100), abs($kopecks % 100));
    }

    private function createDocument(): DOMDocument
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->createElement('EnterpriseData');
        $root->setAttribute('version', self::VERSION);
        $doc->appendChild($root);
        $root->appendChild($this->text($doc, 'ДатаФормирования', (new DateTimeImmutable())->format(DateTimeInterface::ATOM)));

        return $doc;
    }

    private function text(DOMDocument $doc, string $name, string $value): DOMElement
    {
        $el = $doc->createElement($name);
        $el->appendChild($doc->createTextNode($value));

        return $el;
    }
}
