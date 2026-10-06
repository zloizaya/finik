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

namespace App\Module\Attachment\Domain\Repository;

use App\Module\Attachment\Domain\Entity\Attachment;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface AttachmentRepositoryInterface
{
    public function findById(int $id): ?Attachment;

    /**
     * Постраничный срез вложений (новые сверху) с фильтрами по привязке.
     *
     * @return PaginatedResult<Attachment>
     */
    public function findPage(
        PaginationParams $params,
        ?string $entityType = null,
        ?string $entityId = null,
    ): PaginatedResult;

    public function save(Attachment $attachment): void;

    public function delete(Attachment $attachment): void;

    /**
     * Вложения конкретного владельца (для каскадного удаления/выгрузки).
     *
     * @return list<Attachment>
     */
    public function findByEntity(string $entityType, string $entityId): array;
}
