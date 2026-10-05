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

namespace App\Module\DocumentTemplate\Domain\ValueObject;

/**
 * Описание одного плейсхолдера, доступного в шаблонах документа.
 *
 * Показывается пользователю в настройках (список плейсхолдеров), чтобы он знал,
 * какие значения подставляются в его .docx/.xlsx.
 */
final readonly class PlaceholderDefinition
{
    public function __construct(
        /** Ключ подстановки без обрамляющих `{{ }}`, например `document.number`. */
        public string $key,
        /** Человекочитаемое название — «Номер документа». */
        public string $label,
        /** Пояснение, что именно подставится. */
        public string $description,
        /** Пример значения для типа документа. */
        public string $example = '',
    ) {
    }

    /** @return array{key: string, label: string, description: string, example: string} */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'description' => $this->description,
            'example' => $this->example,
        ];
    }
}