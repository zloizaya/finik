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

namespace App\Module\Job\OneC\Domain\ValueObject;

use App\Module\Job\OneC\Domain\Exception\OneCInvalidDocumentException;

/**
 * Разобранный элемент справочника из CommerceML: плоские «теги → значения»
 * плюс «строковые» дочерние элементы (для ставок и флагов «Да/Нет»).
 */
final readonly class OneCItem
{
    /**
     * @param array<string, string> $values Прямые дочерние элементы (тег → текст)
     * @param array<string, string> $children Вложенные элементы одного уровня
     */
    public function __construct(
        public string $type,
        public string $id,
        public array $values,
        public array $children,
    ) {
    }

    public function value(string $tag): ?string
    {
        $value = $this->values[$tag] ?? null;
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }

    public function requiredValue(string $tag): string
    {
        $value = $this->value($tag);
        if ($value === null) {
            throw OneCInvalidDocumentException::malformed("element '{$tag}' is empty");
        }

        return $value;
    }

    public function intValue(string $tag): ?int
    {
        $value = $this->value($tag);
        if ($value === null || !is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    public function boolValue(string $tag): ?bool
    {
        $value = $this->child($tag);
        if ($value === null) {
            return null;
        }

        return match (mb_strtolower($value)) {
            'да', 'true', '1' => true,
            'нет', 'false', '0' => false,
            default => null,
        };
    }

    /**
     * Значение дочернего элемента: сначала вложенный (`<Покупатель>…</Покупатель>`
     * с собственными тегами), затем плоский — в CommerceML оба варианта
     * встречаются.
     */
    public function child(string $tag): ?string
    {
        $value = $this->children[$tag] ?? $this->values[$tag] ?? null;
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
