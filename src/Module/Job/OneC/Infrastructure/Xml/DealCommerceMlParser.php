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

namespace App\Module\Job\OneC\Infrastructure\Xml;

use App\Module\Job\OneC\Domain\Exception\OneCInvalidDocumentException;
use App\Module\Job\OneC\Domain\ValueObject\OneCDealImportItem;
use SimpleXMLElement;

use function is_array;
use function libxml_clear_errors;
use function libxml_use_internal_errors;
use function preg_match;
use function simplexml_load_string;
use function strlen;
use function trim;

/**
 * Разбор CommerceML 3.1 с блоком `<Сделки><Сделка>…`.
 *
 * Лимит документа — 10 МБ (контракт импорта). XXE закрыт дважды: внешние
 * сущности не загружаются (`LIBXML_NONET`, поведение PHP 8 по умолчанию), а
 * `<!DOCTYPE>`/`<!ENTITY>` отклоняются до разбора. Ошибка одного элемента не
 * прерывает документ: неполные строки вернутся как элементы с пустыми полями,
 * а импорт-сервис отчитается по каждой строке.
 */
final class DealCommerceMlParser
{
    public const MAX_DOCUMENT_SIZE = 10_485_760;

    /**
     * @return list<OneCDealImportItem>
     *
     * @throws OneCInvalidDocumentException
     */
    public function parse(string $xml): array
    {
        $xml = trim($xml);
        if ($xml === '') {
            throw OneCInvalidDocumentException::malformed('document is empty');
        }
        if (strlen($xml) > self::MAX_DOCUMENT_SIZE) {
            throw OneCInvalidDocumentException::malformed('document exceeds 10 MB');
        }
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $xml) === 1) {
            throw OneCInvalidDocumentException::malformed('DTD and entity declarations are not allowed');
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $root = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($root === false) {
            throw OneCInvalidDocumentException::malformed('XML is not well-formed');
        }
        if ($root->getName() !== 'CommerceML') {
            throw OneCInvalidDocumentException::malformed(
                'root element must be <CommerceML>, got <' . $root->getName() . '>',
            );
        }

        $nodes = $root->xpath('//Сделки/Сделка');
        if (!is_array($nodes) || $nodes === []) {
            $nodes = $root->xpath('//Сделка');
        }
        if (!is_array($nodes)) {
            return [];
        }

        $items = [];
        foreach ($nodes as $node) {
            $items[] = $this->toItem($node);
        }

        return $items;
    }

    private function toItem(SimpleXMLElement $node): OneCDealImportItem
    {
        /** @var array<string, string> $flat */
        $flat = [];
        /** @var array<string, string> $nested */
        $nested = [];
        $tags = null;

        foreach ($this->children($node) as $child) {
            $tag = $child['tag'];
            $element = $child['node'];

            if ($tag === 'Теги') {
                $tags = [];
                foreach ($this->children($element) as $tagChild) {
                    if ($tagChild['tag'] === 'Тег') {
                        $value = trim((string) $tagChild['node']);
                        if ($value !== '') {
                            $tags[] = $value;
                        }
                    }
                }
                continue;
            }

            if ($element->count() > 0) {
                $nested[$tag] = $this->nestedValue($element);
                continue;
            }

            $flat[$tag] = trim((string) $element);
        }

        return new OneCDealImportItem(
            externalId: $this->value($flat, $nested, 'Ид') ?? '',
            number: $this->value($flat, $nested, 'Номер') ?? '',
            date: $this->value($flat, $nested, 'Дата'),
            title: $this->value($flat, $nested, 'Наименование') ?? '',
            amount: $this->value($flat, $nested, 'Сумма'),
            currency: $this->value($flat, $nested, 'Валюта'),
            stage: $this->value($flat, $nested, 'Стадия'),
            status: $this->value($flat, $nested, 'Статус'),
            counterparty: $this->value($flat, $nested, 'Контрагент'),
            responsible: $this->value($flat, $nested, 'Ответственный'),
            contract: $this->value($flat, $nested, 'Договор'),
            project: $this->value($flat, $nested, 'Проект'),
            type: $this->value($flat, $nested, 'Тип'),
            tags: $tags,
            closedAt: $this->value($flat, $nested, 'ДатаЗавершения'),
            pipeline: $this->value($flat, $nested, 'Воронка'),
        );
    }

    /**
     * Вложенный объект 1С (`<Контрагент><Наименование>…`) читается по
     * наименованию, затем по `Ид`; простой текст — как есть.
     */
    private function nestedValue(SimpleXMLElement $node): string
    {
        $values = [];
        foreach ($this->children($node) as $child) {
            $values[$child['tag']] = trim((string) $child['node']);
        }

        foreach (['Наименование', 'НаименованиеПолное', 'Номер', 'Ид'] as $key) {
            if (($values[$key] ?? '') !== '') {
                return $values[$key];
            }
        }

        return trim((string) $node);
    }

    /**
     * Прямые дочерние элементы парами «тег + узел»: одноимённые соседи
     * (несколько `<Тег>`) не должны затирать друг друга.
     *
     * @return list<array{tag: string, node: SimpleXMLElement}>
     */
    private function children(SimpleXMLElement $node): array
    {
        $children = $node->children();
        if ($children === null) {
            return [];
        }

        $result = [];
        foreach ($children as $tag => $child) {
            $result[] = ['tag' => (string) $tag, 'node' => $child];
        }

        return $result;
    }

    /**
     * @param array<string, string> $flat
     * @param array<string, string> $nested
     */
    private function value(array $flat, array $nested, string $tag): ?string
    {
        $value = $nested[$tag] ?? $flat[$tag] ?? null;
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
