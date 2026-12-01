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

namespace App\Module\Inventory\Application\Service;

use App\Module\Inventory\Domain\Entity\PurchaseRequest;
use App\Module\Inventory\Domain\Entity\PurchaseRequestApproval;
use App\Module\Inventory\Domain\Entity\PurchaseRequestItem;
use App\Module\Inventory\Domain\Enum\PurchaseApprovalStatus;
use App\Module\Inventory\Domain\Enum\PurchasePriority;
use App\Module\Inventory\Domain\Enum\PurchaseRequestStatus;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestApprovalException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestForbiddenException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestInvalidTransitionException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestSelfApprovalException;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseRequestApprovalRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseRequestItemRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseRequestRepositoryInterface;
use App\Module\Inventory\Domain\Service\PurchaseRequestServiceInterface;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function sprintf;

final readonly class PurchaseRequestService implements PurchaseRequestServiceInterface
{
    public function __construct(
        private PurchaseRequestRepositoryInterface $requests,
        private PurchaseRequestItemRepositoryInterface $items,
        private PurchaseRequestApprovalRepositoryInterface $approvals,
        private ProductRepositoryInterface $products,
        private SettingsServiceInterface $settings,
        private DatabaseInterface $database,
    ) {
    }

    public function create(
        int $requestedByUserId,
        string $priority,
        ?string $justification,
        ?int $departmentId,
        ?int $projectId,
        string $currency,
        array $items,
    ): PurchaseRequest {
        if ($items === []) {
            throw new InvalidArgumentException('Purchase request must contain at least one item.');
        }

        return $this->database->transaction(function () use (
            $requestedByUserId,
            $priority,
            $justification,
            $departmentId,
            $projectId,
            $currency,
            $items,
        ): PurchaseRequest {
            $priorityEnum = PurchasePriority::tryFrom($priority);

            if ($priorityEnum === null) {
                throw new InvalidArgumentException('Unsupported purchase request priority: ' . $priority . '.');
            }

            ['resolved' => $resolved, 'total' => $total] = $this->resolveItems($items);

            $request = new PurchaseRequest(
                number: $this->nextNumber(),
                requestedByUserId: $requestedByUserId,
                totalAmount: $total,
                currency: $currency,
                priority: $priorityEnum,
                departmentId: $departmentId,
                projectId: $projectId,
                justification: $justification,
            );
            $this->requests->save($request);

            $requestId = (int) $request->getId();

            foreach ($resolved as $row) {
                $this->items->save(new PurchaseRequestItem(
                    purchaseRequestId: $requestId,
                    productId: $row['productId'],
                    quantity: $row['quantity'],
                    unit: $row['unit'],
                    estimatedUnitPrice: $row['estimatedUnitPrice'],
                    vatRate: $row['vatRate'],
                    note: $row['note'],
                ));
            }

            $this->approvals->saveAll($this->buildApprovals($requestId, $total));

            return $request;
        });
    }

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
    ): PurchaseRequest {
        return $this->database->transaction(function () use (
            $id,
            $actorUserId,
            $isAdmin,
            $priority,
            $justification,
            $departmentId,
            $projectId,
            $currency,
            $items,
        ): PurchaseRequest {
            $request = $this->requests->findByIdForUpdate($id);
            if ($request === null) {
                throw PurchaseRequestNotFoundException::forId($id);
            }

            $approvals = $this->approvals->findByRequestForUpdate($id);
            $this->assertCanChange($request, $actorUserId, $isAdmin, $approvals, edit: true);

            $priorityEnum = PurchasePriority::tryFrom($priority);
            if ($priorityEnum === null) {
                throw new InvalidArgumentException('Unsupported purchase request priority: ' . $priority . '.');
            }

            if ($items !== null) {
                if ($items === []) {
                    throw new InvalidArgumentException('Purchase request must contain at least one item.');
                }

                ['resolved' => $resolved, 'total' => $total] = $this->resolveItems($items);
                $request->updateTotalAmount($total);

                $this->approvals->deleteByRequest($id);
                $this->items->deleteByRequest($id);

                foreach ($resolved as $row) {
                    $this->items->save(new PurchaseRequestItem(
                        purchaseRequestId: $id,
                        productId: $row['productId'],
                        quantity: $row['quantity'],
                        unit: $row['unit'],
                        estimatedUnitPrice: $row['estimatedUnitPrice'],
                        vatRate: $row['vatRate'],
                        note: $row['note'],
                    ));
                }

                $this->approvals->saveAll($this->buildApprovals($id, $total));
            }

            $request->updateHeader($priorityEnum, $justification, $departmentId, $projectId, $currency);
            $this->requests->save($request);

            return $request;
        });
    }

    public function delete(int $id, int $actorUserId, bool $isAdmin): void
    {
        $this->database->transaction(function () use ($id, $actorUserId, $isAdmin): void {
            $request = $this->requests->findByIdForUpdate($id);
            if ($request === null) {
                throw PurchaseRequestNotFoundException::forId($id);
            }

            $approvals = $this->approvals->findByRequestForUpdate($id);
            $this->assertCanChange($request, $actorUserId, $isAdmin, $approvals, edit: false);

            foreach ($this->items->findByRequest($id) as $item) {
                if ($item->getProcuredQuantity() > 0) {
                    throw PurchaseRequestInvalidTransitionException::notDeletable(
                        $request->getStatus()->value,
                    );
                }
            }

            $this->approvals->deleteByRequest($id);
            $this->items->deleteByRequest($id);
            $this->requests->delete($request);
        });
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?bool $mine = null,
        int $currentUserId = 0,
        ?string $search = null,
    ): PaginatedResult {
        /** @var PaginatedResult<PurchaseRequest> $page */
        $page = $this->requests->findPage($params, $status, $mine, $currentUserId, $search);

        return $page;
    }

    public function findApprovalQueue(PaginationParams $params, int $currentUserId): PaginatedResult
    {
        /** @var PaginatedResult<PurchaseRequest> $page */
        $page = $this->requests->findApprovalQueue($params, $currentUserId);

        return $page;
    }

    public function findById(int $id): ?PurchaseRequest
    {
        return $this->requests->findById($id);
    }

    public function findItems(int $id): array
    {
        return $this->items->findByRequest($id);
    }

    public function findApprovals(int $id): array
    {
        return $this->approvals->findByRequest($id);
    }

    public function approve(int $id, int $decidedByUserId, string $comment = ''): PurchaseRequest
    {
        return $this->decide($id, $decidedByUserId, $comment, approve: true);
    }

    public function reject(int $id, int $decidedByUserId, string $comment): PurchaseRequest
    {
        return $this->decide($id, $decidedByUserId, $comment, approve: false);
    }

    public function cancel(int $id, int $cancelledByUserId): PurchaseRequest
    {
        if ($cancelledByUserId < 1) {
            throw new InvalidArgumentException('Cancelling user id must be positive.');
        }

        return $this->database->transaction(function () use ($id): PurchaseRequest {
            $request = $this->requests->findByIdForUpdate($id);
            if ($request === null) {
                throw PurchaseRequestNotFoundException::forId($id);
            }

            if (
                $request->getStatus() === PurchaseRequestStatus::CANCELLED
                || $request->getStatus() === PurchaseRequestStatus::CLOSED
                || $request->getStatus() === PurchaseRequestStatus::REJECTED
            ) {
                throw PurchaseRequestInvalidTransitionException::fromState(
                    $request->getStatus()->value,
                    PurchaseRequestStatus::CANCELLED->value,
                );
            }

            foreach ($this->items->findByRequest($id) as $item) {
                if ($item->getProcuredQuantity() > 0) {
                    throw PurchaseRequestInvalidTransitionException::cancelWithProcuredItems();
                }
            }

            $request->cancel();
            $this->requests->save($request);

            foreach ($this->approvals->findByRequestForUpdate($id) as $approval) {
                if ($approval->getStatus() !== PurchaseApprovalStatus::PENDING) {
                    continue;
                }
                $approval->cancel();
                $this->approvals->saveAll([$approval]);
            }

            return $request;
        });
    }

    private function decide(
        int $id,
        int $decidedByUserId,
        string $comment,
        bool $approve,
    ): PurchaseRequest {
        return $this->database->transaction(function () use ($id, $decidedByUserId, $comment, $approve): PurchaseRequest {
            $request = $this->requests->findByIdForUpdate($id);
            if ($request === null) {
                throw PurchaseRequestNotFoundException::forId($id);
            }

            if ($request->getStatus() !== PurchaseRequestStatus::NEW) {
                throw PurchaseRequestInvalidTransitionException::fromState(
                    $request->getStatus()->value,
                    $approve
                        ? PurchaseRequestStatus::APPROVED->value
                        : PurchaseRequestStatus::REJECTED->value,
                );
            }

            if ($request->getRequestedByUserId() === $decidedByUserId) {
                throw PurchaseRequestSelfApprovalException::create();
            }

            $approvals = $this->approvals->findByRequestForUpdate($id);
            if ($approvals === []) {
                throw PurchaseRequestApprovalException::missing();
            }

            $current = null;
            foreach ($approvals as $approval) {
                if (!$approval->isDecided()) {
                    $current = $approval;
                    break;
                }
            }

            if ($current === null) {
                throw PurchaseRequestApprovalException::missing();
            }

            $now = new DateTimeImmutable();

            if ($approve) {
                $current->approve($decidedByUserId, $comment, $now);
                $this->approvals->saveAll([$current]);

                $hasPending = false;
                foreach ($approvals as $approval) {
                    if ($approval === $current) {
                        continue;
                    }
                    if (!$approval->isDecided()) {
                        $hasPending = true;
                        break;
                    }
                }

                if (!$hasPending) {
                    $request->approve($decidedByUserId, $now);
                    $this->requests->save($request);
                }
            } else {
                $current->reject($decidedByUserId, $comment, $now);
                $this->approvals->saveAll([$current]);

                // Отклонение завершает маршрут: оставшиеся шаги больше не ждут решения.
                foreach ($approvals as $approval) {
                    if ($approval === $current || $approval->getStatus() !== PurchaseApprovalStatus::PENDING) {
                        continue;
                    }
                    $approval->cancel();
                    $this->approvals->saveAll([$approval]);
                }

                $request->reject($decidedByUserId, $now);
                $this->requests->save($request);
            }

            return $request;
        });
    }

    /**
     * @param list<PurchaseRequestApproval> $approvals
     */
    private function assertCanChange(
        PurchaseRequest $request,
        int $actorUserId,
        bool $isAdmin,
        array $approvals,
        bool $edit,
    ): void {
        if (!$isAdmin && $request->getRequestedByUserId() !== $actorUserId) {
            throw $edit
                ? PurchaseRequestForbiddenException::edit()
                : PurchaseRequestForbiddenException::delete();
        }

        if ($request->getStatus() !== PurchaseRequestStatus::NEW) {
            throw $edit
                ? PurchaseRequestInvalidTransitionException::notEditable($request->getStatus()->value)
                : PurchaseRequestInvalidTransitionException::notDeletable($request->getStatus()->value);
        }

        foreach ($approvals as $approval) {
            if ($approval->isDecided()) {
                throw PurchaseRequestInvalidTransitionException::decidedCannotBeChanged();
            }
        }
    }

    /**
     * @param list<array{
     *     productId: int,
     *     quantity: int,
     *     unit: ?string,
     *     estimatedUnitPrice: ?int,
     *     vatRate: ?int,
     *     vatRateProvided?: bool,
     *     note: ?string
     * }> $items
     * @return array{
     *     resolved: list<array{
     *         productId: int,
     *         quantity: int,
     *         unit: string,
     *         estimatedUnitPrice: int,
     *         vatRate: ?int,
     *         note: ?string
     *     }>,
     *     total: int
     * }
     */
    private function resolveItems(array $items): array
    {
        $resolved = [];
        $total = 0;

        foreach ($items as $row) {
            $quantity = PurchaseRequestItem::assertQuantity($row['quantity']);
            $note = $row['note'];

            $product = $this->products->findById($row['productId']);
            if ($product === null) {
                throw ProductNotFoundException::forId($row['productId']);
            }

            // Цена и НДС по умолчанию берутся из карточки товара: форма заявки
            // их не запрашивает. Явно переданные значения (старые клиенты API)
            // по-прежнему имеют приоритет.
            $estimatedUnitPrice = $row['estimatedUnitPrice'] === null
                ? PurchaseRequestItem::assertPrice($product->getCostPrice())
                : PurchaseRequestItem::assertPrice($row['estimatedUnitPrice']);
            $vatRate = ($row['vatRateProvided'] ?? false)
                ? PurchaseRequestItem::assertVatRate($row['vatRate'])
                : $product->getVatRate();

            $unit = $row['unit'];
            $unit = $unit === null ? $product->getUnit() : PurchaseRequestItem::assertUnit($unit);

            $resolved[] = [
                'productId' => $row['productId'],
                'quantity' => $quantity,
                'unit' => $unit,
                'estimatedUnitPrice' => $estimatedUnitPrice,
                'vatRate' => $vatRate,
                'note' => $note,
            ];
            $total += $quantity * $estimatedUnitPrice;
        }

        return ['resolved' => $resolved, 'total' => $total];
    }

    /**
     * @return list<PurchaseRequestApproval>
     */
    private function buildApprovals(int $requestId, int $totalAmount): array
    {
        $steps = $this->approvalStepsForAmount($totalAmount);
        $approvals = [];

        for ($step = 1; $step <= $steps; ++$step) {
            $approvals[] = new PurchaseRequestApproval($requestId, $step);
        }

        return $approvals;
    }

    private function approvalStepsForAmount(int $totalAmount): int
    {
        $threshold = (int) $this->settings->get(SettingKey::PurchaseApprovalThreshold->value);

        return $threshold > 0 && $totalAmount > $threshold ? 2 : 1;
    }

    private function nextNumber(): string
    {
        $prefix = sprintf('PRQ-%s-', (new DateTimeImmutable())->format('Ymd'));
        $seq = $this->requests->countByNumberPrefix($prefix) + 1;

        while ($this->requests->existsByNumber($prefix . sprintf('%03d', $seq))) {
            ++$seq;
        }

        return $prefix . sprintf('%03d', $seq);
    }
}
