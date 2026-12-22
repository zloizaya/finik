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

use App\Module\Inventory\Domain\Entity\StockMovement;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface StockMovementRepositoryInterface
{
    public function findById(int $id): ?StockMovement;

    /**
     * @return list<StockMovement>
     */
    public function findByDeal(int $dealId): array;

    /**
     * Захватывает блокировку на пару «товар + склад» через `SELECT ... FOR UPDATE`
     * по последнему движению пары. Два параллельных создания/правки/удаления
     * одного остатка сериализуются. Если движений нет — блокировать нечего,
     * метод — no-op. Вызывать внутри DB-транзакции.
     */
    public function lockPair(int $productId, int $warehouseId): void;

    /**
     * @return list<StockMovement>
     */
    public function findAll(): array;

    /**
     * @return PaginatedResult<StockMovement>
     */
    public function findPage(
        PaginationParams $params,
        ?int $productId = null,
        ?int $warehouseId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult;

    /**
     * Остаток товара на складе (сумма знаковых количеств движений на дату).
     *
     * @param int|null $excludeMovementId исключить движение из расчёта — нужно
     *        для проверки целостности остатка при правке и удалении: считаем
     *        остаток «без себя» и сравниваем с новым значением движения.
     */
    public function findQuantity(
        int $productId,
        int $warehouseId,
        ?DateTimeImmutable $asOf = null,
        ?int $excludeMovementId = null,
    ): int;

    /**
     * Остатки по парам «товар + склад»: одна и та же номенклатура на разных
     * складах — разные остатки.
     *
     * @return list<array{productId: int, warehouseId: int, quantity: int}>
     */
    public function findQuantityPairs(?int $warehouseId = null, ?DateTimeImmutable $asOf = null): array;

    /**
     * Движения по товару в хронологическом порядке (для оценки запасов).
     *
     * @return list<StockMovement>
     */
    public function findForValuation(?int $warehouseId = null, ?DateTimeImmutable $asOf = null): array;

    /**
     * Знаковые количества движений по паре «товар + склад» в хронологическом
     * порядке. Нужны для проверки целостности остатка при правке и удалении:
     * остаток не должен уходить в минус ни на одну дату, а не только на дату
     * самого движения.
     *
     * @return list<array{id: int, date: string, signedQuantity: int}>
     */
    public function findSignedQuantities(int $productId, int $warehouseId): array;

    public function hasAny(?int $productId = null, ?int $warehouseId = null): bool;

    public function save(StockMovement $movement): void;

    public function delete(StockMovement $movement): void;

    /** Жёсткое удаление всех движений (техническая подчистка БД). */
    public function deleteAll(): void;
}
