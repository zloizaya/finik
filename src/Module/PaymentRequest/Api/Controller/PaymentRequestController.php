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

namespace App\Module\PaymentRequest\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\PaymentRequest\Api\Presenter\PaymentRequestApprovalPresenter;
use App\Module\PaymentRequest\Api\Presenter\PaymentRequestPresenter;
use App\Module\PaymentRequest\Application\Service\ApprovalNotifier;
use App\Module\PaymentRequest\Domain\Enum\PaymentApprovalStatus;
use App\Module\PaymentRequest\Domain\Enum\PaymentRequestStatus;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestApprovalException;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestInvalidTransitionException;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestNotFoundException;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestPaymentException;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestApprovalRepositoryInterface;
use App\Module\PaymentRequest\Domain\Service\ApprovalTokenServiceInterface;
use App\Module\PaymentRequest\Domain\Service\PaymentRequestServiceInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\RuleInterface;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function array_values;
use function ctype_digit;
use function in_array;
use function intval;
use function is_array;
use function is_scalar;

final readonly class PaymentRequestController
{
    private const DESCRIPTION_MAX = 10000;

    public function __construct(
        private PaymentRequestServiceInterface $requests,
        private PaymentRequestApprovalRepositoryInterface $approvals,
        private ProjectRepositoryInterface $projectRepository,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private WalletRepositoryInterface $walletRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private UserRepositoryInterface $userRepository,
        private ApprovalTokenServiceInterface $tokens,
        private ApprovalNotifier $notifier,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/payment-requests',
        summary: 'Список заявок на оплату',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}; у каждой заявки поле trafficLight (см. светофор бюджета).',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: PaymentRequestStatus::class), description: 'Фильтр по статусу заявки'),
            new OA\Parameter(name: 'projectId', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Фильтр по проекту'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка заявок'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'status' => [new In(PaymentRequestStatus::values(), skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $allowedIds = $request->getAttribute('allowedProjectIds');

        $page = $this->requests->findPage(
            PaginationParams::fromQuery($query),
            isset($query['status']) && $query['status'] !== '' ? (string) $query['status'] : null,
            isset($query['projectId']) && $query['projectId'] !== '' ? (int) $query['projectId'] : null,
            is_array($allowedIds) ? array_values(array_map(intval(...), $allowedIds)) : null,
        );

        return $this->responseFactory->paginated($page, $this->presenter());
    }

    #[OA\Post(
        path: '/payment-requests',
        summary: 'Создать заявку на оплату',
        description: 'Создаётся в статусе draft. Превью светофора — GET /payment-requests/traffic-light-preview.',
        tags: ['PaymentRequest'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['amount', 'currency', 'dueDate'],
                properties: [
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, description: 'Сумма в копейках'),
                    new OA\Property(property: 'currency', type: 'string', example: 'RUB', description: 'Валюта: RUB|USD|EUR'),
                    new OA\Property(property: 'dueDate', type: 'string', format: 'date', example: '2026-12-01'),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true),
                    new OA\Property(property: 'budgetId', type: 'integer', nullable: true, description: 'Бюджет для светофора'),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                    new OA\Property(property: 'walletId', type: 'integer', nullable: true),
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Заявка создана'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $result = $this->validator->validate($data, $this->createRules());

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $requestEntity = $this->requests->create(
                (int) $data['amount'],
                (string) $data['currency'],
                $this->parseDate((string) $data['dueDate']),
                $this->currentUserId($request),
                $this->nullablePositiveInt($data['projectId'] ?? null),
                $this->nullablePositiveInt($data['budgetId'] ?? null),
                $this->nullablePositiveInt($data['counterpartyId'] ?? null),
                $this->nullablePositiveInt($data['walletId'] ?? null),
                $this->nullablePositiveInt($data['categoryId'] ?? null),
                $this->nullableString($data['description'] ?? null),
            );
        } catch (\InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory
            ->success($requestEntity, $this->presenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/payment-requests/traffic-light-preview',
        summary: 'Превью светофора бюджета',
        description: 'Расчёт состояния бюджета (green/yellow/red) для предполагаемой заявки без её сохранения.',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'amount', in: 'query', required: true, schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Сумма заявки в копейках'),
            new OA\Parameter(name: 'budgetId', in: 'query', required: true, schema: new OA\Schema(type: 'integer', minimum: 1), description: 'ID бюджета'),
            new OA\Parameter(name: 'dueDate', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-12-01'), description: 'Дата платежа (на неё идёт расчёт)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Состояние светофора'),
            new OA\Response(response: 404, description: 'Бюджет не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function trafficLightPreview(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, $this->previewRules());

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $light = $this->requests->previewTrafficLight(
                (int) $query['amount'],
                (int) $query['budgetId'],
                $this->parseDate((string) $query['dueDate']),
            );
        } catch (PaymentRequestPaymentException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        return $this->responseFactory->success($light->toArray());
    }

    #[OA\Get(
        path: '/payment-requests/{id}',
        summary: 'Получить заявку по id',
        description: 'Детальная карточка: поля заявки + approvals (шаги согласования) + trafficLight.',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Заявка найдена'),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $requestEntity = $this->requests->findById($id);

        if ($requestEntity === null) {
            return $this->responseFactory->notFound('Payment request not found.');
        }

        /** @var list<array<string, mixed>> $approvals */
        $approvals = (new CollectionPresenter(
            new PaymentRequestApprovalPresenter($this->userRepository),
        ))->present($this->approvals->findByRequest($id));

        // Ссылка-токен видна только самому согласующему (шаг pending):
        // токен = право решения, чужие ссылки не отдаются.
        $currentUserId = (string) ($request->getAttribute('userId') ?? '');
        foreach ($approvals as $index => $approval) {
            $approvals[$index]['approvalUrl'] = null;
            if (
                ($approval['status'] ?? null) !== PaymentApprovalStatus::PENDING->value
                || ($approval['approverId'] ?? null) !== $currentUserId
            ) {
                continue;
            }

            $token = $this->tokens->findActive($id, (int) $approval['approverId']);
            $approvals[$index]['approvalUrl'] = $token === null
                ? null
                : $this->notifier->approvalUrl($token->getToken());
        }

        return $this->responseFactory->success(
            $this->presenter()->presentDetail($requestEntity, $approvals),
        );
    }

    #[OA\Patch(
        path: '/payment-requests/{id}',
        summary: 'Обновить заявку на оплату',
        description: 'Редактируется только draft-заявка; присутствующие в теле поля применяются, null очищает nullable-поле.',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1),
                    new OA\Property(property: 'currency', type: 'string', example: 'RUB'),
                    new OA\Property(property: 'dueDate', type: 'string', format: 'date'),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true),
                    new OA\Property(property: 'budgetId', type: 'integer', nullable: true),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                    new OA\Property(property: 'walletId', type: 'integer', nullable: true),
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Заявка обновлена'),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Нельзя редактировать заявку вне статуса draft', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $rules = $this->updateRules($data);

        if ($rules === []) {
            return $this->unprocessable('Nothing to update: no fields provided.');
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $changes = [];
        foreach ($rules as $key => $_) {
            $changes[$key] = $data[$key];
        }

        try {
            $requestEntity = $this->requests->update($id, $changes);
        } catch (PaymentRequestNotFoundException) {
            return $this->responseFactory->notFound('Payment request not found.');
        } catch (PaymentRequestInvalidTransitionException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (\InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory->success($requestEntity, $this->presenter());
    }

    #[OA\Delete(
        path: '/payment-requests/{id}',
        summary: 'Удалить заявку на оплату',
        description: 'Удаление только в статусах draft|pending|rejected|cancelled.',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Заявка удалена'),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Удаление невозможно в текущем статусе', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->requests->delete($id);
        } catch (PaymentRequestNotFoundException) {
            return $this->responseFactory->notFound('Payment request not found.');
        } catch (PaymentRequestInvalidTransitionException $exception) {
            return $this->conflict($exception->getMessage());
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/payment-requests/{id}/submit',
        summary: 'Отправить заявку на согласование',
        description: 'draft → pending. Строит шаги согласования по подходящему маршруту; без маршрута — авто-согласование.',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Заявка отправлена на согласование'),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Недопустимый переход', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function submit(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $requestEntity = $this->requests->submit($id);
        } catch (PaymentRequestNotFoundException) {
            return $this->responseFactory->notFound('Payment request not found.');
        } catch (PaymentRequestInvalidTransitionException $exception) {
            return $this->conflict($exception->getMessage());
        }

        return $this->responseFactory->success($requestEntity, $this->presenter());
    }

    #[OA\Post(
        path: '/payment-requests/{id}/resend-approval',
        summary: 'Повторно отправить ссылки-токены внешнего согласования',
        description: 'Только для pending-заявки: прежние токены аннулируются, согласующим текущего шага заново создаются in-app/email-уведомления со свежими ссылками.',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Ссылки отправлены', content: new OA\JsonContent(properties: [new OA\Property(property: 'resent', type: 'integer', description: 'Число согласующих, получивших ссылки')], type: 'object')),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Заявка не в статусе pending или шаг не назначен', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function resendApproval(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $resent = $this->requests->resendExternalApprovals($id);
        } catch (PaymentRequestNotFoundException) {
            return $this->responseFactory->notFound('Payment request not found.');
        } catch (PaymentRequestInvalidTransitionException | PaymentRequestApprovalException $exception) {
            return $this->conflict($exception->getMessage());
        }

        return $this->responseFactory->success(['resent' => $resent]);
    }

    #[OA\Post(
        path: '/payment-requests/{id}/approve',
        summary: 'Согласовать заявку',
        description: 'Согласующий из текущего шага маршрута. При последнем прошедшем шаге заявка получает статус approved.',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки'),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'comment', type: 'string', nullable: true, description: 'Комментарий согласующего'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Шаг согласован'),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Заявка уже решена или согласующий не из текущего шага', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function approve(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        return $this->decide($id, $request, true);
    }

    #[OA\Post(
        path: '/payment-requests/{id}/reject',
        summary: 'Отклонить заявку',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки'),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'comment', type: 'string', nullable: true, description: 'Комментарий отклоняющего'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Заявка отклонена'),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Заявка уже решена или отклоняющий не из текущего шага', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function reject(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        return $this->decide($id, $request, false);
    }

    #[OA\Post(
        path: '/payment-requests/{id}/pay',
        summary: 'Оплатить согласованную заявку',
        description: 'mode=immediate — расходная операция (обязателен walletId, если у заявки его нет); mode=schedule — плановый платёж.',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['mode'],
                properties: [
                    new OA\Property(property: 'mode', type: 'string', enum: ['immediate', 'schedule'], example: 'immediate'),
                    new OA\Property(property: 'walletId', type: 'integer', minimum: 1, nullable: true, description: 'Кошелёк для immediate (если не задан у заявки)'),
                    new OA\Property(property: 'paidAt', type: 'string', format: 'date', nullable: true, description: 'Дата оплаты (по умолчанию — сегодня)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Заявка оплачена'),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Заявка не согласована', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации (кошелёк обязателен)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function pay(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $result = $this->validator->validate($data, $this->payRules());

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $requestEntity = $this->requests->pay(
                $id,
                (string) $data['mode'],
                $this->nullablePositiveInt($data['walletId'] ?? null),
                isset($data['paidAt']) && $data['paidAt'] !== ''
                    ? $this->parseDate((string) $data['paidAt'])
                    : null,
            );
        } catch (PaymentRequestNotFoundException) {
            return $this->responseFactory->notFound('Payment request not found.');
        } catch (PaymentRequestInvalidTransitionException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (PaymentRequestPaymentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory->success($requestEntity, $this->presenter());
    }

    #[OA\Get(
        path: '/payment-requests/{id}/traffic-light',
        summary: 'Светофор бюджета заявки',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Состояние светофора'),
            new OA\Response(response: 404, description: 'Заявка или бюджет не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function trafficLight(#[RouteArgument] int $id): ResponseInterface
    {
        $requestEntity = $this->requests->findById($id);

        if ($requestEntity === null) {
            return $this->responseFactory->notFound('Payment request not found.');
        }

        $light = $this->requests->trafficLight($id);

        return $this->responseFactory->success($light?->toArray());
    }

    /**
     * Общий обработчик approve/reject.
     */
    private function decide(int $id, ServerRequestInterface $request, bool $approve): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $result = $this->validator->validate($data, [
            'comment' => [new StringValue(skipOnEmpty: true), new Length(max: 2000, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $comment = isset($data['comment']) && is_string($data['comment']) ? trim($data['comment']) : '';

        try {
            $requestEntity = $approve
                ? $this->requests->approve($id, $this->currentUserId($request), $comment)
                : $this->requests->reject($id, $this->currentUserId($request), $comment);
        } catch (PaymentRequestNotFoundException) {
            return $this->responseFactory->notFound('Payment request not found.');
        } catch (PaymentRequestApprovalException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (PaymentRequestInvalidTransitionException $exception) {
            return $this->conflict($exception->getMessage());
        }

        return $this->responseFactory->success($requestEntity, $this->presenter());
    }

    /**
     * @return array<string, list<RuleInterface>>
     */
    private function createRules(): array
    {
        return [
            'amount' => [new Required(), new Integer(min: 1)],
            'currency' => [new Required(), new In(['RUB', 'USD', 'EUR'])],
            'dueDate' => [new Required(), new Date(format: 'php:Y-m-d')],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'budgetId' => [new Integer(min: 1, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true), new Length(max: self::DESCRIPTION_MAX, skipOnEmpty: true)],
        ];
    }

    /**
     * Правила update — только для реально переданных ключей.
     *
     * @param array<string, mixed> $data
     * @return array<string, list<RuleInterface>>
     */
    private function updateRules(array $data): array
    {
        $all = $this->createRules();
        $rules = [];

        foreach ($all as $key => $_) {
            if (array_key_exists($key, $data)) {
                $rules[$key] = $all[$key];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, list<RuleInterface>>
     */
    private function previewRules(): array
    {
        return [
            'amount' => [new Required(), new Integer(min: 1)],
            'budgetId' => [new Required(), new Integer(min: 1)],
            'dueDate' => [new Required(), new Date(format: 'php:Y-m-d')],
        ];
    }

    /**
     * @return array<string, list<RuleInterface>>
     */
    private function payRules(): array
    {
        return [
            'mode' => [new Required(), new In(['immediate', 'schedule'])],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'paidAt' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ];
    }

    private function presenter(): PaymentRequestPresenter
    {
        return new PaymentRequestPresenter(
            $this->requests,
            $this->projectRepository,
            $this->counterpartyRepository,
            $this->walletRepository,
            $this->categoryRepository,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function parsedBody(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        if (!is_array($body)) {
            return [];
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    private function nullablePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $result = trim((string) $value);

        if (mb_strlen($result) > self::DESCRIPTION_MAX) {
            throw new \InvalidArgumentException("Description is too long (max " . self::DESCRIPTION_MAX . " symbols).");
        }

        return $result;
    }

    private function currentUserId(ServerRequestInterface $request): int
    {
        $userId = $request->getAttribute('userId');

        return is_scalar($userId) && ctype_digit((string) $userId) ? (int) $userId : 0;
    }

    private function parseDate(string $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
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