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

namespace App\Module\Counterparty\Domain\Service;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface CounterpartyServiceInterface
{
    public function create(
        string $name,
        ?string $inn = null,
        ?string $kpp = null,
        ?string $ogrn = null,
        ?string $accountNumber = null,
        ?string $bankName = null,
        ?string $bik = null,
        ?string $correspondentAccount = null,
        bool $isCustomer = false,
        bool $isSupplier = false,
        ?int $creditLimit = null,
        ?int $paymentTermDays = null,
        ?string $notes = null,
        ?int $legalEntityId = null,
        ?string $email = null,
        ?string $phone = null,
        ?int $responsibleUserId = null,
        bool $isAvailableForAll = true,
        ?array $customFields = null,
        ?string $okved = null,
        ?string $legalAddress = null,
        ?string $actualAddress = null,
        ?string $directorName = null,
        ?string $externalId = null,
        ?string $status = null,
        ?string $directorStatus = null,
        ?string $directorBasis = null,
    ): Counterparty;

    /**
     * Роль фильтра: 'customer' | 'supplier' | null (все).
     *
     * @return list<Counterparty>
     */
    /**
     * @param PaginationParams $params
     * @param string $search подстрока поиска (пустая строка — без фильтра)
     * @param string|null $role customer|supplier|null
     * @param bool $includeDeleted
     * @return PaginatedResult<Counterparty>
     */
    public function searchPage(
        PaginationParams $params,
        string $search,
        ?string $role = null,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
    ): PaginatedResult;

    public function findById(int $id): ?Counterparty;

    /**
     * Частичное обновление контрагента. Переданные null-значения очищают поле;
     * отсутствующие в $fields ключи не изменяются.
     *
     * @param array<string, mixed> $fields
     */
    public function update(int $id, array $fields): Counterparty;

    /**
     * Точечно устанавливает пользовательское поле контрагента.
     *
     * Используется CRM Automation (`set_field`): валидирует тип/опции/
     * reference/активность в общем сервисе и публикует `counterparty.updated`
     * с before/after-снимками, включающими `custom.<code>`.
     */
    public function setCustomField(int $id, string $code, mixed $value, ?int $actorId = null): Counterparty;

    /**
     * Мягкое удаление контрагента.
     */
    public function delete(int $id): void;

    /**
     * Восстанавливает мягко удалённого контрагента.
     */
    public function restore(int $id): void;
}