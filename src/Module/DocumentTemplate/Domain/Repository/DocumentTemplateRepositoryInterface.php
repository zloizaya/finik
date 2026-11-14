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

namespace App\Module\DocumentTemplate\Domain\Repository;

use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface DocumentTemplateRepositoryInterface
{
    public function findById(int $id): ?DocumentTemplate;

    /** Активный шаблон типа документа — тот, что подставляется при генерации PDF. */
    public function findActiveByType(string $documentType): ?DocumentTemplate;

    /**
     * @return list<DocumentTemplate>
     */
    public function findByType(string $documentType): array;

    /**
     * @return PaginatedResult<DocumentTemplate>
     */
    public function findPage(
        PaginationParams $params,
        ?string $documentType = null,
        ?bool $isActive = null,
    ): PaginatedResult;

    /** @return list<DocumentTemplate> */
    public function findAll();

    /**
     * Снимает активность со всех шаблонов типа, кроме `$exceptId` (исключение —
     * шаблон, который сейчас включается). Гарантирует «активен ровно один на тип».
     *
     * @return list<DocumentTemplate> изменённые шаблоны (для сохранения)
     */
    public function deactivateOthers(string $documentType, ?int $exceptId = null): array;

    public function save(DocumentTemplate $template): void;

    public function delete(DocumentTemplate $template): void;
}