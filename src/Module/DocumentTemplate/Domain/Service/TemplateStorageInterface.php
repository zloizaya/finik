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

namespace App\Module\DocumentTemplate\Domain\Service;

/**
 * Хранилище файлов шаблонов. Реализация по умолчанию — локальная ФС
 * (`/data/document-templates`), контракт позволяет заменить её на S3.
 * Пути `builtin://…` указывают на поставляемые с приложением ресурсы
 * (`Resources/defaults`) и доступны только для чтения/существования.
 *
 * Намеренно не переиспользуется `Attachment\Domain\Service\StorageInterface`:
 * шаблоны и вложения — разные данные с разным жизненным циклом, а модули в
 * этом проекте не зависят друг от друга напрямую (общается только контракт).
 * Все пути относительные — их формирует сервис шаблонов.
 */
interface TemplateStorageInterface
{
    public function write(string $relativePath, string $contents): void;

    public function read(string $relativePath): string;

    public function delete(string $relativePath): void;

    public function exists(string $relativePath): bool;
}