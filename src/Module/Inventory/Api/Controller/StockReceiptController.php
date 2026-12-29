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
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\DocumentNumbering\Domain\Exception\DocumentNumberingException;
use App\Module\Export\Domain\Service\ExportServiceInterface;
use App\Module\Inventory\Api\Presenter\StockReceiptPresenter;
use App\Module\Inventory\Domain\Entity\StockReceipt;
use App\Module\Inventory\Domain\Enum\StockReceiptStatus;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\StockReceiptNotFoundException;
use App\Module\Inventory\Domain\Exception\StockReceiptNotEditableException;
use App\Module\Inventory\Domain\Exception\StockReceiptNumberConflictException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Repository\StockReceiptItemRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use App\Module\Inventory\Domain\Service\StockReceiptServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Count;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Nested;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\RuleInterface;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function count;
use function ctype_digit;
use function is_array;
use function is_scalar;
use function strlen;

final readonly class StockReceiptController
{
    private const SORT_FIELDS = ['date', 'number', 'status', 'id'];

    public function __construct(
        private StockReceiptServiceInterface $service,
        private StockReceiptItemRepositoryInterface $items,
        private WarehouseRepositoryInterface $warehouses,
        private CounterpartyRepositoryInterface $counterparties,
        private UserRepositoryInterface $users,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private ExportServiceInterface $exportService,
    ) {
    }

    #[OA\Get(
        path: '/stock/receipts',
        summary: 'Список приёмок товаров на склад',
        tags: ['Inventory'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: ['draft', 'posted'])),
            new OA\Parameter(name: 'warehouseId', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'dateFrom', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'dateTo', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'q', in: 'query', schema: new OA\Schema(type: 'string'), description: 'Поиск по номеру и комментарию'),
            new OA\Parameter(name: 'sort', in: 'query', schema: new OA\Schema(type: 'string', enum: ['date', 'number', 'status', 'id'])),
            new OA\Parameter(name: 'order', in: 'query', schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'])),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка приёмок'),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, $this->filterRules());

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $dateFrom = self::parseDateFilter($query['dateFrom'] ?? null);
        $dateTo = self::parseDateFilter($query['dateTo'] ?? null);
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            return $this->unprocessable('Поле dateFrom не может быть позже dateTo.');
        }

        $page = $this->service->findPage(
            PaginationParams::fromQuery($query),
            self::stringOrNull($query['status'] ?? null),
            self::intOrNull($query['warehouseId'] ?? null),
            $dateFrom,
            $dateTo,
            self::stringOrNull($query['q'] ?? null),
            self::stringOrNull($query['sort'] ?? null),
            self::stringOrNull($query['order'] ?? null),
        );

        return $this->responseFactory->paginated($page, $this->presenter());
    }

    #[OA\Post(
        path: '/stock/receipts',
        summary: 'Создать черновик приёмки товаров',
        tags: ['Inventory'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'number', type: 'string', nullable: true, description: 'Если не указан — генерируется по нумерации stock-receipt'),
                new OA\Property(property: 'date', type: 'string', format: 'date'),
                new OA\Property(property: 'warehouseId', type: 'integer'),
                new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                new OA\Property(property: 'comment', type: 'string', nullable: true),
                new OA\Property(property: 'items', type: 'array', items: new OA\Items(properties: [
                    new OA\Property(property: 'productId', type: 'integer'),
                    new OA\Property(property: 'quantity', type: 'integer', minimum: 1),
                    new OA\Property(property: 'unitCost', type: 'integer', minimum: 0),
                    new OA\Property(property: 'vatRate', type: 'integer', nullable: true),
                    new OA\Property(property: 'series', type: 'string', nullable: true),
                    new OA\Property(property: 'expiresAt', type: 'string', format: 'date', nullable: true),
                ])),
            ]),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Черновик приёмки создан'),
            new OA\Response(response: 404, description: 'Товар/склад/контрагент не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Автонумерация отключена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, $this->createRules());

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        if (!isset($data['date']) || $data['date'] === '') {
            $data['date'] = (new DateTimeImmutable('today', new DateTimeZone('UTC')))->format('Y-m-d');
        }

        try {
            $receipt = $this->service->createDraft($data, $this->currentUserId($request));
        } catch (StockReceiptNotFoundException|ProductNotFoundException|WarehouseNotFoundException|CounterpartyNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (DocumentNumberingException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: $exception->getHttpStatus());
        } catch (StockReceiptNumberConflictException|InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory
            ->success($receipt, $this->presenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/stock/receipts/export',
        summary: 'Экспорт приёмок в CSV',
        tags: ['Inventory'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: ['draft', 'posted'])),
            new OA\Parameter(name: 'warehouseId', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'dateFrom', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'dateTo', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'q', in: 'query', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'CSV-файл', content: new OA\MediaType(mediaType: 'text/csv')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function export(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, $this->filterRules(false));

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $dateFrom = self::parseDateFilter($query['dateFrom'] ?? null);
        $dateTo = self::parseDateFilter($query['dateTo'] ?? null);
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            return $this->unprocessable('Поле dateFrom не может быть позже dateTo.');
        }

        $receipts = $this->service->findAll(
            self::stringOrNull($query['status'] ?? null),
            self::intOrNull($query['warehouseId'] ?? null),
            $dateFrom,
            $dateTo,
            self::stringOrNull($query['q'] ?? null),
            self::stringOrNull($query['sort'] ?? null),
            self::stringOrNull($query['order'] ?? null),
        );
        $presenter = $this->presenter();
        $rows = [];
        foreach ($receipts as $receipt) {
            $data = $presenter->present($receipt);
            $rows[] = [
                'number' => $data['number'],
                'date' => $data['date'],
                'warehouse' => $data['warehouseName'] ?? '',
                'status' => $data['status'],
                'itemsCount' => count($data['items']),
                'totalQuantity' => $data['totalQuantity'],
                'totalAmount' => $data['totalAmount'],
                'totalVat' => $data['totalVat'],
            ];
        }
        $columns = ['number', 'date', 'warehouse', 'status', 'itemsCount', 'totalQuantity', 'totalAmount', 'totalVat'];
        $contents = "\xEF\xBB\xBF" . $this->exportService->formatRows($rows, $columns, 'csv');

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($contents);

        return $response
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="stock-receipts.csv"')
            ->withHeader('Content-Length', (string) strlen($contents));
    }

    #[OA\Get(
        path: '/stock/receipts/next-number',
        summary: 'Следующий номер приёмки без расхода счётчика',
        tags: ['Inventory'],
        parameters: [
            new OA\Parameter(name: 'date', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Следующий номер'),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function nextNumber(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $date = isset($query['date']) && $query['date'] !== ''
            ? new DateTimeImmutable((string) $query['date'], new DateTimeZone('UTC'))
            : null;

        try {
            $number = $this->service->previewNextNumber($date);
        } catch (DocumentNumberingException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: $exception->getHttpStatus());
        }

        return $this->responseFactory->success(['number' => $number]);
    }

    #[OA\Get(
        path: '/stock/receipts/{id}',
        summary: 'Карточка приёмки',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Данные приёмки'),
            new OA\Response(response: 404, description: 'Приёмка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $receipt = $this->service->findById($id);
        if ($receipt === null) {
            return $this->responseFactory->notFound(StockReceiptNotFoundException::forId($id)->getMessage());
        }

        return $this->responseFactory->success($receipt, $this->presenter());
    }

    #[OA\Patch(
        path: '/stock/receipts/{id}',
        summary: 'Изменить черновик приёмки',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'number', type: 'string', nullable: true),
                new OA\Property(property: 'date', type: 'string', format: 'date'),
                new OA\Property(property: 'warehouseId', type: 'integer'),
                new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                new OA\Property(property: 'comment', type: 'string', nullable: true),
                new OA\Property(property: 'items', type: 'array', items: new OA\Items(type: 'object')),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Приёмка обновлена'),
            new OA\Response(response: 404, description: 'Приёмка/товар/склад/контрагент не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Приёмка проведена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $rules = $this->updateRules($data);
        if ($rules === []) {
            return $this->unprocessable('Нет полей для обновления.');
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $receipt = $this->service->updateDraft($id, $data);
        } catch (StockReceiptNotFoundException|ProductNotFoundException|WarehouseNotFoundException|CounterpartyNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (StockReceiptNotEditableException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::CONFLICT);
        } catch (DocumentNumberingException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: $exception->getHttpStatus());
        } catch (StockReceiptNumberConflictException|InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory->success($receipt, $this->presenter());
    }

    #[OA\Delete(
        path: '/stock/receipts/{id}',
        summary: 'Удалить черновик приёмки',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Приёмка удалена'),
            new OA\Response(response: 404, description: 'Приёмка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Приёмка проведена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->deleteDraft($id);
        } catch (StockReceiptNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (StockReceiptNotEditableException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    #[OA\Post(
        path: '/stock/receipts/{id}/post',
        summary: 'Провести приёмку и создать приходные движения',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Приёмка проведена'),
            new OA\Response(response: 404, description: 'Приёмка/товар/склад не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function post(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            $receipt = $this->service->post($id, $this->currentUserId($request));
        } catch (StockReceiptNotFoundException|ProductNotFoundException|WarehouseNotFoundException|CounterpartyNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (StockReceiptNotEditableException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory->success($receipt, $this->presenter());
    }

    /**
     * @return array<string, list<RuleInterface>>
     */
    private function filterRules(bool $withPagination = true): array
    {
        $rules = [
            'status' => [new In(StockReceiptStatus::values(), skipOnEmpty: true)],
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'dateFrom' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'dateTo' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'q' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'sort' => [new In(self::SORT_FIELDS, skipOnEmpty: true)],
            'order' => [new In(['asc', 'desc'], skipOnEmpty: true)],
        ];
        if ($withPagination) {
            $rules = [...PaginationParams::rules(), ...$rules];
        }

        return $rules;
    }

    /**
     * @return array<string, list<RuleInterface>>
     */
    private function createRules(): array
    {
        return [
            'number' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'warehouseId' => [new Required(), new Integer(min: 1)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'comment' => [new StringValue(skipOnEmpty: true), new Length(max: 5000, skipOnEmpty: true)],
            'items' => [
                new Required(),
                ...$this->itemsRules(),
            ],
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, list<RuleInterface>>
     */
    private function updateRules(array $data): array
    {
        $rules = [];
        if (array_key_exists('number', $data)) {
            $rules['number'] = [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)];
        }
        if (array_key_exists('date', $data)) {
            $rules['date'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('warehouseId', $data)) {
            $rules['warehouseId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('counterpartyId', $data)) {
            $rules['counterpartyId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('comment', $data)) {
            $rules['comment'] = [new StringValue(skipOnEmpty: true), new Length(max: 5000, skipOnEmpty: true)];
        }
        if (array_key_exists('items', $data)) {
            $rules['items'] = $this->itemsRules();
        }

        return $rules;
    }

    /**
     * @return list<RuleInterface>
     */
    private function itemsRules(): array
    {
        return [
            new Count(min: 1, max: 200),
            new Each([
                new Nested([
                    'productId' => [new Required(), new Integer(min: 1)],
                    'quantity' => [new Required(), new Integer(min: 1)],
                    'unitCost' => [new Integer(min: 0, skipOnEmpty: true)],
                    'vatRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
                    'series' => [new StringValue(skipOnEmpty: true), new Length(max: 128, skipOnEmpty: true)],
                    'expiresAt' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
                ]),
            ]),
        ];
    }

    private function presenter(): StockReceiptPresenter
    {
        return new StockReceiptPresenter(
            $this->items,
            $this->warehouses,
            $this->counterparties,
            $this->users,
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        /** @var array<array-key, mixed> $data */
        $data = $request->getParsedBody();

        return is_array($data) ? $data : [];
    }

    private function currentUserId(ServerRequestInterface $request): int
    {
        $userId = $request->getAttribute('userId');

        return is_scalar($userId) && ctype_digit((string) $userId) ? (int) $userId : 0;
    }

    private static function parseDateFilter(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return new DateTimeImmutable((string) $value, new DateTimeZone('UTC'));
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function unprocessable(string $message): ResponseInterface
    {
        return $this->responseFactory->fail($message, httpCode: Status::UNPROCESSABLE_ENTITY);
    }
}
