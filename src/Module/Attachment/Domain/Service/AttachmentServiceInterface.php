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

use App\Module\Attachment\Domain\Entity\Attachment;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Psr\Http\Message\UploadedFileInterface;

interface AttachmentServiceInterface
{
    /**
     * Загрузка файла: проверка типа и размера, сохранение в хранилище, запись в БД.
     *
     * @throws \App\Module\Attachment\Domain\Exception\AttachmentUploadFailedException
     * @throws \App\Module\Attachment\Domain\Exception\AttachmentFileTooLargeException
     * @throws \App\Module\Attachment\Domain\Exception\AttachmentUnsupportedTypeException
     * @throws \App\Module\Attachment\Domain\Exception\AttachmentEntityNotFoundException
     */
    public function upload(
        UploadedFileInterface $file,
        string $entityType,
        string $entityId,
        string $uploadedBy,
        ?array $meta = null,
    ): Attachment;

    /**
     * @throws \App\Module\Attachment\Domain\Exception\AttachmentNotFoundException
     */
    public function get(int $id): Attachment;

    /**
     * @return PaginatedResult<Attachment>
     */
    public function findPage(
        PaginationParams $params,
        ?string $entityType = null,
        ?string $entityId = null,
    ): PaginatedResult;

    /**
     * Содержимое файла вложения.
     *
     * @throws \App\Module\Attachment\Domain\Exception\AttachmentFileMissingException
     */
    public function readContents(Attachment $attachment): string;

    /**
     * Обновить метаданные вложения (в т.ч. documentType: receipt|invoice|upd|other).
     *
     * @param array<string, mixed>|null $meta
     * @throws \App\Module\Attachment\Domain\Exception\AttachmentNotFoundException
     * @throws \App\Module\Attachment\Domain\Exception\AttachmentValidationException
     */
    public function updateMeta(int $id, ?array $meta, ?int $actorId = null): Attachment;

    /**
     * Удаление вложения вместе с файлом.
     *
     * @throws \App\Module\Attachment\Domain\Exception\AttachmentNotFoundException
     */
    public function delete(int $id): void;

    /**
     * Удалить все вложения владельца по полиморфной ссылке (каскад при
     * удалении контрагента/счёта/договора/счета-фактуры/операции).
     */
    public function deleteByEntity(string $entityType, string $entityId): void;
}
