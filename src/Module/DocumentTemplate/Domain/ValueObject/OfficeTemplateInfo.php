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

use function count;

/**
 * Результат проверки загруженного файла шаблона.
 *
 * Отсутствие плейсхолдеров — не ошибка: пользователь мог залить основу формы,
 * но API предупредит об этом, чтобы человек понял, что подставляться нечего.
 */
final readonly class OfficeTemplateInfo
{
    /**
     * @param string $mimeType MIME-тип, определённый по содержимому пакета
     * @param list<string> $keys уникальные ключи плейсхолдеров из текстовых частей
     * @param int $inspectedParts сколько текстовых частей пакета просмотрено
     */
    public function __construct(
        public string $mimeType,
        public array $keys = [],
        public int $inspectedParts = 0,
    ) {
    }

    /** Сколько уникальных плейсхолдеров нашли в теле, колонтитулах и листах. */
    public function placeholderCount(): int
    {
        return count($this->keys);
    }

    /** Плейсхолдеров нет вовсе — подставлять в такой шаблон нечего. */
    public function withoutPlaceholders(): bool
    {
        return $this->keys === [];
    }
}