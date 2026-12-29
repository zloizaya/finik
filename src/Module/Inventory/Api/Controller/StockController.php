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

use App\Api\Shared\ResponseFactory;
use App\Module\Inventory\Api\Presenter\StockBalancePresenter;
use App\Module\Inventory\Api\Presenter\StockMovementPresenter;
use App\Module\Inventory\Domain\Enum\StockMovementType;
use App\Module\Inventory\Domain\Exception\InsufficientStockException;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\StockMovementNotEditableException;
use App\Module\Inventory\Domain\Exception\StockMovementNotFoundException;
use App\Module\Inventory\Domain\Exception\StockMovementOutOfStockOnDateException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Service\StockServiceInterface;
use App\Module\Transaction\Domain\Exception\TransactionNotFoundException;
use App\Shared\Api\Pagination\PaginationParams;
use App\Api\Shared\Presenter\CollectionPresenter;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Number;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;

final readonly class StockController
{
    /** Типы складских движений, принимаемые API. */
    private const TYPES = ['in', 'out', 'adjustment'];

    public function __construct(
        private StockServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/stock-movements',
        summary: 'Список складских движений',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}. Сортировка: дата и id по убыванию.',
        tags: ['Inventory'],
        parameters: [
            new OA\Parameter(name: 'productId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'warehouseId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['in', 'out', 'adjustment'])),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка движений'),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $params = PaginationParams::fromQuery($request->getQueryParams());
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'productId' => [new Integer(min: 1, skipOnEmpty: true)],
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'type' => [new In(self::TYPES, skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if ($result->isValid() === false) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->findPage(
            $params,
            isset($query['productId']) ? (int) $query['productId'] : null,
            isset($query['warehouseId']) ? (int) $query['warehouseId'] : null,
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
        path: '/stock-movements',
        summary: 'Создать складское движение',
        description: 'Приход/расход/инвентаризация. Для типа in/out quantity > 0; '
            . 'для adjustment quantity — знакопеременная разница «факт − учёт». '
            . 'Расход сверх остатка — 409.',
        tags: ['Inventory'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'productId', type: 'integer', example: 1),
                new OA\Property(property: 'warehouseId', type: 'integer', example: 1),
                new OA\Property(property: 'type', type: 'string', enum: ['in', 'out', 'adjustment'], example: 'in'),
                new OA\Property(property: 'quantity', type: 'integer', example: 10, description: 'Количество в единицах товара'),
                new OA\Property(property: 'unitCost', type: 'integer', example: 4500000, description: 'Себестоимость единицы в копейках (по умолчанию — себестоимость товара)'),
                new OA\Property(property: 'date', type: 'string', format: 'date', example: '2026-09-15'),
                new OA\Property(property: 'transactionId', type: 'integer', description: 'Связанная операция (опционально)'),
            ]),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Движение создано'),
            new OA\Response(response: 404, description: 'Товар/склад/операция не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Нехватка остатка', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'productId' => [new Required(), new Integer(min: 1)],
            'warehouseId' => [new Required(), new Integer(min: 1)],
            'type' => [new Required(), new In(self::TYPES)],
            'quantity' => [new Required(), new Number()],
            'unitCost' => [new Integer(min: 0, skipOnEmpty: true)],
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'transactionId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $quantity = (int) $data['quantity'];
        $type = StockMovementType::from((string) $data['type']);
        $date = isset($data['date'])
            ? new DateTimeImmutable((string) $data['date'], new DateTimeZone('UTC'))
            : new DateTimeImmutable('today', new DateTimeZone('UTC'));

        try {
            // Маршрутизация по типу в методе сервиса: у каждого типа своя проверка
            // (у расхода — нехватка остатка, у прихода — входная цена).
            $movement = match ($type) {
                StockMovementType::IN => $this->service->receive(
                    (int) $data['productId'],
                    (int) $data['warehouseId'],
                    $quantity,
                    isset($data['unitCost']) ? (int) $data['unitCost'] : null,
                    $date,
                    isset($data['transactionId']) ? (int) $data['transactionId'] : null,
                ),
                StockMovementType::OUT => $this->service->issue(
                    (int) $data['productId'],
                    (int) $data['warehouseId'],
                    $quantity,
                    isset($data['unitCost']) ? (int) $data['unitCost'] : null,
                    $date,
                    isset($data['transactionId']) ? (int) $data['transactionId'] : null,
                ),
                StockMovementType::ADJUSTMENT => $this->service->create(
                    (int) $data['productId'],
                    (int) $data['warehouseId'],
                    $type,
                    $quantity,
                    isset($data['unitCost']) ? (int) $data['unitCost'] : null,
                    $date,
                    isset($data['transactionId']) ? (int) $data['transactionId'] : null,
                ),
                default => throw new InvalidArgumentException('Unsupported movement type.'),
            };
        } catch (ProductNotFoundException|WarehouseNotFoundException|TransactionNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InsufficientStockException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($movement, new StockMovementPresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/stock-movements/{id}',
        summary: 'Карточка движения',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Данные движения'),
            new OA\Response(response: 404, description: 'Движение не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $movement = $this->service->findMovementById($id);

        if ($movement === null) {
            return $this->responseFactory->notFound(StockMovementNotFoundException::forId($id)->getMessage());
        }

        return $this->responseFactory->success($movement, new StockMovementPresenter());
    }

    #[OA\Patch(
        path: '/stock-movements/{id}',
        summary: 'Изменить движение',
        description: 'Движение инвентаризации (adjustment) не изменяется (409): оно задано разницей «факт − учёт».',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'quantity', type: 'integer'),
                new OA\Property(property: 'warehouseId', type: 'integer'),
                new OA\Property(property: 'date', type: 'string', format: 'date'),
                new OA\Property(property: 'unitCost', type: 'integer', description: 'null — очистить'),
                new OA\Property(property: 'transactionId', type: 'integer', description: 'null — отвязать операцию'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Движение обновлено'),
            new OA\Response(response: 404, description: 'Движение/товар/склад не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Движение инвентаризации или нехватка остатка', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);

        $rules = [];
        if (array_key_exists('quantity', $data)) {
            $rules['quantity'] = [new Number()];
        }

        if (array_key_exists('warehouseId', $data)) {
            $rules['warehouseId'] = [new Integer(min: 1)];
        }

        if (array_key_exists('date', $data)) {
            $rules['date'] = [new Date(format: 'php:Y-m-d')];
        }

        if (array_key_exists('unitCost', $data) && $data['unitCost'] !== null) {
            $rules['unitCost'] = [new Integer(min: 0)];
        }

        if (array_key_exists('transactionId', $data) && $data['transactionId'] !== null) {
            $rules['transactionId'] = [new Integer(min: 1)];
        }

        if ($rules === []) {
            return $this->responseFactory->fail('No fields to update.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array<string, mixed> $fields */
        $fields = $data;

        try {
            $movement = $this->service->update($id, $fields);
        } catch (StockMovementNotFoundException|ProductNotFoundException|WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (StockMovementNotEditableException|InsufficientStockException|StockMovementOutOfStockOnDateException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($movement, new StockMovementPresenter());
    }

    #[OA\Delete(
        path: '/stock-movements/{id}',
        summary: 'Удалить движение',
        description: 'Невозможно, если без движения остаток на его дату ушёл бы в минус (409).',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Движение удалено'),
            new OA\Response(response: 404, description: 'Движение не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Остаток ушёл бы в минус', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (StockMovementNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (StockMovementOutOfStockOnDateException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success();
    }

    #[OA\Get(
        path: '/stock/balances',
        summary: 'Остатки по складам',
        description: 'Остатки считаются из движений (сумма знаковых количеств). Без фильтра — по всем складам.',
        tags: ['Inventory'],
        parameters: [
            new OA\Parameter(name: 'warehouseId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Остатки одного склада'),
            new OA\Parameter(name: 'asOf', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date'), description: 'Остаток на дату (включительно, по умолчанию — сегодня)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список остатков'),
            new OA\Response(response: 404, description: 'Склад не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function balances(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'asOf' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $balances = $this->service->listBalances(
                isset($query['warehouseId']) ? (int) $query['warehouseId'] : null,
                isset($query['asOf']) && $query['asOf'] !== ''
                    ? new DateTimeImmutable((string) $query['asOf'], new DateTimeZone('UTC'))
                    : null,
            );
        } catch (WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($balances, new CollectionPresenter(new StockBalancePresenter()));
    }

    #[OA\Post(
        path: '/stock/recalculate-valuation',
        summary: 'Пересчитать стоимость остатков по учётной себестоимости товаров',
        description: 'Обновляет только unit_cost приходных движений, отличающийся от текущей себестоимости товара. dryRun=true возвращает количество затронутых позиций без изменений. Повторный вызов идемпотентен.',
        tags: ['Inventory'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'productId', type: 'integer', nullable: true, description: 'Ограничить одним товаром'),
                new OA\Property(property: 'warehouseId', type: 'integer', nullable: true, description: 'Ограничить одним складом'),
                new OA\Property(property: 'dryRun', type: 'boolean', example: true, description: 'Только подсчитать затронутые позиции'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Результат пересчёта'),
            new OA\Response(response: 404, description: 'Товар или склад не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function recalculateValuation(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'productId' => [new Integer(min: 1, skipOnEmpty: true)],
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'dryRun' => [new BooleanValue(skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $outcome = $this->service->recalculateValuation(
                isset($data['productId']) ? (int) $data['productId'] : null,
                isset($data['warehouseId']) ? (int) $data['warehouseId'] : null,
                filter_var($data['dryRun'] ?? false, FILTER_VALIDATE_BOOL),
            );
        } catch (ProductNotFoundException|WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($outcome);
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
