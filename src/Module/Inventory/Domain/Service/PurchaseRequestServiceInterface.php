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

use App\Module\Inventory\Domain\Entity\PurchaseRequest;
use App\Module\Inventory\Domain\Entity\PurchaseRequestApproval;
use App\Module\Inventory\Domain\Entity\PurchaseRequestItem;
use App\Module\Inventory\Domain\Exception\PurchaseRequestApprovalException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestForbiddenException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestInvalidTransitionException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestSelfApprovalException;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface PurchaseRequestServiceInterface
{
    /**
     * @param list<array{
     *     productId: int,
     *     quantity: int,
     *     unit: ?string,
     *     estimatedUnitPrice: ?int,
     *     vatRate: ?int,
     *     vatRateProvided?: bool,
     *     note: ?string
     * }> $items estimatedUnitPrice=null — взять себестоимость товара;
     *        vatRate без vatRateProvided=true — взять ставку товара,
     *        явный vatRate=null — без НДС
     * @throws \App\Module\Inventory\Domain\Exception\ProductNotFoundException товар не найден (404)
     * @throws \InvalidArgumentException некорректные значения (422)
     */
    public function create(
        int $requestedByUserId,
        string $priority,
        ?string $justification,
        ?int $departmentId,
        ?int $projectId,
        string $currency,
        array $items,
    ): PurchaseRequest;

    /**
     * Обновляет шапку и/или позиции заявки. Разрешено автору или admin,
     * только в статусе `new` и пока ни один шаг согласования не решён.
     *
     * @param list<array{
     *     productId: int,
     *     quantity: int,
     *     unit: ?string,
     *     estimatedUnitPrice: ?int,
     *     vatRate: ?int,
     *     vatRateProvided?: bool,
     *     note: ?string
     * }>|null $items null — оставить текущие позиции
     * @throws PurchaseRequestNotFoundException заявка не найдена (404)
     * @throws PurchaseRequestForbiddenException автор/ admin (403)
     * @throws PurchaseRequestInvalidTransitionException статус/решения (409)
     * @throws \App\Module\Inventory\Domain\Exception\ProductNotFoundException товар не найден (404)
     * @throws \InvalidArgumentException некорректные значения (422)
     */
    public function update(
        int $id,
        int $actorUserId,
        bool $isAdmin,
        string $priority,
        ?string $justification,
        ?int $departmentId,
        ?int $projectId,
        string $currency,
        ?array $items = null,
    ): PurchaseRequest;

    /**
     * Удаляет заявку автора или admin, только в статусе `new` без решений
     * и без закупленных позиций.
     *
     * @throws PurchaseRequestNotFoundException заявка не найдена (404)
     * @throws PurchaseRequestForbiddenException автор/ admin (403)
     * @throws PurchaseRequestInvalidTransitionException статус/решения/закупка (409)
     */
    public function delete(int $id, int $actorUserId, bool $isAdmin): void;

    /**
     * @return PaginatedResult<PurchaseRequest>
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?bool $mine = null,
        int $currentUserId = 0,
        ?string $search = null,
    ): PaginatedResult;

    /**
     * @return PaginatedResult<PurchaseRequest>
     */
    public function findApprovalQueue(PaginationParams $params, int $currentUserId): PaginatedResult;

    public function findById(int $id): ?PurchaseRequest;

    /**
     * @return list<PurchaseRequestItem>
     */
    public function findItems(int $id): array;

    /**
     * @return list<PurchaseRequestApproval>
     */
    public function findApprovals(int $id): array;

    /**
     * @throws PurchaseRequestNotFoundException заявка не найдена (404)
     * @throws PurchaseRequestSelfApprovalException self-approval (409)
     * @throws PurchaseRequestApprovalException строка уже решена / нет строки (409)
     * @throws PurchaseRequestInvalidTransitionException неверный статус (409)
     */
    public function approve(int $id, int $decidedByUserId, string $comment = ''): PurchaseRequest;

    /**
     * @throws PurchaseRequestNotFoundException заявка не найдена (404)
     * @throws PurchaseRequestSelfApprovalException self-approval (409)
     * @throws PurchaseRequestApprovalException комментарий пуст / решение уже принято (409/422)
     * @throws PurchaseRequestInvalidTransitionException неверный статус (409)
     */
    public function reject(int $id, int $decidedByUserId, string $comment): PurchaseRequest;

    /**
     * @throws PurchaseRequestNotFoundException заявка не найдена (404)
     * @throws PurchaseRequestInvalidTransitionException неверный статус или уже есть закупки (409)
     */
    public function cancel(int $id, int $cancelledByUserId): PurchaseRequest;
}
