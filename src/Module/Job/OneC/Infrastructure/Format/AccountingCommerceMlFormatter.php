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

use App\Module\Job\OneC\Domain\ValueObject\OneCAccountingEntry;
use DateTimeImmutable;
use DateTimeInterface;
use DOMDocument;
use DOMElement;

/**
 * CommerceML 3.1 для проводок: `<CommerceML><Проводки><Проводка>…`.
 *
 * Формат только на чтение. Каждая проводка уже проверена на баланс
 * (дебет = кредит) сервисом выгрузки; строки содержат код и наименование
 * счёта, суммы в минорных единицах и валюту.
 */
final class AccountingCommerceMlFormatter
{
    /**
     * @param list<OneCAccountingEntry> $entries
     */
    public function format(string $from, string $to, array $entries): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;

        $root = $document->createElement('CommerceML');
        $root->setAttribute('version', '3.10');
        $root->setAttribute('generatedAt', (new DateTimeImmutable())->format(DateTimeInterface::ATOM));
        $document->appendChild($root);

        $root->appendChild($this->header($document, 'Проводки', $from, $to));

        $container = $document->createElement('Проводки');
        foreach ($entries as $entry) {
            $container->appendChild($this->entry($document, $entry));
        }
        $root->appendChild($container);

        return (string) $document->saveXML();
    }

    private function header(DOMDocument $document, string $type, string $from, string $to): DOMElement
    {
        $report = $document->createElement('Отчет');
        $report->appendChild($this->text($document, 'Тип', $type));
        $report->appendChild($this->text($document, 'Ид', $type . '-' . $from . '-' . $to));
        $report->appendChild(
            $this->text($document, 'ДатаФормирования', (new DateTimeImmutable())->format('Y-m-d')),
        );
        $report->appendChild($this->text($document, 'ПериодС', $from));
        $report->appendChild($this->text($document, 'ПериодПо', $to));

        return $report;
    }

    private function entry(DOMDocument $document, OneCAccountingEntry $entry): DOMElement
    {
        $node = $document->createElement('Проводка');
        $node->appendChild($this->text($document, 'Ид', (string) $entry->id));
        $node->appendChild($this->text($document, 'Номер', (string) $entry->id));
        $node->appendChild($this->text($document, 'Дата', $entry->date));
        $node->appendChild($this->text($document, 'Описание', $entry->description));
        $node->appendChild($this->text($document, 'Статус', $entry->status));
        $node->appendChild($this->text($document, 'Событие', $entry->eventType));

        if ($entry->sourceEntityType !== null && $entry->sourceEntityId !== null) {
            $source = $document->createElement('Источник');
            $source->appendChild($this->text($document, 'Тип', $entry->sourceEntityType));
            $source->appendChild($this->text($document, 'Ид', (string) $entry->sourceEntityId));
            $node->appendChild($source);
        }

        if ($entry->dealId !== null) {
            $node->appendChild($this->text($document, 'Сделка', (string) $entry->dealId));
        }
        if ($entry->reversalOfId !== null) {
            $node->appendChild($this->text($document, 'Сторно', (string) $entry->reversalOfId));
        }

        $lines = $document->createElement('Строки');
        foreach ($entry->lines as $line) {
            $lineNode = $document->createElement('Строка');
            $lineNode->appendChild($this->text($document, 'СчетКод', $line->accountCode));
            $lineNode->appendChild($this->text($document, 'СчетНаименование', $line->accountName));
            $lineNode->appendChild($this->text($document, 'Дебет', (string) $line->debit));
            $lineNode->appendChild($this->text($document, 'Кредит', (string) $line->credit));
            $lineNode->appendChild($this->text($document, 'Валюта', $line->currency));
            if ($line->memo !== null && $line->memo !== '') {
                $lineNode->appendChild($this->text($document, 'Комментарий', $line->memo));
            }
            $lines->appendChild($lineNode);
        }
        $node->appendChild($lines);

        $node->appendChild($this->text($document, 'ИтогоДебет', (string) $entry->totalDebit));
        $node->appendChild($this->text($document, 'ИтогоКредит', (string) $entry->totalCredit));

        return $node;
    }

    private function text(DOMDocument $document, string $tag, string $value): DOMElement
    {
        $node = $document->createElement($tag);
        if ($value !== '') {
            // DOMDocument сам разбивает `]]>` на безопасные CDATA-секции.
            $node->appendChild($document->createCDATASection($value));
        }

        return $node;
    }
}
