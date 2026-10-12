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

use App\Module\Import\Domain\Entity\ImportSession;
use App\Module\Import\Domain\Exception\ImportSessionNotFoundException;
use App\Module\Import\Domain\ValueObject\ImportMapping;
use App\Module\Import\Domain\ValueObject\ImportPreview;
use App\Module\Import\Domain\ValueObject\ImportResult;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Psr\Http\Message\UploadedFileInterface;

interface ImportServiceInterface
{
    /**
     * Шаг 1 мастера: парсит файл, сохраняет его в хранилище, создаёт
     * сессию со статусом previewed и возвращает колонки + предложенный маппинг.
     *
     * @throws \App\Module\Import\Domain\Exception\ImportFileTooLargeException
     * @throws \App\Module\Import\Domain\Exception\ImportUnsupportedFileException
     * @throws \App\Module\Import\Domain\Exception\ImportUploadFailedException
     */
    public function preview(UploadedFileInterface $file, string $createdBy): ImportPreview;

    /**
     * Шаг 2: читает файл сессии заново, создаёт транзакции по маппингу.
     * Ошибка строки НЕ прерывает импорт (уходит в `errors[]`).
     *
     * @throws ImportSessionNotFoundException
     * @throws \App\Module\Import\Domain\Exception\ImportSessionAlreadyCommittedException
     * @throws \App\Module\Import\Domain\Exception\ImportFileNotFoundException
     * @throws \App\Module\Import\Domain\Exception\ImportInvalidMappingException
     * @throws \App\Module\Import\Domain\Exception\ImportUnsupportedFileException
     * @throws \App\Module\Import\Domain\Exception\ImportWalletNotFoundException
     */
    public function commit(int $sessionId, ImportMapping $mapping, string $userId): ImportResult;

    /** Журнал сессий (постранично, created_at DESC). */
    public function findPage(PaginationParams $params): PaginatedResult;

    /**
     * @throws ImportSessionNotFoundException
     */
    public function find(int $id): ImportSession;

    /**
     * Удаляет сессии старше N дней вместе с файлами (домашка / тестовая уборка).
     * Возвращает число удалённых сессий.
     */
    public function purgeOlderThan(int $days): int;
}
