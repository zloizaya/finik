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

namespace App\Module\Contract\Domain\Service;

use App\Module\Contract\Domain\Entity\Contract;
use App\Module\Contract\Domain\Enum\ContractStatus;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface ContractServiceInterface
{
    /**
     * @return list<Contract>
     */
    public function findAll(?int $counterpartyId = null, ?string $status = null, ?int $expiringDays = null, bool $includeDeleted = false, ?int $departmentId = null): array;

    /**
     * @param PaginationParams $params
     * @return PaginatedResult<Contract>
     */
    /**
     * @param list<int>|null $allowedProjectIds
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

    public function findById(int $id): ?Contract;

    /**
     * @return list<Contract>
     */
    public function findByCounterparty(int $counterpartyId): array;

    public function create(
        string $number,
        ?int $counterpartyId,
        DateTimeImmutable $signedAt,
        DateTimeImmutable $validFrom,
        ?DateTimeImmutable $validTo,
        ?int $amount,
        string $currency,
        string $subject,
        ?string $description,
        ?int $projectId = null,
        ?int $legalEntityId = null,
        ?int $departmentId = null,
        ?int $contactId = null,
        ?int $legalEntityRequisiteId = null,
        ?int $counterpartyRequisiteId = null,
    ): Contract;

    public function update(int $id, array $fields): Contract;

    public function activate(int $id): Contract;

    public function terminate(int $id): Contract;

    public function changeStatus(int $id, ContractStatus $status): Contract;

    /** Мягкое удаление договора. */
    public function delete(int $id): void;

    /** Восстановление мягко удалённого договора. */
    public function restore(int $id): void;
}