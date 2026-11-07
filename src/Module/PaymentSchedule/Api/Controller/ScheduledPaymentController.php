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

namespace App\Module\PaymentSchedule\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\PaymentSchedule\Api\Presenter\ScheduledPaymentPresenter;
use App\Module\PaymentSchedule\Domain\Exception\ScheduledPaymentNotFoundException;
use App\Module\PaymentSchedule\Domain\Exception\ScheduledPaymentStateException;
use App\Module\PaymentSchedule\Domain\Service\ScheduledPaymentServiceInterface;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Transaction\Domain\Exception\TransactionNotFoundException;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function in_array;
use function is_array;

use App\Module\PaymentSchedule\Domain\Enum\ScheduledPaymentStatus;

use OpenApi\Attributes as OA;

final readonly class ScheduledPaymentController
{
    public function __construct(
        private ScheduledPaymentServiceInterface $scheduledPaymentService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    /**
     * @return list<int>|null null = без ограничения
     */
    private function allowedProjectIds(ServerRequestInterface $request): ?array
    {
        $allowed = $request->getAttribute('allowedProjectIds');

        return is_array($allowed) ? array_values(array_map(intval(...), $allowed)) : null;
    }

    private function ensureProjectAllowed(?array $allowedProjectIds, ?int $projectId): bool
    {
        if ($allowedProjectIds === null || $projectId === null) {
            return true;
        }

        return in_array($projectId, $allowedProjectIds, true);
    }

    #[OA\Get(
        path: '/scheduled-payments',
        summary: 'Список плановых платежей',
        tags: ['PaymentSchedule'],
        parameters: [
            new OA\Parameter(name: 'walletId', in: 'query', schema: new OA\Schema(type: 'integer'), description: 'Фильтр по кошельку'),
            new OA\Parameter(name: 'direction', in: 'query', schema: new OA\Schema(type: 'string', enum: ['in', 'out']), description: 'Фильтр по направлению'),
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: ['planned', 'partially_paid', 'paid', 'cancelled', 'overdue']), description: 'Фильтр по статусу'),
            new OA\Parameter(name: 'from', in: 'query', schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список плановых платежей'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'direction' => [new In(['in', 'out'], skipOnEmpty: true)],
            'status' => [new In([
                ScheduledPaymentStatus::PLANNED->value,
                ScheduledPaymentStatus::PARTIALLY_PAID->value,
                ScheduledPaymentStatus::PAID->value,
                ScheduledPaymentStatus::CANCELLED->value,
                ScheduledPaymentStatus::OVERDUE->value,
            ], skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $payments = $this->scheduledPaymentService->findAll(
            isset($data['walletId']) ? (int) $data['walletId'] : null,
            isset($data['direction']) ? (string) $data['direction'] : null,
            isset($data['status']) ? (string) $data['status'] : null,
            isset($data['from']) ? $this->parseDate((string) $data['from']) : null,
            isset($data['to']) ? $this->parseDate((string) $data['to']) : null,
            $this->allowedProjectIds($request),
            isset($data['departmentId']) ? (int) $data['departmentId'] : null,
        );

        return $this->responseFactory->success(
            $payments,
            new CollectionPresenter(new ScheduledPaymentPresenter()),
        );
    }

    #[OA\Get(
        path: '/scheduled-payments/{id}',
        summary: 'Получить плановый платёж по id',
        tags: ['PaymentSchedule'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID планового платежа'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Плановый платёж найден'),
            new OA\Response(response: 404, description: 'Плановый платёж не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $payment = $this->scheduledPaymentService->findById($id);

        if ($payment === null) {
            return $this->responseFactory->notFound('Scheduled payment not found.');
        }

        if (!$this->ensureProjectAllowed($this->allowedProjectIds($request), $payment->getProjectId())) {
            return $this->responseFactory->fail('Forbidden.', httpCode: Status::FORBIDDEN);
        }

        return $this->responseFactory->success($payment, new ScheduledPaymentPresenter());
    }

    #[OA\Post(
        path: '/scheduled-payments',
        summary: 'Создать плановый платёж',
        tags: ['PaymentSchedule'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['dueDate', 'amount', 'direction'],
                properties: [
                    new OA\Property(property: 'dueDate', type: 'string', format: 'date', example: '2026-10-15', description: 'Срок платежа (Y-m-d)'),
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, description: 'Плановая сумма в копейках'),
                    new OA\Property(property: 'direction', type: 'string', enum: ['in', 'out'], description: 'in — поступление, out — списание'),
                    new OA\Property(property: 'currency', type: 'string', default: 'RUB', description: 'Валюта (3 буквы)'),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                    new OA\Property(property: 'contractId', type: 'integer', nullable: true),
                    new OA\Property(property: 'invoiceId', type: 'integer', nullable: true),
                    new OA\Property(property: 'walletId', type: 'integer', nullable: true, description: 'План по кошельку'),
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true, description: 'ID проекта'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Плановый платёж создан'),
            new OA\Response(response: 404, description: 'Кошелёк или категория не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'dueDate' => [new Required(), new Date(format: 'php:Y-m-d')],
            'amount' => [new Required(), new Integer(min: 1)],
            'direction' => [new Required(), new In(['in', 'out'])],
            'currency' => [new StringValue(skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'contractId' => [new Integer(min: 1, skipOnEmpty: true)],
            'invoiceId' => [new Integer(min: 1, skipOnEmpty: true)],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $payment = $this->scheduledPaymentService->create(
                $this->parseDate((string) $data['dueDate']),
                (int) $data['amount'],
                (string) $data['direction'],
                isset($data['currency']) ? (string) $data['currency'] : 'RUB',
                isset($data['counterpartyId']) ? (int) $data['counterpartyId'] : null,
                isset($data['contractId']) ? (int) $data['contractId'] : null,
                isset($data['invoiceId']) ? (int) $data['invoiceId'] : null,
                isset($data['walletId']) ? (int) $data['walletId'] : null,
                isset($data['categoryId']) ? (int) $data['categoryId'] : null,
                isset($data['description']) ? (string) $data['description'] : null,
                isset($data['projectId']) ? (int) $data['projectId'] : null,
                isset($data['departmentId']) ? (int) $data['departmentId'] : null,
            );
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Category not found.');
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        } catch (InvalidArgumentException) {
            return $this->responseFactory->fail(
                'Invalid scheduled payment data.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory
            ->success($payment, new ScheduledPaymentPresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/scheduled-payments/{id}',
        summary: 'Обновить плановый платёж',
        tags: ['PaymentSchedule'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID планового платежа'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'dueDate', type: 'string', format: 'date', example: '2026-10-20'),
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1),
                    new OA\Property(property: 'direction', type: 'string', enum: ['in', 'out']),
                    new OA\Property(property: 'currency', type: 'string'),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                    new OA\Property(property: 'contractId', type: 'integer', nullable: true),
                    new OA\Property(property: 'invoiceId', type: 'integer', nullable: true),
                    new OA\Property(property: 'walletId', type: 'integer', nullable: true),
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true, description: 'ID проекта (null — снять привязку)'),
                    new OA\Property(property: 'cancel', type: 'boolean', description: 'true — отменить платёж'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Плановый платёж обновлён'),
            new OA\Response(response: 404, description: 'Плановый платёж не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $existing = $this->scheduledPaymentService->findById($id);
        if ($existing === null) {
            return $this->responseFactory->notFound('Scheduled payment not found.');
        }

        if (!$this->ensureProjectAllowed($this->allowedProjectIds($request), $existing->getProjectId())) {
            return $this->responseFactory->fail('Forbidden.', httpCode: Status::FORBIDDEN);
        }

        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'dueDate' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'amount' => [new Integer(min: 1, skipOnEmpty: true)],
            'direction' => [new In(['in', 'out'], skipOnEmpty: true)],
            'currency' => [new StringValue(skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'contractId' => [new Integer(min: 1, skipOnEmpty: true)],
            'invoiceId' => [new Integer(min: 1, skipOnEmpty: true)],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'cancel' => [new BooleanValue(skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $fields = [];
        foreach (array_keys($data) as $key) {
            if (in_array($key, [
                'dueDate',
                'amount',
                'direction',
                'currency',
                'counterpartyId',
                'contractId',
                'invoiceId',
                'walletId',
                'categoryId',
                'description',
                'projectId',
                'departmentId',
                'cancel',
            ], true)) {
                $fields[$key] = $data[$key];
            }
        }

        try {
            $payment = $this->scheduledPaymentService->update($id, $fields);
        } catch (ScheduledPaymentNotFoundException) {
            return $this->responseFactory->notFound('Scheduled payment not found.');
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Category not found.');
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        } catch (ScheduledPaymentStateException | InvalidArgumentException) {
            return $this->responseFactory->fail(
                'Invalid scheduled payment state.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($payment, new ScheduledPaymentPresenter());
    }

    #[OA\Post(
        path: '/scheduled-payments/{id}/mark-paid',
        summary: 'Отметить оплату планового платежа существующей транзакцией',
        tags: ['PaymentSchedule'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID планового платежа'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['transactionId', 'amount'],
                properties: [
                    new OA\Property(property: 'transactionId', type: 'integer', minimum: 1, description: 'ID существующей транзакции (income для in, expense для out)'),
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, description: 'Оплачиваемая сумма в копейках'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Оплата зарегистрирована'),
            new OA\Response(response: 404, description: 'Плановый платёж или транзакция не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или некорректное состояние/сумма', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function markPaid(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'transactionId' => [new Required(), new Integer(min: 1)],
            'amount' => [new Required(), new Integer(min: 1)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $payment = $this->scheduledPaymentService->markPaid(
                $id,
                (int) $data['transactionId'],
                (int) $data['amount'],
            );
        } catch (ScheduledPaymentNotFoundException | TransactionNotFoundException) {
            return $this->responseFactory->notFound('Scheduled payment or transaction not found.');
        } catch (ScheduledPaymentStateException | InvalidArgumentException) {
            return $this->responseFactory->fail(
                'Invalid scheduled payment state.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($payment, new ScheduledPaymentPresenter());
    }

    #[OA\Delete(
        path: '/scheduled-payments/{id}',
        summary: 'Удалить плановый платёж',
        tags: ['PaymentSchedule'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID планового платежа'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Плановый платёж удалён'),
            new OA\Response(response: 404, description: 'Плановый платёж не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $existing = $this->scheduledPaymentService->findById($id);
        if ($existing === null) {
            return $this->responseFactory->notFound('Scheduled payment not found.');
        }

        if (!$this->ensureProjectAllowed($this->allowedProjectIds($request), $existing->getProjectId())) {
            return $this->responseFactory->fail('Forbidden.', httpCode: Status::FORBIDDEN);
        }

        try {
            $this->scheduledPaymentService->delete($id);
        } catch (ScheduledPaymentNotFoundException) {
            return $this->responseFactory->notFound('Scheduled payment not found.');
        }

        return $this->responseFactory->success();
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}