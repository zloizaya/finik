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

namespace App\Module\LegalEntity\Domain\Repository;

use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface LegalEntityRepositoryInterface
{
    public function findById(int $id): ?LegalEntity;

    public function findByName(string $name): ?LegalEntity;

    public function findByInn(string $inn): ?LegalEntity;

    /**
     * Все юрлица, стабильный порядок по id.
     *
     * @return list<LegalEntity>
     */
    public function findAll(): array;

    /**
     * Только заданные id, стабильный порядок по id.
     *
     * @param list<int> $ids
     * @return list<LegalEntity>
     */
    public function findByIds(array $ids): array;

    /**
     * Постраничный список (порядок id DESC).
     *
     * @param string|null $status 'active'|'inactive'
     * @param list<int>|null $allowedIds null = без ограничения, [] = ни одного
     * @return PaginatedResult<LegalEntity>
     */
    public function findPage(PaginationParams $params, ?string $status = null, ?array $allowedIds = null, ?string $search = null): PaginatedResult;

    public function save(LegalEntity $legalEntity): void;

    public function delete(LegalEntity $legalEntity): void;
}
