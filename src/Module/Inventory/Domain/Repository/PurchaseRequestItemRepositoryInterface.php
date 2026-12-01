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

namespace App\Module\Inventory\Domain\Repository;

use App\Module\Inventory\Domain\Entity\PurchaseRequestItem;

interface PurchaseRequestItemRepositoryInterface
{
    public function findById(int $id): ?PurchaseRequestItem;

    /**
     * Блокирует позиции в порядке id ASC — это сериализует параллельные
     * формирования партий и защищает от over-procurement. Вызывать внутри
     * транзакции.
     *
     * @param list<int> $ids
     * @return list<PurchaseRequestItem>
     */
    public function findByIdsForUpdate(array $ids): array;

    /**
     * @return list<PurchaseRequestItem>
     */
    public function findByRequest(int $purchaseRequestId): array;

    public function save(PurchaseRequestItem $item): void;

    /**
     * @param iterable<PurchaseRequestItem> $items
     */
    public function saveAll(iterable $items): void;

    public function deleteByRequest(int $purchaseRequestId): void;
}
