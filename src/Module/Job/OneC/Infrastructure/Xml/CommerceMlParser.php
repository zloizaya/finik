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
use App\Module\Job\OneC\Domain\ValueObject\OneCItem;
use SimpleXMLElement;

/**
 * Разбор CommerceML 3.1 в плоские элементы.
 *
 * Поддерживается подмножество, достаточное для обмена с управленческим учётом:
 * каталоги со справочниками «Контрагенты» и «Номенклатура», документы с
 * платёжными документами и счетами-фактурами. Элемент определяется тегом-обёрткой
 * (`СправочникЭлемент`, `Пакет`, `Документ`) и/или наличием `<Ид>`; тип объекта
 * берётся из `<Тип>` отчёта либо из `<Наименование>` каталога.
 *
 * XML разбирается с `LIBXML_NONET`; подстановка сущностей и внешние сущности
 * отключены (по умолчанию в PHP 8), поэтому документ извне не может ни прочитать
 * файлы, ни раздуть память.
 */
final class CommerceMlParser
{
    /** Тег-обёртка элемента объекта. */
    private const ITEM_WRAPPERS = ['СправочникЭлемент', 'Пакет', 'Документ'];

    /**
     * Дети-контейнеры: узел, внутри которого лежат элементы, сам объектом не
     * является. Без этой проверки `<Каталог>` со своими `<Ид>` и `<Наименование>`
     * распознавался бы как один элемент справочника, а вложенные объекты
     * потерялись бы.
     */
    private const CONTAINER_TAGS = ['Товары', 'Документы', ...self::ITEM_WRAPPERS];

    public const TYPE_COUNTERPARTY = 'Контрагенты';
    public const TYPE_PRODUCT = 'Номенклатура';

    /**
     * @return list<OneCItem>
     *
     * @throws OneCInvalidDocumentException
     */
    public function parse(string $xml): array
    {
        $xml = trim($xml);
        if ($xml === '') {
            throw OneCInvalidDocumentException::malformed('document is empty');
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

        $items = [];
        foreach ($this->children($root) as $child) {
            foreach ($this->collect($child['node']) as $item) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @return list<OneCItem>
     */
    private function collect(SimpleXMLElement $node, ?string $type = null): array
    {
        $children = $this->children($node);
        $nodeType = $type ?? $this->detectType($children);

        if ($nodeType !== null && !$this->isContainer($children) && $this->isItemNode($node, $children)) {
            return [$this->toItem($nodeType, $children)];
        }

        $items = [];
        foreach ($children as $child) {
            foreach ($this->collect($child['node'], $nodeType) as $item) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Тип объекта: из `<Тип>` документа или из `<Наименование>` каталога.
     *
     * @param list<array{tag: string, node: SimpleXMLElement}> $children
     */
    private function detectType(array $children): ?string
    {
        $type = $this->firstValue($children, 'Тип');
        if ($type !== null && $type !== '' && $type !== 'Справочник' && $type !== 'Документ') {
            return $type;
        }

        return $this->firstValue($children, 'Наименование');
    }

    /**
     * @param list<array{tag: string, node: SimpleXMLElement}> $children
     */
    private function isContainer(array $children): bool
    {
        foreach ($children as $child) {
            if (in_array($child['tag'], self::CONTAINER_TAGS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{tag: string, node: SimpleXMLElement}> $children
     */
    private function isItemNode(SimpleXMLElement $node, array $children): bool
    {
        if (in_array($node->getName(), self::ITEM_WRAPPERS, true)) {
            return true;
        }

        foreach ($children as $child) {
            if ($child['tag'] === 'Ид') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{tag: string, node: SimpleXMLElement}> $children
     */
    private function toItem(string $type, array $children): OneCItem
    {
        $values = [];
        $nested = [];
        $id = '';

        foreach ($children as $child) {
            $tag = $child['tag'];
            if ($this->children($child['node']) === []) {
                $values[$tag] ??= trim((string) $child['node']);
            } else {
                $nested[$tag] ??= trim((string) $child['node']);
            }

            if ($tag === 'Ид') {
                $id = trim((string) $child['node']);
            }
        }

        return new OneCItem($type, $id, $values, $nested);
    }

    /**
     * Прямые дочерние элементы списком: одноимённые соседи (несколько
     * `<СправочникЭлемент>`) не должны затирать друг друга, поэтому элементы
     * хранятся парами «тег + узел», а не в карте по тегу.
     *
     * Обращение через `$node->Тип` в Psalm считается всегда истинным из-за
     * магического `__isset` у SimpleXMLElement, поэтому теги читаются явно.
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
     * @param list<array{tag: string, node: SimpleXMLElement}> $children
     */
    private function firstValue(array $children, string $tag): ?string
    {
        foreach ($children as $child) {
            if ($child['tag'] === $tag) {
                $value = trim((string) $child['node']);

                return $value === '' ? null : $value;
            }
        }

        return null;
    }
}
