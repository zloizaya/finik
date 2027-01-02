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

namespace App\Module\Inventory\Domain\Service;

use App\Module\Inventory\Domain\Entity\StockReceipt;
use App\Module\Inventory\Domain\Entity\StockReceiptItem;
use App\Module\Inventory\Domain\Exception\StockReceiptNotEditableException;
use App\Module\Inventory\Domain\Exception\StockReceiptNotFoundException;
use App\Module\Inventory\Domain\Exception\StockReceiptNumberConflictException;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use InvalidArgumentException;

interface StockReceiptServiceInterface
{
    /**
     * @return PaginatedResult<StockReceipt>
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $warehouseId = null,
        ?DateTimeImmutable $dateFrom = null,
        ?DateTimeImmutable $dateTo = null,
        ?string $q = null,
        ?string $sort = null,
        ?string $order = null,
    ): PaginatedResult;

    /**
     * @return list<StockReceipt>
     */
    public function findAll(
        ?string $status = null,
        ?int $warehouseId = null,
        ?DateTimeImmutable $dateFrom = null,
        ?DateTimeImmutable $dateTo = null,
        ?string $q = null,
        ?string $sort = null,
        ?string $order = null,
    ): array;

    public function findById(int $id): ?StockReceipt;

    /**
     * @throws StockReceiptNotFoundException
     */
    public function findOrFail(int $id): StockReceipt;

    /**
     * @return list<StockReceiptItem>
     */
    public function findItems(int $receiptId): array;

    /**
     * @param array<string, mixed> $data
     * @throws StockReceiptNumberConflictException
     * @throws ProductNotFoundException
     * @throws WarehouseNotFoundException
     * @throws \App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException
     * @throws \App\Module\DocumentNumbering\Domain\Exception\DocumentNumberingException
     * @throws InvalidArgumentException
     */
    public function createDraft(array $data, int $actorId): StockReceipt;

    /**
     * @param array<string, mixed> $data
     * @throws StockReceiptNotFoundException
     * @throws StockReceiptNotEditableException
     * @throws StockReceiptNumberConflictException
     * @throws ProductNotFoundException
     * @throws WarehouseNotFoundException
     * @throws \App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException
     * @throws \App\Module\DocumentNumbering\Domain\Exception\DocumentNumberingException
     * @throws InvalidArgumentException
     */
    public function updateDraft(int $id, array $data): StockReceipt;

    /**
     * @throws StockReceiptNotFoundException
     * @throws StockReceiptNotEditableException
     */
    public function deleteDraft(int $id): void;

    /**
     * Проведение приёмки. Повторное проведение идемпотентно возвращает документ.
     *
     * @throws StockReceiptNotFoundException
     * @throws ProductNotFoundException
     * @throws WarehouseNotFoundException
     * @throws \App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException
     * @throws InvalidArgumentException
     */
    public function post(int $id, int $actorId): StockReceipt;

    /**
     * Следующий номер приёмки без изменения счётчика.
     *
     * @throws \App\Module\DocumentNumbering\Domain\Exception\DocumentNumberingException
     */
    public function previewNextNumber(?DateTimeImmutable $date = null): string;
}
