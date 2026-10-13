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

namespace App\Module\Import\Domain\Service;

use App\Module\Import\Domain\Exception\ImportFileNotFoundException;

/**
 * Хранилище загруженных файлов импорта (отдельно от Attachment —
 * стейджинг живёт до commit и управляется TTL-командой `import:purge`).
 * Реализация по умолчанию — локальная ФС (`IMPORT_STORAGE_PATH`).
 *
 * Все пути относительные (без ведущего `/` и без `..`) — их формирует сервис.
 */
interface ImportStorageInterface
{
    public function write(string $relativePath, string $contents): void;

    /**
     * @throws ImportFileNotFoundException файла нет (удалён/не записан)
     */
    public function read(string $relativePath): string;

    public function delete(string $relativePath): void;

    public function exists(string $relativePath): bool;
}
