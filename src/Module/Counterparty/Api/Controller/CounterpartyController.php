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

namespace App\Module\Counterparty\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Counterparty\Api\Presenter\CounterpartyPresenter;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\Contract\Api\Presenter\ContractPresenter;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Invoice\Api\Presenter\InvoicePresenter;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\Transaction\Api\Presenter\TransactionPresenter;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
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

use function is_scalar;

final readonly class CounterpartyController
{
    private const DEFAULT_LIMIT = 100;
    private const MAX_LIMIT = 1000;

    public function __construct(
        private CounterpartyServiceInterface $service,
        private ContractServiceInterface $contractService,
        private InvoiceServiceInterface $invoiceService,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private TransactionRepositoryInterface $transactionRepository,
        private TransactionPresenter $transactionPresenter,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/counterparties',
        summary: 'Список контрагентов',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Поиск по name/inn/account_number'),
            new OA\Parameter(name: 'role', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['customer', 'supplier']), description: 'Фильтр по роли: customer — покупатели, supplier — поставщики'),
            new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 100), description: 'Лимит (макс. 1000)'),
            new OA\Parameter(name: 'offset', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 0), description: 'Смещение'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список контрагентов'),
            new OA\Response(response: 422, description: 'Ошибка валидации query', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $search = '';
        if (isset($query['search']) && is_scalar($query['search']) && trim((string) $query['search']) !== '') {
            $search = trim((string) $query['search']);
        }

        $role = null;
        if (isset($query['role']) && is_scalar($query['role'])) {
            $role = (string) $query['role'];
            if (!\in_array($role, ['customer', 'supplier'], true)) {
                return $this->responseFactory->fail(
                    'Invalid role filter.',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
        }

        $limit = $this->parseInt($query['limit'] ?? null, self::DEFAULT_LIMIT);
        $offset = $this->parseInt($query['offset'] ?? null, 0);
        $includeDeleted = ($query['includeDeleted'] ?? '') === 'true';

        if ($limit < 1 || $limit > self::MAX_LIMIT || $offset < 0) {
            return $this->responseFactory->fail(
                'Invalid pagination parameters.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $counterparties = $this->service->search($search, $limit, $offset, $role, $includeDeleted);

        return $this->responseFactory->success(
            $counterparties,
            new CollectionPresenter(new CounterpartyPresenter()),
        );
    }

    #[OA\Post(
        path: '/counterparties',
        summary: 'Создать контрагента',
        tags: ['Counterparty'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 500, description: 'Наименование'),
                    new OA\Property(property: 'inn', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'kpp', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'ogrn', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'accountNumber', type: 'string', maxLength: 50, nullable: true),
                    new OA\Property(property: 'bankName', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'bik', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'correspondentAccount', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'isCustomer', type: 'boolean', default: false, description: 'Покупатель'),
                    new OA\Property(property: 'isSupplier', type: 'boolean', default: false, description: 'Поставщик'),
                    new OA\Property(property: 'creditLimit', type: 'integer', nullable: true, minimum: 0, description: 'Кредитный лимит в копейках'),
                    new OA\Property(property: 'paymentTermDays', type: 'integer', nullable: true, minimum: 0, description: 'Срок оплаты в днях'),
                    new OA\Property(property: 'notes', type: 'string', maxLength: 5000, nullable: true, description: 'Заметки'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Контрагент создан', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(max: 500)],
            'inn' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'kpp' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'ogrn' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'accountNumber' => [new StringValue(skipOnEmpty: true), new Length(max: 50, skipOnEmpty: true)],
            'bankName' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'bik' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'correspondentAccount' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'isCustomer' => [new BooleanValue(skipOnEmpty: true)],
            'isSupplier' => [new BooleanValue(skipOnEmpty: true)],
            'creditLimit' => [new Integer(min: 0, skipOnEmpty: true)],
            'paymentTermDays' => [new Integer(min: 0, max: 3650, skipOnEmpty: true)],
            'notes' => [new StringValue(skipOnEmpty: true), new Length(max: 5000, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $counterparty = $this->service->create(
            (string) $data['name'],
            isset($data['inn']) ? (string) $data['inn'] : null,
            isset($data['kpp']) ? (string) $data['kpp'] : null,
            isset($data['ogrn']) ? (string) $data['ogrn'] : null,
            isset($data['accountNumber']) ? (string) $data['accountNumber'] : null,
            isset($data['bankName']) ? (string) $data['bankName'] : null,
            isset($data['bik']) ? (string) $data['bik'] : null,
            isset($data['correspondentAccount']) ? (string) $data['correspondentAccount'] : null,
            (bool) ($data['isCustomer'] ?? false),
            (bool) ($data['isSupplier'] ?? false),
            isset($data['creditLimit']) ? (int) $data['creditLimit'] : null,
            isset($data['paymentTermDays']) ? (int) $data['paymentTermDays'] : null,
            isset($data['notes']) ? (string) $data['notes'] : null,
        );

        return $this->responseFactory
            ->success($counterparty, new CounterpartyPresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/counterparties/{id}',
        summary: 'Детали контрагента',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контрагент найден'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $counterparty = $this->service->findById($id);

        if ($counterparty === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        return $this->responseFactory->success($counterparty, new CounterpartyPresenter());
    }

    #[OA\Patch(
        path: '/counterparties/{id}',
        summary: 'Обновить контрагента',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 500),
                    new OA\Property(property: 'inn', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'kpp', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'ogrn', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'accountNumber', type: 'string', maxLength: 50, nullable: true),
                    new OA\Property(property: 'bankName', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'bik', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'correspondentAccount', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'isCustomer', type: 'boolean'),
                    new OA\Property(property: 'isSupplier', type: 'boolean'),
                    new OA\Property(property: 'creditLimit', type: 'integer', nullable: true, minimum: 0),
                    new OA\Property(property: 'paymentTermDays', type: 'integer', nullable: true, minimum: 0),
                    new OA\Property(property: 'notes', type: 'string', maxLength: 5000, nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Контрагент обновлён', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $counterparty = $this->service->findById($id);

        if ($counterparty === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];

        if ($data === []) {
            return $this->responseFactory->fail(
                'Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rules = [];
        if (\array_key_exists('name', $data)) {
            $rules['name'] = [new Required(), new StringValue(), new Length(max: 500)];
        }
        foreach (['inn', 'kpp', 'ogrn', 'bankName', 'bik'] as $field) {
            if (\array_key_exists($field, $data)) {
                $rules[$field] = [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)];
            }
        }
        if (\array_key_exists('accountNumber', $data)) {
            $rules['accountNumber'] = [new StringValue(skipOnEmpty: true), new Length(max: 50, skipOnEmpty: true)];
        }
        if (\array_key_exists('correspondentAccount', $data)) {
            $rules['correspondentAccount'] = [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)];
        }
        if (\array_key_exists('notes', $data)) {
            $rules['notes'] = [new StringValue(skipOnEmpty: true), new Length(max: 5000, skipOnEmpty: true)];
        }
        if (\array_key_exists('isCustomer', $data)) {
            $rules['isCustomer'] = [new BooleanValue()];
        }
        if (\array_key_exists('isSupplier', $data)) {
            $rules['isSupplier'] = [new BooleanValue()];
        }
        if (\array_key_exists('creditLimit', $data)) {
            $rules['creditLimit'] = [new Integer(min: 0)];
        }
        if (\array_key_exists('paymentTermDays', $data)) {
            $rules['paymentTermDays'] = [new Integer(min: 0, max: 3650)];
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $updated = $this->service->update($id, $data);

        return $this->responseFactory->success($updated, new CounterpartyPresenter());
    }

    #[OA\Delete(
        path: '/counterparties/{id}',
        summary: 'Удалить контрагента (soft delete)',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контрагент удалён'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (\App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/counterparties/{id}/restore',
        summary: 'Восстановить контрагента (soft delete)',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контрагент восстановлен'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->restore($id);
        } catch (\App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        return $this->view($id);
    }

    #[OA\Get(
        path: '/counterparties/{id}/transactions',
        summary: 'Транзакции, связанные с контрагентом',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Транзакции контрагента'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function transactions(#[RouteArgument] int $id): ResponseInterface
    {
        $counterparty = $this->service->findById($id);

        if ($counterparty === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $transactions = $this->transactionRepository->findByCounterparty($id);

        return $this->responseFactory->success(
            $transactions,
            new CollectionPresenter($this->transactionPresenter),
        );
    }

    #[OA\Get(
        path: '/counterparties/{id}/contracts',
        summary: 'Договоры контрагента',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Договоры контрагента'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function contracts(#[RouteArgument] int $id): ResponseInterface
    {
        $counterparty = $this->service->findById($id);

        if ($counterparty === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $contracts = $this->contractService->findByCounterparty($id);

        return $this->responseFactory->success(
            $contracts,
            new CollectionPresenter(new ContractPresenter($this->counterpartyRepository)),
        );
    }

    #[OA\Get(
        path: '/counterparties/{id}/invoices',
        summary: 'Счета контрагента',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счета контрагента'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function invoices(#[RouteArgument] int $id): ResponseInterface
    {
        $counterparty = $this->service->findById($id);

        if ($counterparty === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $invoices = $this->invoiceService->findByCounterparty($id);

        return $this->responseFactory->success(
            $invoices,
            new CollectionPresenter(new InvoicePresenter($this->counterpartyRepository)),
        );
    }

    private function parseInt(mixed $value, int $default): int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return is_scalar($value) && (string) (int) $value === (string) $value ? (int) $value : -1;
    }
}