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
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Inventory\Api\Presenter\PurchaseRequestApprovalPresenter;
use App\Module\Inventory\Api\Presenter\PurchaseRequestItemPresenter;
use App\Module\Inventory\Api\Presenter\PurchaseRequestPresenter;
use App\Module\Inventory\Domain\Entity\PurchaseRequest;
use App\Module\Inventory\Domain\Enum\PurchasePriority;
use App\Module\Inventory\Domain\Enum\PurchaseRequestStatus;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestApprovalException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestForbiddenException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestInvalidTransitionException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestSelfApprovalException;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Service\PurchaseRequestServiceInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Count;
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
use function ctype_digit;
use function is_array;
use function is_scalar;

final readonly class PurchaseRequestController
{
    private const JUSTIFICATION_MAX = 10000;
    private const NOTE_MAX = 1000;
    private const COMMENT_MAX = 2000;

    public function __construct(
        private PurchaseRequestServiceInterface $requests,
        private UserRepositoryInterface $users,
        private DepartmentRepositoryInterface $departments,
        private ProjectRepositoryInterface $projects,
        private ProductRepositoryInterface $products,
        private RbacServiceInterface $rbacService,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/purchase-requests',
        summary: 'Список заявок на закупку',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}. Сортировка id ASC.',
        tags: ['Inventory'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: PurchaseRequestStatus::class)),
            new OA\Parameter(name: 'mine', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Только мои заявки (1|0)'),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Поиск по номеру и обоснованию'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка заявок'),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'status' => [new In(PurchaseRequestStatus::values(), skipOnEmpty: true)],
            'mine' => [new BooleanValue(skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->requests->findPage(
            PaginationParams::fromQuery($query),
            isset($query['status']) && $query['status'] !== '' ? (string) $query['status'] : null,
            self::boolOrNull($query, 'mine'),
            $this->currentUserId($request),
            isset($query['search']) && $query['search'] !== '' ? (string) $query['search'] : null,
        );

        return $this->responseFactory->paginated($page, $this->presenter());
    }

    #[OA\Post(
        path: '/purchase-requests',
        summary: 'Создать заявку на закупку',
        description: 'Заявка создаётся в статусе new и не содержит склада, желаемой даты и поставщика. Поддерживает Idempotency-Key.',
        tags: ['Inventory'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['items'],
                properties: [
                    new OA\Property(property: 'priority', type: 'string', enum: ['low', 'normal', 'high', 'urgent'], example: 'normal'),
                    new OA\Property(property: 'justification', type: 'string', nullable: true),
                    new OA\Property(property: 'departmentId', type: 'integer', nullable: true),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true),
                    new OA\Property(property: 'currency', type: 'string', example: 'RUB'),
                    new OA\Property(
                        property: 'items',
                        type: 'array',
                        items: new OA\Items(
                            properties: [
                                new OA\Property(property: 'productId', type: 'integer'),
                                new OA\Property(property: 'quantity', type: 'integer', minimum: 1),
                                new OA\Property(property: 'unit', type: 'string', nullable: true, description: 'По умолчанию — единица товара'),
                                new OA\Property(property: 'estimatedUnitPrice', type: 'integer', minimum: 0, description: 'Оценочная цена в копейках; если не передана — себестоимость товара'),
                                new OA\Property(property: 'vatRate', type: 'integer', nullable: true, description: 'Ставка НДС; если поле не передано — ставка из карточки товара, явный null — без НДС'),
                                new OA\Property(property: 'note', type: 'string', nullable: true),
                            ],
                            type: 'object',
                        ),
                    ),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Заявка создана'),
            new OA\Response(response: 404, description: 'Товар/отдел/проект не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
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

        $departmentId = self::nullableInt($data['departmentId'] ?? null);
        $projectId = self::nullableInt($data['projectId'] ?? null);

        if ($departmentId !== null && $this->departments->findById($departmentId) === null) {
            return $this->responseFactory->notFound("Department with id {$departmentId} not found.");
        }
        if ($projectId !== null && $this->projects->findById($projectId) === null) {
            return $this->responseFactory->notFound("Project with id {$projectId} not found.");
        }

        try {
            $requestEntity = $this->requests->create(
                requestedByUserId: $this->currentUserId($request),
                priority: isset($data['priority']) && $data['priority'] !== ''
                    ? (string) $data['priority']
                    : PurchasePriority::NORMAL->value,
                justification: self::nullableString($data['justification'] ?? null),
                departmentId: $departmentId,
                projectId: $projectId,
                currency: isset($data['currency']) && $data['currency'] !== '' ? (string) $data['currency'] : 'RUB',
                items: $this->itemsFromBody($data),
            );
        } catch (ProductNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory
            ->success($this->presentDetail($requestEntity))
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/purchase-requests/{id}',
        summary: 'Изменить заявку на закупку',
        description: 'Разрешено автору или admin, только в статусе new и пока ни один шаг согласования не решён. Позиции заменяются целиком, итог пересчитывается.',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'priority', type: 'string', enum: ['low', 'normal', 'high', 'urgent']),
                    new OA\Property(property: 'justification', type: 'string', nullable: true),
                    new OA\Property(property: 'departmentId', type: 'integer', nullable: true),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true),
                    new OA\Property(property: 'currency', type: 'string', example: 'RUB'),
                    new OA\Property(
                        property: 'items',
                        type: 'array',
                        items: new OA\Items(
                            properties: [
                                new OA\Property(property: 'productId', type: 'integer'),
                                new OA\Property(property: 'quantity', type: 'integer', minimum: 1),
                                new OA\Property(property: 'unit', type: 'string', nullable: true),
                                new OA\Property(property: 'estimatedUnitPrice', type: 'integer', minimum: 0, description: 'Если не передана — себестоимость товара'),
                                new OA\Property(property: 'vatRate', type: 'integer', nullable: true, description: 'Если поле не передано — ставка из карточки товара'),
                                new OA\Property(property: 'note', type: 'string', nullable: true),
                            ],
                            type: 'object',
                        ),
                    ),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Заявка обновлена'),
            new OA\Response(response: 403, description: 'Только автор или admin', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Заявка/товар/отдел/проект не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Заявка уже согласована/решение принято', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $rules = [];
        if (array_key_exists('priority', $data)) {
            $rules['priority'] = [new In(PurchasePriority::values())];
        }
        if (array_key_exists('justification', $data)) {
            $rules['justification'] = [
                new StringValue(skipOnEmpty: true),
                new Length(max: self::JUSTIFICATION_MAX, skipOnEmpty: true),
            ];
        }
        if (array_key_exists('departmentId', $data)) {
            $rules['departmentId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('projectId', $data)) {
            $rules['projectId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('currency', $data)) {
            $rules['currency'] = [new In(['RUB', 'USD', 'EUR'])];
        }
        if (array_key_exists('items', $data)) {
            $rules['items'] = $this->itemsRules();
        }

        if ($rules === []) {
            return $this->unprocessable('No fields to update.');
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $current = $this->requests->findById($id);
        if ($current === null) {
            return $this->responseFactory->notFound(PurchaseRequestNotFoundException::forId($id)->getMessage());
        }

        $departmentId = array_key_exists('departmentId', $data)
            ? self::nullableInt($data['departmentId'])
            : $current->getDepartmentId();
        $projectId = array_key_exists('projectId', $data)
            ? self::nullableInt($data['projectId'])
            : $current->getProjectId();

        if ($departmentId !== null && $this->departments->findById($departmentId) === null) {
            return $this->responseFactory->notFound("Department with id {$departmentId} not found.");
        }
        if ($projectId !== null && $this->projects->findById($projectId) === null) {
            return $this->responseFactory->notFound("Project with id {$projectId} not found.");
        }

        try {
            $requestEntity = $this->requests->update(
                id: $id,
                actorUserId: $this->currentUserId($request),
                isAdmin: $this->isAdmin($request),
                priority: array_key_exists('priority', $data)
                    ? (string) $data['priority']
                    : $current->getPriority()->value,
                justification: array_key_exists('justification', $data)
                    ? self::nullableString($data['justification'])
                    : $current->getJustification(),
                departmentId: $departmentId,
                projectId: $projectId,
                currency: array_key_exists('currency', $data)
                    ? (string) $data['currency']
                    : $current->getCurrency(),
                items: array_key_exists('items', $data) ? $this->itemsFromBody($data) : null,
            );
        } catch (PurchaseRequestNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (PurchaseRequestForbiddenException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::FORBIDDEN);
        } catch (ProductNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (PurchaseRequestInvalidTransitionException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory->success($this->presentDetail($requestEntity));
    }

    #[OA\Delete(
        path: '/purchase-requests/{id}',
        summary: 'Удалить заявку на закупку',
        description: 'Разрешено автору или admin, только в статусе new, без принятых решений и закупленных позиций.',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Заявка удалена'),
            new OA\Response(response: 403, description: 'Только автор или admin', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Заявка уже согласована/решение принято', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            $this->requests->delete($id, $this->currentUserId($request), $this->isAdmin($request));
        } catch (PurchaseRequestNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (PurchaseRequestForbiddenException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::FORBIDDEN);
        } catch (PurchaseRequestInvalidTransitionException $exception) {
            return $this->conflict($exception->getMessage());
        }

        return $this->responseFactory->success();
    }

    #[OA\Get(
        path: '/purchase-requests/approval-queue',
        summary: 'Очередь заявок на закупку на согласовании',
        description: 'Заявки в статусе new, созданные не текущим пользователем (self-approval запрещён).',
        tags: ['Inventory'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница очереди согласования'),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function approvalQueue(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, PaginationParams::rules());

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->requests->findApprovalQueue(
            PaginationParams::fromQuery($query),
            $this->currentUserId($request),
        );

        return $this->responseFactory->paginated($page, $this->presenter());
    }

    #[OA\Get(
        path: '/purchase-requests/{id}',
        summary: 'Карточка заявки на закупку',
        description: 'Поля заявки + items + approvals.',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Данные заявки'),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $request = $this->requests->findById($id);
        if ($request === null) {
            return $this->responseFactory->notFound(PurchaseRequestNotFoundException::forId($id)->getMessage());
        }

        return $this->responseFactory->success($this->presentDetail($request));
    }

    #[OA\Post(
        path: '/purchase-requests/{id}/approve',
        summary: 'Согласовать заявку на закупку',
        description: 'Согласовать может пользователь с правом purchase-request/approve, кроме автора заявки.',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'comment', type: 'string', nullable: true),
            ], type: 'object'),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Заявка согласована'),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Self-approval или неверный статус', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function approve(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        return $this->decide($id, $request, approve: true);
    }

    #[OA\Post(
        path: '/purchase-requests/{id}/reject',
        summary: 'Отклонить заявку на закупку',
        description: 'Комментарий обязателен. Отклонить может пользователь с правом purchase-request/reject, кроме автора.',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['comment'],
                properties: [new OA\Property(property: 'comment', type: 'string')],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Заявка отклонена'),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Self-approval или неверный статус', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function reject(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        return $this->decide($id, $request, approve: false);
    }

    #[OA\Post(
        path: '/purchase-requests/{id}/cancel',
        summary: 'Отменить заявку на закупку',
        description: 'Отмена возможна до начала закупки (procuredQuantity = 0).',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Заявка отменена'),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Неверный статус или закупка уже начата', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function cancel(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            $requestEntity = $this->requests->cancel($id, $this->currentUserId($request));
        } catch (PurchaseRequestNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (PurchaseRequestInvalidTransitionException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory->success($this->presentDetail($requestEntity));
    }

    private function decide(int $id, ServerRequestInterface $request, bool $approve): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'comment' => $approve
                ? [new StringValue(skipOnEmpty: true), new Length(max: self::COMMENT_MAX, skipOnEmpty: true)]
                : [new Required(), new StringValue(), new Length(min: 1, max: self::COMMENT_MAX)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $comment = self::nullableString($data['comment'] ?? null) ?? '';

        if (!$approve && $comment === '') {
            return $this->unprocessable('Comment is required when rejecting a purchase request.');
        }

        try {
            $requestEntity = $approve
                ? $this->requests->approve($id, $this->currentUserId($request), $comment)
                : $this->requests->reject($id, $this->currentUserId($request), $comment);
        } catch (PurchaseRequestNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (PurchaseRequestSelfApprovalException|PurchaseRequestApprovalException|PurchaseRequestInvalidTransitionException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory->success($this->presentDetail($requestEntity));
    }

    /**
     * @return array<string, list<RuleInterface>>
     */
    private function createRules(): array
    {
        return [
            'priority' => [new In(PurchasePriority::values(), skipOnEmpty: true)],
            'justification' => [new StringValue(skipOnEmpty: true), new Length(max: self::JUSTIFICATION_MAX, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'currency' => [new In(['RUB', 'USD', 'EUR'], skipOnEmpty: true)],
            'items' => [
                new Required(),
                ...$this->itemsRules(),
            ],
        ];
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
                    'unit' => [new StringValue(skipOnEmpty: true), new Length(min: 1, max: 16, skipOnEmpty: true)],
                    'estimatedUnitPrice' => [new Integer(min: 0, skipOnEmpty: true)],
                    'vatRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
                    'note' => [new StringValue(skipOnEmpty: true), new Length(max: self::NOTE_MAX, skipOnEmpty: true)],
                ]),
            ]),
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<array{
     *     productId: int,
     *     quantity: int,
     *     unit: ?string,
     *     estimatedUnitPrice: ?int,
     *     vatRate: ?int,
     *     vatRateProvided: bool,
     *     note: ?string
     * }>
     */
    private function itemsFromBody(array $data): array
    {
        $items = [];
        foreach ((array) ($data['items'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $items[] = [
                'productId' => (int) $row['productId'],
                'quantity' => (int) $row['quantity'],
                'unit' => self::nullableString($row['unit'] ?? null),
                // null — цена и ставка не переданы: сервис возьмёт их из карточки товара.
                'estimatedUnitPrice' => self::nullableInt($row['estimatedUnitPrice'] ?? null),
                'vatRate' => self::nullableInt($row['vatRate'] ?? null),
                'vatRateProvided' => array_key_exists('vatRate', $row),
                'note' => self::nullableString($row['note'] ?? null),
            ];
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDetail(PurchaseRequest $request): array
    {
        $id = (int) $request->getId();

        return $this->presenter()->presentDetail(
            $request,
            $this->requests->findItems($id),
            $this->requests->findApprovals($id),
        );
    }

    private function presenter(): PurchaseRequestPresenter
    {
        return new PurchaseRequestPresenter(
            $this->users,
            $this->departments,
            $this->projects,
            new PurchaseRequestItemPresenter($this->products),
            new PurchaseRequestApprovalPresenter($this->users),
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

    private function isAdmin(ServerRequestInterface $request): bool
    {
        $userId = $this->currentUserId($request);

        return $userId > 0 && $this->rbacService->userHasAnyRole((string) $userId, ['admin']);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function boolOrNull(array $data, string $key): ?bool
    {
        if (!array_key_exists($key, $data) || $data[$key] === '') {
            return null;
        }

        return filter_var($data[$key], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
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
