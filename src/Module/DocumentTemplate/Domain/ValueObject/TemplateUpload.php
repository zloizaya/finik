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

use App\Module\DocumentTemplate\Domain\Enum\DocumentType;

/**
 * Загружаемый файл шаблона — входные данные сценариев загрузки и замены файла.
 *
 * `contents` держится в памяти: шаблоны маленькие (лимит 10 МБ), а рендер уже
 * работает со строкой. Тип файла намеренно не задан — он определяется по
 * содержимому в инспекторе.
 */
final readonly class TemplateUpload
{
    public function __construct(
        /** Название шаблона в интерфейсе. */
        public string $name,
        /** Тип документа, к которому относится шаблон. */
        public DocumentType $documentType,
        /** Имя файла, заданное пользователем, — для отображения и заголовка ответа. */
        public string $fileName,
        /** Бинарное содержимое файла. */
        public string $contents,
        /** Идентификатор пользователя, загрузившего шаблон (строка — как в RBAC). */
        public string $uploadedBy,
        /** Сразу включить шаблон (снимет активность с остальных шаблонов типа). */
        public bool $isActive = false,
    ) {
    }

    public function size(): int
    {
        return strlen($this->contents);
    }
}