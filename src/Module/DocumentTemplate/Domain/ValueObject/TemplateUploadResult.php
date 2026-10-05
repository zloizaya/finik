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

use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;

/**
 * Результат загрузки или замены файла шаблона.
 *
 * Предупреждения отдаются вместе с карточкой, чтобы API возвращал их в том же
 * ответе: пользователь сразу видит опечатки в плейсхолдерах, не открывая файл.
 */
final readonly class TemplateUploadResult
{
    /**
     * @param list<string> $unknownPlaceholders ключи из файла, которых нет в каталоге типа
     */
    public function __construct(
        public DocumentTemplate $template,
        public array $unknownPlaceholders = [],
        /** В файле не нашлось ни одного плейсхолдера — подставлять нечего. */
        public bool $withoutPlaceholders = false,
    ) {
    }
}