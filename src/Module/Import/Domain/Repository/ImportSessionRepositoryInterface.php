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

namespace App\Module\Import\Domain\Repository;

use App\Module\Import\Domain\Entity\ImportSession;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface ImportSessionRepositoryInterface
{
    public function findById(int $id): ?ImportSession;

    /**
     * Журнал сессий: created_at DESC, id DESC (стабильный порядок).
     *
     * @return PaginatedResult<ImportSession>
     */
    public function findPage(PaginationParams $params): PaginatedResult;

    /**
     * Сессии старше cutoff — для `import:purge`.
     *
     * @return list<ImportSession>
     */
    public function findOlderThan(DateTimeImmutable $cutoff): array;

    public function save(ImportSession $session): void;

    public function delete(ImportSession $session): void;
}
