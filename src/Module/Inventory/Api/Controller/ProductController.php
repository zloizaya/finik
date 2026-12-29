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
use App\Module\Inventory\Api\Presenter\ProductPresenter;
use App\Module\Inventory\Domain\Exception\InsufficientStockException;
use App\Module\Inventory\Domain\Exception\ProductHasMovementsException;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\ProductSkuAlreadyExistsException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Service\InventoryServiceInterface;
use App\Module\Inventory\Domain\Service\ProductServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

final readonly class ProductController
{
    public function __construct(
        private ProductServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ?InventoryServiceInterface $inventoryService = null,
    ) {
    }

    #[OA\Get(
        path: '/products',
        summary: 'Список товаров',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Inventory'],
        parameters: [
            new OA\Parameter(name: 'isActive', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Фильтр по активности (true|false|1|0)'),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Поиск по артикулу и наименованию (без учёта регистра)'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка товаров'),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $params = PaginationParams::fromQuery($request->getQueryParams());
        $query = $request->getQueryParams();

        // Булевы query-параметры приходят из URL как "1"/"0" или "true"/"false"
        // (так их сериализует frontend). BooleanValue принимает только "1"/"0",
        // поэтому нормализуем строковые true/false до валидации.
        foreach (['isActive', 'inStock', 'vatEnabled', 'isWeighted', 'isSerialTrackable', 'writeOffStock'] as $booleanParam) {
            $raw = $query[$booleanParam] ?? null;
            if ($raw === 'true' || $raw === 'false') {
                $query[$booleanParam] = $raw === 'true' ? '1' : '0';
            }
        }

        $result = $this->validator->validate($query, [
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'q' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'status' => [new StringValue(skipOnEmpty: true)],
            'sku' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
            'article' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'code' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
            'barcode' => [new StringValue(skipOnEmpty: true), new Length(max: 128, skipOnEmpty: true)],
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'inStock' => [new BooleanValue(skipOnEmpty: true)],
            'quantityFrom' => [new Integer(min: 0, skipOnEmpty: true)],
            'quantityTo' => [new Integer(min: 0, skipOnEmpty: true)],
            'costFrom' => [new Integer(min: 0, skipOnEmpty: true)],
            'costTo' => [new Integer(min: 0, skipOnEmpty: true)],
            'saleFrom' => [new Integer(min: 0, skipOnEmpty: true)],
            'saleTo' => [new Integer(min: 0, skipOnEmpty: true)],
            'vatEnabled' => [new BooleanValue(skipOnEmpty: true)],
            'vatRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
            'unit' => [new StringValue(skipOnEmpty: true), new Length(max: 16, skipOnEmpty: true)],
            'trackingType' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'folderId' => [new Integer(min: 1, skipOnEmpty: true)],
            'isWeighted' => [new BooleanValue(skipOnEmpty: true)],
            'isSerialTrackable' => [new BooleanValue(skipOnEmpty: true)],
            'writeOffStock' => [new BooleanValue(skipOnEmpty: true)],
            'minStockState' => [new StringValue(skipOnEmpty: true)],
            'sort' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'order' => [new StringValue(skipOnEmpty: true), new Length(max: 4, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $status = isset($query['status']) && $query['status'] !== '' ? (string) $query['status'] : null;
        if ($status !== null && !in_array($status, ['active', 'archived', 'all'], true)) {
            return $this->responseFactory->fail('Недопустимый статус товара.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        if (array_key_exists('isActive', $query) && $query['isActive'] !== '' && $query['isActive'] !== null && $status === null) {
            $active = filter_var($query['isActive'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($active === true) {
                $status = 'active';
            } elseif ($active === false) {
                $status = 'archived';
            }
        }
        if ($status === null) {
            $status = 'all';
        }
        $minState = isset($query['minStockState']) && $query['minStockState'] !== '' ? (string) $query['minStockState'] : null;
        if ($minState !== null && !in_array($minState, ['below', 'above'], true)) {
            return $this->responseFactory->fail('Недопустимый фильтр минимального остатка.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        foreach ([['quantityFrom', 'quantityTo'], ['costFrom', 'costTo'], ['saleFrom', 'saleTo']] as [$fromKey, $toKey]) {
            if (isset($query[$fromKey], $query[$toKey]) && $query[$fromKey] !== '' && $query[$toKey] !== ''
                && (int) $query[$fromKey] > (int) $query[$toKey]) {
                return $this->responseFactory->fail('Начало диапазона не может быть больше конца.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
        }
        $sort = isset($query['sort']) && $query['sort'] !== '' ? (string) $query['sort'] : null;
        if ($sort !== null && !in_array($sort, ['name', 'sku', 'quantity', 'costPrice', 'salePrice', 'vatRate', 'isActive'], true)) {
            return $this->responseFactory->fail('Недопустимое поле сортировки.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $order = isset($query['order']) && $query['order'] !== '' ? strtolower((string) $query['order']) : 'asc';
        if (!in_array($order, ['asc', 'desc'], true)) {
            return $this->responseFactory->fail('Недопустимое направление сортировки.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $filters = $query;
        $filters['status'] = $status;
        $filters['q'] = isset($query['q']) && $query['q'] !== '' ? (string) $query['q'] : (string) ($query['search'] ?? '');
        unset($filters['search'], $filters['isActive'], $filters['page'], $filters['perPage']);
        if ($sort !== null) {
            $filters['sort'] = $sort;
            $filters['order'] = $order;
        } else {
            unset($filters['sort'], $filters['order']);
        }

        $page = $this->service->filteredPage($filters, $params);

        return $this->responseFactory->paginated($page, new ProductPresenter($this->stockMap(), $this->service));
    }

    #[OA\Get(
        path: '/products/filter-options',
        summary: 'Справочники для фильтров товаров',
        tags: ['Inventory'],
        responses: [new OA\Response(response: 200, description: 'Единицы, папки, склады, типы маркировки')],
    )]
    public function filterOptions(): ResponseInterface
    {
        return $this->responseFactory->success($this->service->filterOptions());
    }

    #[OA\Get(
        path: '/products/next-sku',
        summary: 'Следующий свободный SKU по шаблону нумерации (без резервирования)',
        tags: ['Inventory'],
        responses: [new OA\Response(response: 200, description: 'Предпросмотр SKU')],
    )]
    public function nextSku(): ResponseInterface
    {
        return $this->responseFactory->success(['sku' => $this->service->nextSku()]);
    }

    #[OA\Post(
        path: '/products',
        summary: 'Добавить товар',
        tags: ['Inventory'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'sku', type: 'string', example: 'TV-001'),
                new OA\Property(property: 'name', type: 'string', example: 'Телевизор 55"'),
                new OA\Property(property: 'unit', type: 'string', example: 'шт', description: 'Единица измерения (по умолчанию шт)'),
                new OA\Property(property: 'costPrice', type: 'integer', nullable: true, description: 'Учётная себестоимость в копейках; null — не задана, 0 — явный ноль', example: 4500000),
                new OA\Property(property: 'salePrice', type: 'integer', description: 'Цена продажи в копейках', example: 6990000),
                new OA\Property(property: 'vatRate', type: 'integer', description: 'Ставка НДС, % (null — без НДС)', example: 20),
                new OA\Property(property: 'isActive', type: 'boolean', example: true),
                new OA\Property(property: 'article', type: 'string', description: 'Артикул поставщика'),
                new OA\Property(property: 'code', type: 'string', description: 'Код товара'),
                new OA\Property(property: 'barcodes', type: 'array', items: new OA\Items(type: 'string')),
                new OA\Property(property: 'isWeighted', type: 'boolean'),
                new OA\Property(property: 'isSerialTrackable', type: 'boolean'),
                new OA\Property(property: 'trackingType', type: 'string', enum: ['NOT_TRACKED','FOOD_SUPPLEMENT','MEDICAL_DEVICES','PET_FOOD','AUTO_FLUIDS','GROCERY','CHEMISTRY']),
                new OA\Property(property: 'vatEnabled', type: 'boolean'),
                new OA\Property(property: 'folderId', type: 'integer'),
                new OA\Property(property: 'salePrices', type: 'array', items: new OA\Items(type: 'object')),
                new OA\Property(property: 'description', type: 'string'),
                new OA\Property(property: 'minStock', type: 'integer'),
                new OA\Property(property: 'warehouseId', type: 'integer', description: 'Склад для начального остатка'),
                new OA\Property(property: 'quantity', type: 'integer', description: 'Начальное количество товара'),
                new OA\Property(property: 'writeOffStock', type: 'boolean', description: 'Списывать ли товар со склада при реализации сделки'),
            ]),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Товар создан'),
            new OA\Response(response: 409, description: 'Артикул уже занят', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'sku' => [new Required(), new StringValue(), new Length(min: 1, max: 64)],
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'unit' => [new StringValue(skipOnEmpty: true), new Length(min: 1, max: 16, skipOnEmpty: true)],
            'costPrice' => [new Integer(min: 0, skipOnEmpty: true, lessThanMinMessage: 'Себестоимость не может быть отрицательной.')],
            'salePrice' => [new Integer(min: 0, skipOnEmpty: true)],
            'vatRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'article' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'code' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
            'isWeighted' => [new BooleanValue(skipOnEmpty: true)],
            'isSerialTrackable' => [new BooleanValue(skipOnEmpty: true)],
            'trackingType' => [new StringValue(skipOnEmpty: true)],
            'vatEnabled' => [new BooleanValue(skipOnEmpty: true)],
            'folderId' => [new Integer(min: 1, skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true)],
            'minStock' => [new Integer(min: 0, skipOnEmpty: true)],
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'quantity' => [new Integer(min: 0, skipOnEmpty: true)],
            'writeOffStock' => [new BooleanValue(skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        if (array_key_exists('barcodes', $data) && !is_array($data['barcodes'])) {
            return $this->responseFactory->fail('Barcodes must be an array.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        if (array_key_exists('salePrices', $data) && !is_array($data['salePrices'])) {
            return $this->responseFactory->fail('Sale prices must be an array.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        try {
            /** @var array<array-key, mixed> $barcodes */
            $barcodes = $data['barcodes'] ?? [];
            /** @var array<array-key, mixed> $salePrices */
            $salePrices = $data['salePrices'] ?? [];

            $product = $this->service->create(
                (string) $data['sku'],
                (string) $data['name'],
                (string) ($data['unit'] ?? $data['uom'] ?? 'шт'),
                !array_key_exists('costPrice', $data) || $data['costPrice'] === null || $data['costPrice'] === '' ? null : (int) $data['costPrice'],
                isset($data['salePrice']) ? (int) $data['salePrice'] : 0,
                isset($data['vatRate']) ? (int) $data['vatRate'] : null,
                article: isset($data['article']) && $data['article'] !== '' ? (string) $data['article'] : null,
                code: isset($data['code']) && $data['code'] !== '' ? (string) $data['code'] : null,
                barcodes: $barcodes,
                isWeighted: self::boolOrNull($data, 'isWeighted') ?? false,
                isSerialTrackable: self::boolOrNull($data, 'isSerialTrackable') ?? false,
                trackingType: isset($data['trackingType']) && $data['trackingType'] !== '' ? (string) $data['trackingType'] : null,
                vatEnabled: self::boolOrNull($data, 'vatEnabled') ?? true,
                folderId: isset($data['folderId']) && $data['folderId'] !== '' ? (int) $data['folderId'] : null,
                salePrices: $salePrices,
                description: isset($data['description']) && $data['description'] !== '' ? (string) $data['description'] : null,
                minStock: isset($data['minStock']) && $data['minStock'] !== '' ? (int) $data['minStock'] : null,
                warehouseId: isset($data['warehouseId']) && $data['warehouseId'] !== '' ? (int) $data['warehouseId'] : null,
                quantity: isset($data['quantity']) && $data['quantity'] !== '' ? (int) $data['quantity'] : null,
                writeOffStock: self::boolOrNull($data, 'writeOffStock') ?? true,
            );

            // Новый товар по умолчанию активен; явный isActive=false снимает активность.
            if (self::boolOrNull($data, 'isActive') === false) {
                $product = $this->service->deactivate($product->getId() ?? 0);
            }
        } catch (ProductSkuAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InsufficientStockException|InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($product, new ProductPresenter($this->stockMap($product->getId() ?? 0), $this->service))
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/products/{id}',
        summary: 'Карточка товара',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Данные товара'),
            new OA\Response(response: 404, description: 'Товар не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $product = $this->service->findById($id);

        if ($product === null) {
            return $this->responseFactory->notFound(ProductNotFoundException::forId($id)->getMessage());
        }

        return $this->responseFactory->success($product, new ProductPresenter($this->stockMap($product->getId() ?? 0), $this->service));
    }

    #[OA\Patch(
        path: '/products/{id}',
        summary: 'Изменить товар',
        description: 'Хотя бы одно поле. vatRate: null — снять НДС; isActive — переключение активности.',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'sku', type: 'string'),
                new OA\Property(property: 'name', type: 'string'),
                new OA\Property(property: 'unit', type: 'string'),
                new OA\Property(property: 'costPrice', type: 'integer', nullable: true, description: 'Учётная себестоимость в копейках; null — не задана, 0 — явный ноль'),
                new OA\Property(property: 'salePrice', type: 'integer'),
                new OA\Property(property: 'vatRate', type: 'integer', description: 'null — без НДС'),
                new OA\Property(property: 'isActive', type: 'boolean'),
                new OA\Property(property: 'article', type: 'string'),
                new OA\Property(property: 'code', type: 'string'),
                new OA\Property(property: 'barcodes', type: 'array', items: new OA\Items(type: 'string')),
                new OA\Property(property: 'isWeighted', type: 'boolean'),
                new OA\Property(property: 'isSerialTrackable', type: 'boolean'),
                new OA\Property(property: 'trackingType', type: 'string'),
                new OA\Property(property: 'vatEnabled', type: 'boolean'),
                new OA\Property(property: 'folderId', type: 'integer'),
                new OA\Property(property: 'salePrices', type: 'array', items: new OA\Items(type: 'object')),
                new OA\Property(property: 'description', type: 'string'),
                new OA\Property(property: 'minStock', type: 'integer'),
                new OA\Property(property: 'warehouseId', type: 'integer', description: 'Склад для корректировки количества'),
                new OA\Property(property: 'quantity', type: 'integer', description: 'Количество товара на складе'),
                new OA\Property(property: 'writeOffStock', type: 'boolean', description: 'Списывать ли товар со склада при реализации сделки'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Товар обновлён'),
            new OA\Response(response: 404, description: 'Товар не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Артикул уже занят', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);

        $rules = [];
        if (array_key_exists('sku', $data)) {
            $rules['sku'] = [new StringValue(), new Length(min: 1, max: 64)];
        }

        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 255)];
        }

        if (array_key_exists('unit', $data)) {
            $rules['unit'] = [new StringValue(), new Length(min: 1, max: 16)];
        }

        if (array_key_exists('costPrice', $data)) {
            $rules['costPrice'] = [new Integer(min: 0, skipOnEmpty: true, lessThanMinMessage: 'Себестоимость не может быть отрицательной.')];
        }

        if (array_key_exists('salePrice', $data)) {
            $rules['salePrice'] = [new Integer(min: 0)];
        }

        // null/'' = снять НДС — правило обязано существовать по array_key_exists(),
        // иначе очистка молча терялась бы; skipOnEmpty пропускает пустое значение.
        if (array_key_exists('vatRate', $data)) {
            $rules['vatRate'] = [new Integer(min: 0, max: 100, skipOnEmpty: true)];
        }

        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }

        if (array_key_exists('uom', $data) && !array_key_exists('unit', $data)) {
            $rules['uom'] = [new StringValue(), new Length(min: 1, max: 16)];
        }

        if (array_key_exists('article', $data)) {
            $rules['article'] = [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)];
        }

        if (array_key_exists('code', $data)) {
            $rules['code'] = [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)];
        }

        if (array_key_exists('isWeighted', $data)) {
            $rules['isWeighted'] = [new BooleanValue()];
        }

        if (array_key_exists('isSerialTrackable', $data)) {
            $rules['isSerialTrackable'] = [new BooleanValue()];
        }

        if (array_key_exists('trackingType', $data)) {
            $rules['trackingType'] = [new StringValue(skipOnEmpty: true)];
        }

        if (array_key_exists('vatEnabled', $data)) {
            $rules['vatEnabled'] = [new BooleanValue()];
        }

        if (array_key_exists('folderId', $data)) {
            $rules['folderId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }

        if (array_key_exists('description', $data)) {
            $rules['description'] = [new StringValue(skipOnEmpty: true)];
        }

        if (array_key_exists('minStock', $data)) {
            $rules['minStock'] = [new Integer(min: 0, skipOnEmpty: true)];
        }

        if (array_key_exists('warehouseId', $data)) {
            $rules['warehouseId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }

        if (array_key_exists('quantity', $data)) {
            $rules['quantity'] = [new Integer(min: 0, skipOnEmpty: true)];
        }

        if (array_key_exists('writeOffStock', $data)) {
            $rules['writeOffStock'] = [new BooleanValue()];
        }

        if ($rules === []) {
            return $this->responseFactory->fail('No fields to update.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        if (array_key_exists('barcodes', $data) && !is_array($data['barcodes'])) {
            return $this->responseFactory->fail('Barcodes must be an array.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        if (array_key_exists('salePrices', $data) && !is_array($data['salePrices'])) {
            return $this->responseFactory->fail('Sale prices must be an array.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        /** @var array<string, mixed> $fields */
        $fields = $data;

        try {
            $product = $this->service->update($id, $fields);
        } catch (ProductNotFoundException|WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (ProductSkuAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InsufficientStockException|InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($product, new ProductPresenter($this->stockMap($product->getId() ?? 0), $this->service));
    }

    #[OA\Delete(
        path: '/products/{id}',
        summary: 'Удалить товар',
        description: 'Невозможно, если по товару есть складские движения (409).',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Товар удалён'),
            new OA\Response(response: 404, description: 'Товар не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'По товару есть движения', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (ProductNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (ProductHasMovementsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success();
    }

    /**
     * @return array<int, array{quantity: int, reserve: int, available: int}>
     */
    private function stockMap(?int $productId = null): array
    {
        if ($this->inventoryService === null) {
            return [];
        }
        $map = [];
        foreach ($this->inventoryService->listStock(null, $productId) as $balance) {
            $row = $balance->toArray();
            $pid = (int) ($row['productId'] ?? 0);
            if ($pid <= 0) {
                continue;
            }
            if (!isset($map[$pid])) {
                $map[$pid] = ['quantity' => 0, 'reserve' => 0, 'available' => 0];
            }
            $map[$pid]['quantity'] += (int) ($row['quantity'] ?? 0);
            $map[$pid]['reserve'] += (int) ($row['reserve'] ?? 0);
            $map[$pid]['available'] += (int) ($row['available'] ?? 0);
        }

        return $map;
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

    /**
     * @param array<array-key, mixed> $data
     */
    private static function boolOrNull(array $data, string $key): ?bool
    {
        if (!isset($data[$key]) || $data[$key] === '') {
            return null;
        }

        return filter_var($data[$key], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
    }
}
