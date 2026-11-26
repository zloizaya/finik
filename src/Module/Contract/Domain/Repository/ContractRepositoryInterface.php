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

namespace App\Module\Contract\Domain\Repository;

use App\Module\Contract\Domain\Entity\Contract;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface ContractRepositoryInterface
{
    public function findById(int $id): ?Contract;

    public function findWithDeleted(int $id): ?Contract;

    /**
     * @return list<Contract>
     */
    public function findByCounterparty(int $counterpartyId): array;

    /**
     * Договоры со статусом active или expired (не terminated/draft),
     * действующие на указанную дату.
     *
     * @return list<Contract>
     */
    public function findActive(?\DateTimeImmutable $asOf = null): array;

    /**
     * Договоры, срок действия которых истечёт в ближайшие $days дней.
     *
     * @return list<Contract>
     */
    public function findExpiring(int $days): array;

    /**
     * @return list<Contract>
     */
    public function findAll(?int $counterpartyId = null, ?string $status = null, ?int $expiringDays = null, bool $includeDeleted = false, ?int $departmentId = null): array;

    /**
     * Постраничный срез списка договоров с теми же фильтрами, что и findAll().
     *
     * @param PaginationParams $params
     * @param list<int>|null $allowedProjectIds null = без ограничения
     * @return PaginatedResult<Contract>
     */
    public function findPage(
        PaginationParams $params,
        ?int $counterpartyId = null,
        ?string $status = null,
        ?int $expiringDays = null,
        bool $includeDeleted = false,
        ?array $legalEntityFilter = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
    ): PaginatedResult;

    /** Проверка уникальности номера в рамках получателя (исключая $exceptId). */
    public function existsNumber(
        ?int $counterpartyId,
        ?int $contactId,
        string $number,
        ?int $exceptId = null,
    ): bool;

    public function save(Contract $contract): void;

    /** Мягкое удаление договора. */
    public function delete(Contract $contract): void;

    /** Восстановление мягко удалённого договора. */
    public function restore(Contract $contract): void;
}