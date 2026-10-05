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

namespace App\Module\DocumentTemplate\Infrastructure\Office;

use function array_fill;
use function array_keys;
use function count;
use function html_entity_decode;
use function htmlspecialchars;
use function is_array;
use function preg_match_all;
use function preg_replace_callback;
use function str_contains;
use function strlen;
use function substr;

use const ENT_QUOTES;
use const ENT_XML1;
use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;

/**
 * Подстановка значений в текстовые узлы OOXML-документа (DOCX/XLSX).
 *
 * ### Одна кодировка
 *
 * Работа идёт в «текстовом пространстве»: узлы декодируются, значения
 * подставляются как есть, результат кодируется ровно один раз при сборке обратно.
 * Поэтому `<`/`&` в данных не ломают XML и остаются текстом — требование
 * «экранировать всё» выполнено, и значения не экранируются дважды.
 *
 * ### Разорванные плейсхолдеры (особенность DOCX)
 *
 * Word режет текст на раны (`<w:r><w:t>`) по правилам правописания, поэтому
 * `{{document.number}}` в живом файле лежит тремя кусками:
 * `<w:t>{{doc</w:t></w:r><w:r><w:t>ument.number}}</w:t>`. Подстановка по строке
 * его не видит. Здесь узлы группы (абзац в DOCX, строка shared-строки в XLSX)
 * склеиваются в один текст, плейсхолдер ищется в склейке, а результат
 * разносится обратно по узлам: символы подставленного значения достаются тому
 * узлу, в котором начинался плейсхолдер. Разметка вокруг сохраняется.
 *
 * Плейсхолдер без значения заменяется пустой строкой — «сырых» `{{…}}` в
 * готовом документе не остаётся.
 *
 * @phpstan-type TextNode array{offset: int, length: int, text: string, prefix: string, suffix: string}
 */
final class OfficeXmlPlaceholderReplacer
{
    /** Части DOCX/XLSX, в которых ищем текст с плейсхолдерами. */
    private const TEXT_PART_PATTERNS = [
        '#^word/document\.xml$#',
        '#^word/(header|footer)\d*\.xml$#',
        '#^word/footnotes\.xml$#',
        '#^word/endnotes\.xml$#',
        '#^word/comments\.xml$#',
        '#^xl/sharedStrings\.xml$#',
        '#^xl/worksheets/sheet\d+\.xml$#',
        '#^xl/comments\d+\.xml$#',
    ];

    private const PLACEHOLDER_PATTERN = '/\{\{\s*([A-Za-z0-9_.]+)\s*\}\}/';

    /** Абзац DOCX — группа узлов, между которыми может рваться плейсхолдер. */
    private const DOCX_GROUP = '#<w:p(?:\s[^>]*)?>.*?</w:p>#s';

    private const DOCX_TEXT_NODE = '#<w:t(?:\s[^>]*)?>(.*?)</w:t>#s';

    /** Строка shared-строки XLSX и inline-строка — те же «группы». */
    private const XLSX_GROUPS = ['#<si(?:\s[^>]*)?>.*?</si>#s', '#<is(?:\s[^>]*)?>.*?</is>#s'];

    private const XLSX_TEXT_NODE = '#<t(?:\s[^>]*)?>(.*?)</t>#s';

