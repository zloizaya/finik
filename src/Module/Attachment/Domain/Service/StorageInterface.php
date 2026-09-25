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

namespace App\Module\Attachment\Domain\Service;

/**
 * Хранилище файлов вложений. Реализация по умолчанию — локальная ФС
 * (`runtime/attachments/`), контракт позволяет заменить её на S3 без изменения сервисов.
 *
 * Все пути относительные (без ведущего `/` и без `..`) — их формирует сервис вложений.
 */
interface StorageInterface
{
    public function write(string $relativePath, string $contents): void;

    /**
     * @throws \App\Module\Attachment\Domain\Exception\AttachmentFileMissingException
     */
    public function read(string $relativePath): string;

    public function delete(string $relativePath): void;

    public function exists(string $relativePath): bool;

    /** Абсолютный путь файла (для потоковой отдачи и диагностики). */
    public function absolutePath(string $relativePath): string;
}
