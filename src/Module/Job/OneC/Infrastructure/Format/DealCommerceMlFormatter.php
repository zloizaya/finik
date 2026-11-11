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

use App\Module\Job\OneC\Domain\ValueObject\OneCDealExportRow;
use DateTimeImmutable;
use DateTimeInterface;
use DOMDocument;
use DOMElement;

/**
 * CommerceML 3.1 для сделок: `<CommerceML><Сделки><Сделка>…`.
 *
 * Суммы — целые минорные единицы валюты сделки (для RUB — копейки), как в
 * остальном учёте. Необязательные поля опускаются, чтобы 1С не получала
 * пустых узлов. Все значения пишутся через CDATA.
 */
final class DealCommerceMlFormatter
{
    /**
     * @param list<OneCDealExportRow> $deals
     */
    public function format(string $from, string $to, array $deals): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;

        $root = $document->createElement('CommerceML');
        $root->setAttribute('version', '3.10');
        $root->setAttribute('generatedAt', (new DateTimeImmutable())->format(DateTimeInterface::ATOM));
        $document->appendChild($root);

        $root->appendChild($this->header($document, 'Сделки', $from, $to));

        $container = $document->createElement('Сделки');
        foreach ($deals as $deal) {
            $container->appendChild($this->deal($document, $deal));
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

    private function deal(DOMDocument $document, OneCDealExportRow $deal): DOMElement
    {
        $node = $document->createElement('Сделка');
        $node->appendChild($this->text($document, 'Ид', $deal->id));
        $node->appendChild($this->text($document, 'Номер', $deal->number));
        $node->appendChild($this->text($document, 'Дата', $deal->date));
        $node->appendChild($this->text($document, 'Наименование', $deal->title));
        $node->appendChild($this->text($document, 'Сумма', (string) $deal->amount));
        $node->appendChild($this->text($document, 'Валюта', $deal->currency));

        $this->appendOptional($document, $node, 'Стадия', $deal->stage);
        $node->appendChild($this->text($document, 'Статус', $deal->status));
        $this->appendOptional($document, $node, 'Контрагент', $deal->counterparty);
        $this->appendOptional($document, $node, 'Ответственный', $deal->responsible);
        $this->appendOptional($document, $node, 'Договор', $deal->contract);
        $this->appendOptional($document, $node, 'Проект', $deal->project);
        $this->appendOptional($document, $node, 'Тип', $deal->type);

        if ($deal->tags !== []) {
            $tags = $document->createElement('Теги');
            foreach ($deal->tags as $tag) {
                $tags->appendChild($this->text($document, 'Тег', $tag));
            }
            $node->appendChild($tags);
        }

        $this->appendOptional($document, $node, 'ДатаЗавершения', $deal->closedAt);

        return $node;
    }

    private function appendOptional(DOMDocument $document, DOMElement $parent, string $tag, ?string $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $parent->appendChild($this->text($document, $tag, $value));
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