    /** Подходит ли часть архива под правила подстановки. */
    public function isTextPart(string $partName): bool
    {
        foreach (self::TEXT_PART_PATTERNS as $pattern) {
            if (preg_match($pattern, $partName) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Подставляет значения во все текстовые узлы XML-части.
     *
     * @param array<string, string> $values
     */
    public function replaceInPart(string $xml, array $values): string
    {
        if (!str_contains($xml, '{{')) {
            return $xml;
        }

        $replaced = $this->replaceInGroups($xml, self::DOCX_GROUP, self::DOCX_TEXT_NODE, $values);

        foreach (self::XLSX_GROUPS as $groupPattern) {
            $replaced = $this->replaceInGroups($replaced, $groupPattern, self::XLSX_TEXT_NODE, $values);
        }

        return $replaced;
    }

    /**
     * Ключи плейсхолдеров, найденных в XML-части — сверяются с каталогом, чтобы
     * при загрузке шаблона показать пользователю неизвестные плейсхолдеры.
     *
     * @return list<string>
     */
    public function extractKeys(string $xml): array
    {
        if (!str_contains($xml, '{{')) {
            return [];
        }

        $keys = [];

        foreach ($this->patternsByKind() as [$groupPattern, $nodePattern]) {
            foreach ($this->findGroups($xml, $groupPattern) as $group) {
                $nodes = $this->nodes($group, $nodePattern);

                if ($nodes === []) {
                    continue;
                }

                [, $positionToNode] = $this->joinNodes($nodes);

                if (preg_match_all(self::PLACEHOLDER_PATTERN, $this->joinText($nodes), $matches) > 0) {
                    foreach ($matches[1] as $key) {
                        $keys[$key] = true;
                    }
                }
            }
        }

        return array_keys($keys);
    }

    /**
     * @param non-empty-string $groupPattern
     * @param non-empty-string $nodePattern
     * @param array<string, string> $values
     */
    private function replaceInGroups(string $xml, string $groupPattern, string $nodePattern, array $values): string
    {
        if (preg_match_all($groupPattern, $xml) === 0) {
            return $xml;
        }

        $replaced = preg_replace_callback(
            $groupPattern,
            fn(array $match): string => $this->replaceInGroup($match[0], $nodePattern, $values),
            $xml,
        );

        return $replaced ?? $xml;
    }

    /**
     * @param non-empty-string $nodePattern
     * @param array<string, string> $values
     */
    private function replaceInGroup(string $group, string $nodePattern, array $values): string
    {
        $nodes = $this->nodes($group, $nodePattern);

        if ($nodes === []) {
            return $group;
        }

        $replacements = $this->substitute($nodes, $values);

        if ($replacements === null) {
            return $group;
        }

        return $this->rebuild($group, $nodes, $replacements);
    }

    /**
     * Подстановка в склеенный текст группы.
     *
     * @param list<TextNode> $nodes
     * @param array<string, string> $values
     * @return array{text: string, owners: list<int>}|null null — плейсхолдеров нет
     */
    private function substitute(array $nodes, array $values): ?array
    {
        [$joined, $positionToNode] = $this->joinNodes($nodes);

        if (
            preg_match_all(
                self::PLACEHOLDER_PATTERN,
                $joined,
                $matches,
                PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
            ) === 0
        ) {
            return null;
        }

        $text = '';
        $owners = [];
        $cursor = 0;

        foreach ($matches as $match) {
            $token = $match[0][0];
            $start = $match[0][1];

            $text .= substr($joined, $cursor, $start - $cursor);
            $this->copyOwners($owners, $positionToNode, $cursor, $start - $cursor);

            // Символы значения наследуют узел, в котором начинался плейсхолдер.
            $value = $values[$match[1][0]] ?? '';
            $text .= $value;
            $owner = $positionToNode[$start] ?? 0;
            for ($i = 0, $length = strlen($value); $i < $length; ++$i) {
                $owners[] = $owner;
            }

            $cursor = $start + strlen($token);
        }

        $tailLength = strlen($joined) - $cursor;
        $text .= substr($joined, $cursor);
        $this->copyOwners($owners, $positionToNode, $cursor, $tailLength);

        return ['text' => $text, 'owners' => $owners];
    }

    /**
     * @param list<int> $owners
     * @param list<int> $positionToNode
     * @param-out list<int> $owners
     */
    private function copyOwners(array &$owners, array $positionToNode, int $from, int $length): void
    {
        for ($i = 0; $i < $length; ++$i) {
            $position = $from + $i;
            $owners[] = $position >= 0 ? ($positionToNode[$position] ?? 0) : 0;
        }
    }

    /**
     * Склейка узлов группы + карта «позиция в склейке → индекс узла».
     *
     * @param list<TextNode> $nodes
     * @return array{0: string, 1: list<int>}
     */
    private function joinNodes(array $nodes): array
    {
        $joined = '';
        $positionToNode = [];

        foreach ($nodes as $index => $node) {
            $text = $node['text'];

            for ($i = 0, $length = strlen($text); $i < $length; ++$i) {
                $positionToNode[] = $index;
            }

            $joined .= $text;
        }

        return [$joined, $positionToNode];
    }

    /**
     * Сборка группы обратно: каждому узлу достаются символы с его индексом.
     *
     * @param list<TextNode> $nodes
     * @param array{text: string, owners: list<int>} $replacements
     */
    private function rebuild(string $group, array $nodes, array $replacements): string
    {
        $nodeCount = count($nodes);
        /** @var list<string> $perNode */
        $perNode = array_fill(0, $nodeCount, '');

        foreach ($replacements['owners'] as $position => $owner) {
            if ($owner < $nodeCount) {
                $perNode[$owner] .= $replacements['text'][$position];
            }
        }

        $result = '';
        $cursor = 0;

        foreach ($nodes as $index => $node) {
            $result .= substr($group, $cursor, $node['offset'] - $cursor);
            $result .= $node['prefix'] . self::encode($perNode[$index]) . $node['suffix'];
            $cursor = $node['offset'] + $node['length'];
        }

        return $result . substr($group, $cursor);
    }

    /**
     * @param list<TextNode> $nodes
     */
    private function joinText(array $nodes): string
    {
        $joined = '';

        foreach ($nodes as $node) {
            $joined .= $node['text'];
        }

        return $joined;
    }

    /**
     * @param non-empty-string $nodePattern
     * @return list<TextNode>
     */
    private function nodes(string $group, string $nodePattern): array
    {
        if (preg_match_all($nodePattern, $group, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === 0) {
            return [];
        }

        $nodes = [];

        foreach ($matches as $match) {
            $whole = $match[0][0];
            $wholeOffset = $match[0][1];
            $inner = $match[1] ?? null;

            if (!is_array($inner)) {
                continue;
            }

            $innerText = $inner[0];
            $innerOffset = $inner[1];
            $prefixLength = $innerOffset - $wholeOffset;

            $nodes[] = [
                'offset' => $wholeOffset,
                'length' => strlen($whole),
                'text' => html_entity_decode($innerText, ENT_QUOTES | ENT_XML1, 'UTF-8'),
                'prefix' => substr($whole, 0, $prefixLength),
                'suffix' => substr($whole, $prefixLength + strlen($innerText)),
            ];
        }

        return $nodes;
    }

    /**
     * @param non-empty-string $groupPattern
     * @return list<string>
     */
    private function findGroups(string $xml, string $groupPattern): array
    {
        if (preg_match_all($groupPattern, $xml, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return [];
        }

        $groups = [];

        foreach ($matches[0] as $group) {
            $groups[] = $group[0];
        }

        return $groups;
    }

    /**
     * Пары «группа узлов → текстовый узел» для DOCX и XLSX.
     *
     * @return list<array{0: non-empty-string, 1: non-empty-string}>
     */
    private function patternsByKind(): array
    {
        $patterns = [[self::DOCX_GROUP, self::DOCX_TEXT_NODE]];

        foreach (self::XLSX_GROUPS as $groupPattern) {
            $patterns[] = [$groupPattern, self::XLSX_TEXT_NODE];
        }

        return $patterns;
    }

    /** Кодирование текста узла для XML — ровно один раз за подстановку. */
    private static function encode(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
