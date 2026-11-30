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

use App\Module\Inventory\Domain\Entity\PurchaseBatch;
use App\Module\Inventory\Domain\Entity\PurchaseBatchItem;
use App\Module\Inventory\Domain\Entity\PurchaseBatchRequest;
use App\Module\Inventory\Domain\Exception\PurchaseBatchNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestItemNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestNotProcurableException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestOverProcurementException;
use App\Module\Inventory\Domain\ValueObject\PurchaseBatchPdf;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface PurchaseBatchServiceInterface
{
    /**
     * @param list<array{purchaseRequestItemId: int, quantity: int}> $items
     * @throws PurchaseRequestItemNotFoundException позиция заявки не найдена (404)
     * @throws PurchaseRequestNotProcurableException заявка не согласована (409)
     * @throws PurchaseRequestOverProcurementException превышено количество (422)
     * @throws \InvalidArgumentException некорректные значения (422)
     */
    public function create(
        int $buyerId,
        string $kind,
        ?int $warehouseId,
        ?DateTimeImmutable $desiredDate,
        ?int $supplierId,
        ?string $notes,
        array $items,
    ): PurchaseBatch;

    /**
     * @return PaginatedResult<PurchaseBatch>
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $warehouseId = null,
        ?int $supplierId = null,
        ?int $buyerId = null,
        ?string $search = null,
    ): PaginatedResult;

    public function findById(int $id): ?PurchaseBatch;

    /**
     * @return list<PurchaseBatchItem>
     */
    public function findItems(int $id): array;

    /**
     * @return list<PurchaseBatchRequest>
     */
    public function findRequestLinks(int $id): array;

    /**
     * @throws PurchaseBatchNotFoundException партия не найдена (404)
     */
    public function findOrFail(int $id): PurchaseBatch;

    /**
     * Сформировать PDF партии. Статус `draft` переводится в `pdf_generated`;
     * повторная печать статус не меняет. Поставщик не требуется.
     *
     * @throws PurchaseBatchNotFoundException партия не найдена (404)
     */
    public function generatePdf(int $id): PurchaseBatchPdf;

    /**
     * Формирует PDF и отправляет его по email. Получатель — явно указанный
     * адрес или e-mail поставщика. Статус `sent` автоматически не ставится:
     * ручная отметка остаётся отдельным действием.
     *
     * @return string фактический адрес получателя
     * @throws PurchaseBatchNotFoundException партия не найдена (404)
     * @throws \App\Module\Inventory\Domain\Exception\PurchaseBatchEmailException нет/некорректный адрес или ошибка доставки
     */
    public function sendEmail(int $id, ?string $recipient, int $userId): string;

    /**
     * Отметить партию отправленной вручную. Разрешено из `draft` и
     * `pdf_generated`, повторная отметка — конфликт (409).
     *
     * @throws PurchaseBatchNotFoundException партия не найдена (404)
     * @throws \App\Module\Inventory\Domain\Exception\PurchaseRequestInvalidTransitionException недопустимый статус (409)
     */
    public function markSent(int $id, int $userId): PurchaseBatch;
}
