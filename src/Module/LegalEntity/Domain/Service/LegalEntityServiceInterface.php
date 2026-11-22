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

namespace App\Module\LegalEntity\Domain\Service;

use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface LegalEntityServiceInterface
{
    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): LegalEntity;

    public function findById(int $id): ?LegalEntity;

    /**
     * Юрлица по списку id (для подстановки названий в таблицы).
     *
     * @param list<int> $ids
     * @param list<int>|null $allowedIds null = без ограничения, [] = ни одного
     * @return list<LegalEntity>
     */
    public function findByIds(array $ids, ?array $allowedIds = null): array;

    /**
     * @param list<int>|null $allowedIds null = без ограничения, [] = ни одного
     * @return PaginatedResult<LegalEntity>
     */
    public function findPage(PaginationParams $params, ?string $status = null, ?array $allowedIds = null, ?string $search = null): PaginatedResult;

    /**
     * Обновление по карте изменений: ключ присутствует — применить
     * (null очищает nullable-поле), ключа нет — не трогать.
     *
     * @param array<string, mixed> $changes
     */
    public function update(int $id, array $changes): LegalEntity;

    public function delete(int $id): void;

    /**
     * Консолидированный P&L/баланс по юрлицам за период.
     *
     * @param int|list<int>|null $legalEntityId фильтр: конкретное юрлицо,
     *        список (область доступа) или null (все)
     * @return array<string, mixed>
     */
    public function consolidatedReport(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int|array|null $legalEntityId = null,
        ?string $baseCurrency = null,
    ): array;
}
