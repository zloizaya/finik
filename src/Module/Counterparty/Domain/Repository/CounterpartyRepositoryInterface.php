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

namespace App\Module\Counterparty\Domain\Repository;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface CounterpartyRepositoryInterface
{
    public function findById(int $id): ?Counterparty;

    public function findWithDeleted(int $id): ?Counterparty;

    public function findByExternalId(?string $externalId): ?Counterparty;

    public function findByInn(?string $inn): ?Counterparty;

    public function findByOgrn(?string $ogrn): ?Counterparty;

    /**
     * Кандидаты для дедупликации/слияния: совпадение по ИНН, ОГРН или
     * нормализованному имени. Только активные (не удалённые и не слитые).
     *
     * @return list<Counterparty>
     */
    public function findMergeCandidates(?string $inn, ?string $ogrn, ?string $name): array;

    /**
     * @return list<Counterparty>
     */
    public function findAllActive(): array;

    /**
     * @return list<Counterparty>
     */
    public function findByMergedInto(int $canonicalId): array;

    public function isMerged(int $id): bool;

    public function findByName(?string $name): ?Counterparty;

    public function findByEmail(?string $email): ?Counterparty;

    /**
     * Поиск по телефону с нормализацией: сравниваются последние 10 цифр.
     */
    public function findByPhone(?string $phone): ?Counterparty;

    /**
     * Проверка занятости e-mail (уникален). $exceptId исключает саму запись
     * при обновлении.
     */
    public function existsEmail(string $email, ?int $exceptId = null): bool;

    public function findByCompositeKey(?string $inn, ?string $accountNumber): ?Counterparty;

    public function save(Counterparty $counterparty): void;

    public function delete(Counterparty $counterparty): void;

    public function restore(Counterparty $counterparty): void;

    /**
     * Постраничный поиск по наименованию/ИНН/номеру счёта.
     * Роль: 'customer' — только покупатели, 'supplier' — только поставщики.
     * Пустой $query — без текстового фильтра.
     *
     * @param PaginationParams $params
     * @param bool $includeDeleted при true включать мягко удалённые
     * @return PaginatedResult<Counterparty>
     */
    public function searchPage(
        PaginationParams $params,
        string $query,
        ?string $role = null,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
    ): PaginatedResult;

    /**
     * Идемпотентный поиск по реквизитам: сначала ИНН, затем ОГРН, затем e-mail, затем точное имя.
     */
    public function resolveForOperation(
        ?string $inn,
        ?string $name,
        ?string $email = null,
        ?string $ogrn = null,
    ): ?Counterparty;

    public function deleteAll(): void;
}
