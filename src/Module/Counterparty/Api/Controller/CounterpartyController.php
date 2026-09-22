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
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\Counterparty\Domain\Service\CounterpartySyncServiceInterface;
use App\Module\Transaction\Api\Presenter\TransactionPresenter;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Shared\Domain\Exception\SberAuthenticationException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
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
        private CounterpartySyncServiceInterface $syncService,
        private TransactionRepositoryInterface $transactionRepository,
        private TransactionPresenter $transactionPresenter,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Post(
        path: '/counterparties/sync',
        summary: 'Синхронизация справочника контрагентов (импорт)',
        tags: ['Counterparty'],
        responses: [
            new OA\Response(response: 200, description: 'Результат синхронизации'),
            new OA\Response(response: 400, description: 'Ошибка запроса к источнику', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function sync(): ResponseInterface
    {
        try {
            $result = $this->syncService->syncCounterparties();
        } catch (SberAuthenticationException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::BAD_REQUEST,
            );
        }

        return $this->responseFactory->success($result->toArray());
    }

    #[OA\Get(
        path: '/counterparties',
        summary: 'Список контрагентов',
        tags: ['Counterparty'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Поиск по name/inn/account_number'),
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

        $limit = $this->parseInt($query['limit'] ?? null, self::DEFAULT_LIMIT);
        $offset = $this->parseInt($query['offset'] ?? null, 0);

        if ($limit < 1 || $limit > self::MAX_LIMIT || $offset < 0) {
            return $this->responseFactory->fail(
                'Invalid pagination parameters.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $counterparties = $this->service->search($search, $limit, $offset);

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

    private function parseInt(mixed $value, int $default): int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return is_scalar($value) && (string) (int) $value === (string) $value ? (int) $value : -1;
    }
}