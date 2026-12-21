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

namespace App\Module\Inventory\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Inventory\Api\Presenter\StockBalancePresenter;
use App\Module\Inventory\Api\Presenter\StockMovementPresenter;
use App\Module\Inventory\Api\Presenter\StockTurnoverPresenter;
use App\Module\Inventory\Domain\Enum\StockMovementType;
use App\Module\Inventory\Domain\Exception\InsufficientStockException;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\StockMovementNotFoundException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Service\InventoryServiceInterface;
use App\Module\Transaction\Domain\Exception\TransactionNotFoundException;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Number;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

final readonly class InventoryController
{
    public function __construct(
        private InventoryServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/inventory/stock',
        summary: 'Остатки товаров на складах',
        tags: ['Inventory'],
    )]
    public function stock(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'productId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $stocks = $this->service->listStock(
                isset($query['warehouseId']) && $query['warehouseId'] !== '' ? (int) $query['warehouseId'] : null,
                isset($query['productId']) && $query['productId'] !== '' ? (int) $query['productId'] : null,
            );
        } catch (ProductNotFoundException|WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($stocks, new CollectionPresenter(new StockBalancePresenter()));
    }

    #[OA\Get(
        path: '/inventory/stock/{productId}/{warehouseId}',
        summary: 'Остаток товара на складе',
        tags: ['Inventory'],
    )]
    public function stockView(
        #[RouteArgument] int $productId,
        #[RouteArgument] int $warehouseId,
    ): ResponseInterface {
        try {
            $stock = $this->service->getStock($productId, $warehouseId);
        } catch (ProductNotFoundException|WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($stock, new StockBalancePresenter());
    }

    #[OA\Get(
        path: '/inventory/movements',
        summary: 'Список складских движений',
        tags: ['Inventory'],
    )]
    public function movements(ServerRequestInterface $request): ResponseInterface
    {
        $params = PaginationParams::fromQuery($request->getQueryParams());
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'productId' => [new Integer(min: 1, skipOnEmpty: true)],
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'type' => [new In(StockMovementType::values(), skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->findMovements(
            $params,
            isset($query['productId']) && $query['productId'] !== '' ? (int) $query['productId'] : null,
            isset($query['warehouseId']) && $query['warehouseId'] !== '' ? (int) $query['warehouseId'] : null,
            isset($query['type']) && $query['type'] !== '' ? (string) $query['type'] : null,
            isset($query['from']) && $query['from'] !== ''
                ? new DateTimeImmutable((string) $query['from'], new DateTimeZone('UTC'))
                : null,
            isset($query['to']) && $query['to'] !== ''
                ? new DateTimeImmutable((string) $query['to'], new DateTimeZone('UTC'))
                : null,
        );

        return $this->responseFactory->paginated($page, new StockMovementPresenter());
    }

    #[OA\Post(
        path: '/inventory/movements',
        summary: 'Создать движение товара',
        tags: ['Inventory'],
    )]
    public function createMovement(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'productId' => [new Required(), new Integer(min: 1)],
            'warehouseId' => [new Required(), new Integer(min: 1)],
            'type' => [new Required(), new In(StockMovementType::values())],
            'quantity' => [new Required(), new Number()],
            'unitCost' => [new Integer(min: 0, skipOnEmpty: true)],
            'cost' => [new Integer(min: 0, skipOnEmpty: true)],
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'transactionId' => [new Integer(min: 1, skipOnEmpty: true)],
            'toWarehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'documentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'documentNumber' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
            'comment' => [new StringValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $date = isset($data['date']) && $data['date'] !== ''
            ? new DateTimeImmutable((string) $data['date'], new DateTimeZone('UTC'))
            : new DateTimeImmutable('today', new DateTimeZone('UTC'));

        $unitCost = null;
        if (isset($data['unitCost']) && $data['unitCost'] !== '') {
            $unitCost = (int) $data['unitCost'];
        } elseif (isset($data['cost']) && $data['cost'] !== '') {
            $unitCost = (int) $data['cost'];
        }

        try {
            $movement = $this->service->createMovement(
                (int) $data['productId'],
                (int) $data['warehouseId'],
                StockMovementType::fromApi((string) $data['type']),
                (int) $data['quantity'],
                $unitCost,
                $date,
                isset($data['transactionId']) && $data['transactionId'] !== '' ? (int) $data['transactionId'] : null,
                isset($data['toWarehouseId']) && $data['toWarehouseId'] !== '' ? (int) $data['toWarehouseId'] : null,
                isset($data['documentId']) && $data['documentId'] !== '' ? (int) $data['documentId'] : null,
                isset($data['documentNumber']) && $data['documentNumber'] !== '' ? (string) $data['documentNumber'] : null,
                isset($data['comment']) && $data['comment'] !== '' ? (string) $data['comment'] : null,
            );
        } catch (ProductNotFoundException|WarehouseNotFoundException|TransactionNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InsufficientStockException|InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($movement, new StockMovementPresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/inventory/movements/{id}',
        summary: 'Карточка движения товара',
        tags: ['Inventory'],
    )]
    public function movementView(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $movement = $this->service->getMovement($id);
        } catch (StockMovementNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($movement, new StockMovementPresenter());
    }

    #[OA\Get(
        path: '/inventory/turnover',
        summary: 'Обороты товаров по складам за период',
        tags: ['Inventory'],
    )]
    public function turnover(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'productId' => [new Integer(min: 1, skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $items = $this->service->getTurnover(
                isset($query['from']) && $query['from'] !== ''
                    ? new DateTimeImmutable((string) $query['from'], new DateTimeZone('UTC'))
                    : null,
                isset($query['to']) && $query['to'] !== ''
                    ? new DateTimeImmutable((string) $query['to'], new DateTimeZone('UTC'))
                    : null,
                isset($query['warehouseId']) && $query['warehouseId'] !== '' ? (int) $query['warehouseId'] : null,
                isset($query['productId']) && $query['productId'] !== '' ? (int) $query['productId'] : null,
            );
        } catch (ProductNotFoundException|WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($items, new CollectionPresenter(new StockTurnoverPresenter()));
    }

    #[OA\Post(
        path: '/inventory/reserve',
        summary: 'Зарезервировать товар на складе',
        tags: ['Inventory'],
    )]
    public function reserve(ServerRequestInterface $request): ResponseInterface
    {
        return $this->changeReserve($request, true);
    }

    #[OA\Post(
        path: '/inventory/unreserve',
        summary: 'Снять резерв товара на складе',
        tags: ['Inventory'],
    )]
    public function unreserve(ServerRequestInterface $request): ResponseInterface
    {
        return $this->changeReserve($request, false);
    }

    private function changeReserve(ServerRequestInterface $request, bool $reserve): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'productId' => [new Required(), new Integer(min: 1)],
            'warehouseId' => [new Required(), new Integer(min: 1)],
            'quantity' => [new Required(), new Integer(min: 1)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $stock = $reserve
                ? $this->service->reserve(
                    (int) $data['productId'],
                    (int) $data['warehouseId'],
                    (int) $data['quantity'],
                )
                : $this->service->unreserve(
                    (int) $data['productId'],
                    (int) $data['warehouseId'],
                    (int) $data['quantity'],
                );
        } catch (ProductNotFoundException|WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InsufficientStockException|InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($stock, new StockBalancePresenter());
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        /** @var array<array-key, mixed> $data */
        $data = $request->getParsedBody();

        return $data;
    }
}
