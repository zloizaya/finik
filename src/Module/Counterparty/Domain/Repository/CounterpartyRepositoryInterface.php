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

interface CounterpartyRepositoryInterface
{
    public function findById(int $id): ?Counterparty;

    public function findWithDeleted(int $id): ?Counterparty;

    public function findByExternalId(?string $externalId): ?Counterparty;

    public function findByInn(?string $inn): ?Counterparty;

    public function findByName(?string $name): ?Counterparty;

    public function findByCompositeKey(?string $inn, ?string $accountNumber): ?Counterparty;

    public function save(Counterparty $counterparty): void;

    public function delete(Counterparty $counterparty): void;

    public function restore(Counterparty $counterparty): void;

    /**
     * Поиск по наименованию/ИНН/номеру счёта с пагинацией.
     * Роль: 'customer' — только покупатели, 'supplier' — только поставщики.
     * $includeDeleted — при true включать мягко удалённые.
     *
     * @return list<Counterparty>
     */
    public function search(string $query, int $limit, int $offset, ?string $role = null, bool $includeDeleted = false): array;

    /**
     * Идемпотентный поиск по реквизитам операции: сначала ИНН, затем точное имя.
     */
    public function resolveForOperation(?string $inn, ?string $name): ?Counterparty;

    public function deleteAll(): void;
}
