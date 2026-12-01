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
use App\Module\Inventory\Api\Presenter\PurchaseBatchItemPresenter;
use App\Module\Inventory\Api\Presenter\PurchaseBatchPresenter;
use App\Module\Inventory\Domain\Entity\PurchaseBatch;
use App\Module\Inventory\Domain\Enum\PurchaseBatchKind;
use App\Module\Inventory\Domain\Enum\PurchaseBatchStatus;
use App\Module\Inventory\Domain\Exception\PurchaseBatchEmailException;
use App\Module\Inventory\Domain\Exception\PurchaseBatchNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestInvalidTransitionException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestItemNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestNotProcurableException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestOverProcurementException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseRequestRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use App\Module\Inventory\Domain\Service\PurchaseBatchServiceInterface;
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
use Yiisoft\Validator\Rule\Email;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Nested;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function ctype_digit;
use function is_array;
use function is_scalar;
use function strlen;

final readonly class PurchaseBatchController
{
    private const NOTES_MAX = 5000;

    public function __construct(
        private PurchaseBatchServiceInterface $batches,
        private UserRepositoryInterface $users,
        private WarehouseRepositoryInterface $warehouses,
        private CounterpartyRepositoryInterface $counterparties,
        private PurchaseRequestRepositoryInterface $requests,
        private ProductRepositoryInterface $products,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
    ) {
    }

    #[OA\Get(
        path: '/purchase-batches',
        summary: 'Список партий закупок',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}. Сортировка id ASC.',
        tags: ['Inventory'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: PurchaseBatchStatus::class)),
            new OA\Parameter(name: 'warehouseId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'supplierId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'buyerId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Поиск по номеру и примечанию'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка партий'),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'status' => [new In(PurchaseBatchStatus::values(), skipOnEmpty: true)],
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'supplierId' => [new Integer(min: 1, skipOnEmpty: true)],
            'buyerId' => [new Integer(min: 1, skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->batches->findPage(
            PaginationParams::fromQuery($query),
            isset($query['status']) && $query['status'] !== '' ? (string) $query['status'] : null,
            self::nullableInt($query['warehouseId'] ?? null),
            self::nullableInt($query['supplierId'] ?? null),
            self::nullableInt($query['buyerId'] ?? null),
            isset($query['search']) && $query['search'] !== '' ? (string) $query['search'] : null,
        );

        return $this->responseFactory->paginated($page, $this->presenter());
    }

    #[OA\Post(
        path: '/purchase-batches',
        summary: 'Создать партию закупки',
        description: 'Собирается из позиций согласованных заявок. Склад опционален: если активный склад один — подставляется автоматически. Поставщик опционален. Поддерживает Idempotency-Key.',
        tags: ['Inventory'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['items'],
                properties: [
                    new OA\Property(property: 'kind', type: 'string', enum: ['purchase', 'rfq'], example: 'purchase'),
                    new OA\Property(property: 'warehouseId', type: 'integer', nullable: true),
                    new OA\Property(property: 'desiredDate', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'supplierId', type: 'integer', nullable: true),
                    new OA\Property(property: 'notes', type: 'string', nullable: true),
                    new OA\Property(
                        property: 'items',
                        type: 'array',
                        items: new OA\Items(
                            properties: [
                                new OA\Property(property: 'purchaseRequestItemId', type: 'integer'),
                                new OA\Property(property: 'quantity', type: 'integer', minimum: 1),
                            ],
                            type: 'object',
                        ),
                    ),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Партия создана'),
            new OA\Response(response: 404, description: 'Позиция заявки/склад/поставщик не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Заявка не согласована', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Превышено количество или ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'kind' => [new In(PurchaseBatchKind::values(), skipOnEmpty: true)],
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'desiredDate' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'supplierId' => [new Integer(min: 1, skipOnEmpty: true)],
            'notes' => [new StringValue(skipOnEmpty: true), new Length(max: self::NOTES_MAX, skipOnEmpty: true)],
            'items' => [
                new Required(),
                new Count(min: 1, max: 200),
                new Each([
                    new Nested([
                        'purchaseRequestItemId' => [new Required(), new Integer(min: 1)],
                        'quantity' => [new Required(), new Integer(min: 1)],
                    ]),
                ]),
            ],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $batch = $this->batches->create(
                buyerId: $this->currentUserId($request),
                kind: isset($data['kind']) && $data['kind'] !== ''
                    ? (string) $data['kind']
                    : PurchaseBatchKind::PURCHASE->value,
                warehouseId: self::nullableInt($data['warehouseId'] ?? null),
                desiredDate: isset($data['desiredDate']) && $data['desiredDate'] !== ''
                    ? new DateTimeImmutable((string) $data['desiredDate'], new DateTimeZone('UTC'))
                    : null,
                supplierId: self::nullableInt($data['supplierId'] ?? null),
                notes: self::nullableString($data['notes'] ?? null),
                items: $this->itemsFromBody($data),
            );
        } catch (
            PurchaseRequestItemNotFoundException
            | PurchaseRequestNotFoundException
            | WarehouseNotFoundException
            | CounterpartyNotFoundException $exception
        ) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (PurchaseRequestNotProcurableException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (PurchaseRequestOverProcurementException $exception) {
            return $this->unprocessable($exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory
            ->success($this->presentDetail($batch))
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/purchase-batches/{id}',
        summary: 'Карточка партии закупки',
        description: 'Поля партии + items + requests (история заявок).',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Данные партии'),
            new OA\Response(response: 404, description: 'Партия не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $batch = $this->batches->findById($id);
        if ($batch === null) {
            return $this->responseFactory->notFound(PurchaseBatchNotFoundException::forId($id)->getMessage());
        }

        return $this->responseFactory->success($this->presentDetail($batch));
    }

    #[OA\Get(
        path: '/purchase-batches/{id}/pdf',
        summary: 'Скачать партию закупки в PDF',
        description: 'Формирует PDF из партии и переводит черновик в статус pdf_generated. Поставщик не обязателен.',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'PDF-документ', content: new OA\MediaType(mediaType: 'application/pdf')),
            new OA\Response(response: 404, description: 'Партия не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function pdf(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $pdf = $this->batches->generatePdf($id);
        } catch (PurchaseBatchNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($pdf->contents);

        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Length', (string) strlen($pdf->contents))
            ->withHeader('Content-Disposition', 'attachment; filename="' . $pdf->fileName . '"');
    }

    #[OA\Post(
        path: '/purchase-batches/{id}/email',
        summary: 'Отправить PDF партии закупки по email',
        description: 'Получатель — явный `recipient` или e-mail поставщика. Формирует PDF и отправляет его вложением через MAILER_DSN. Статус sent автоматически не ставится. Поддерживает Idempotency-Key.',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'recipient', type: 'string', format: 'email', nullable: true, description: 'Адрес получателя; если пуст — e-mail поставщика'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'PDF отправлен'),
            new OA\Response(response: 404, description: 'Партия не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Получатель не указан/некорректен или ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 502, description: 'Ошибка почтового транспорта', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function email(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'recipient' => [
                new StringValue(skipOnEmpty: true),
                new Email(skipOnEmpty: true),
                new Length(max: 255, skipOnEmpty: true),
            ],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $recipient = self::nullableString($data['recipient'] ?? null);

        try {
            $usedRecipient = $this->batches->sendEmail($id, $recipient, $this->currentUserId($request));
        } catch (PurchaseBatchNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (PurchaseBatchEmailException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: $exception->isDeliveryFailure() ? Status::BAD_GATEWAY : Status::UNPROCESSABLE_ENTITY,
            );
        }

        $batch = $this->batches->findById($id);
        if ($batch === null) {
            return $this->responseFactory->notFound(PurchaseBatchNotFoundException::forId($id)->getMessage());
        }

        $data = $this->presentDetail($batch);
        $data['emailRecipient'] = $usedRecipient;

        return $this->responseFactory->success($data);
    }

    #[OA\Post(
        path: '/purchase-batches/{id}/mark-sent',
        summary: 'Отметить партию отправленной вручную',
        description: 'Фиксирует sent_at и статус sent. Автоматическая отправка не выполняется. Поддерживает Idempotency-Key.',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Партия отправлена'),
            new OA\Response(response: 404, description: 'Партия не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Партия уже отправлена/закрыта/отменена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function markSent(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        try {
            $batch = $this->batches->markSent($id, $this->currentUserId($request));
        } catch (PurchaseBatchNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (PurchaseRequestInvalidTransitionException $exception) {
            return $this->conflict($exception->getMessage());
        }

        return $this->responseFactory->success($this->presentDetail($batch));
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<array{purchaseRequestItemId: int, quantity: int}>
     */
    private function itemsFromBody(array $data): array
    {
        $items = [];
        foreach ((array) ($data['items'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $items[] = [
                'purchaseRequestItemId' => (int) $row['purchaseRequestItemId'],
                'quantity' => (int) $row['quantity'],
            ];
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDetail(PurchaseBatch $batch): array
    {
        $id = (int) $batch->getId();

        return $this->presenter()->presentDetail(
            $batch,
            $this->batches->findItems($id),
            $this->batches->findRequestLinks($id),
        );
    }

    private function presenter(): PurchaseBatchPresenter
    {
        return new PurchaseBatchPresenter(
            $this->users,
            $this->warehouses,
            $this->counterparties,
            $this->requests,
            new PurchaseBatchItemPresenter($this->products),
        );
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

    private function currentUserId(ServerRequestInterface $request): int
    {
        $userId = $request->getAttribute('userId');

        return is_scalar($userId) && ctype_digit((string) $userId) ? (int) $userId : 0;
    }

    private static function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function conflict(string $message): ResponseInterface
    {
        return $this->responseFactory->fail($message, httpCode: Status::CONFLICT);
    }

    private function unprocessable(string $message): ResponseInterface
    {
        return $this->responseFactory->fail($message, httpCode: Status::UNPROCESSABLE_ENTITY);
    }
}
