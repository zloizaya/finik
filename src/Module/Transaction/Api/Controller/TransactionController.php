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

namespace App\Module\Transaction\Api\Controller;

use App\Api\Shared\LegalEntityScope;
use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Transaction\Api\Presenter\TransactionPresenter;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Exception\TransactionAnalyticsInvalidException;
use App\Module\Transaction\Domain\Exception\TransactionCategoryMismatchException;
use App\Module\Transaction\Domain\Exception\TransactionInvalidTransferCurrencyException;
use App\Module\Transaction\Domain\Exception\TransactionInvalidAmountException;
use App\Module\Transaction\Domain\Exception\TransactionNotFoundException;
use App\Module\Transaction\Domain\Exception\TransactionTransferToSameWalletException;
use App\Module\Transaction\Domain\Exception\TransactionUpdateNotAllowedException;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Transaction\Domain\ValueObject\TransactionAnalytics;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_filter;
use function array_key_exists;
use function array_values;
use function in_array;
use function is_array;

use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;

final readonly class TransactionController
{
    private const VALID_TYPES = [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE];
    private const FILTER_TYPES = [
        Transaction::TYPE_INCOME,
        Transaction::TYPE_EXPENSE,
        Transaction::TYPE_TRANSFER,
    ];

    public function __construct(
        private TransactionServiceInterface $transactionService,
        private TransactionPresenter $transactionPresenter,
        private CounterpartyServiceInterface $counterpartyService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    /**
     * Разрешён ли кошелёк пользователю (null = полный доступ без ограничений).
     *
     * @param list<int>|null $allowedWalletIds
     */
    private function isWalletAllowed(array|null $allowedWalletIds, int $walletId): bool
    {
        return $allowedWalletIds === null || in_array($walletId, $allowedWalletIds, true);
    }

    /**
     * ID кошельков, к которым ограничен пользователь (null — полный доступ).
     *
     * @return list<int>|null
     */
    private function allowedWalletIds(ServerRequestInterface $request): array|null
    {
        $allowed = $request->getAttribute('allowedWalletIds');
        if ($allowed === null) {
            return null;
        }

        /** @var list<int> $allowed */
        return $allowed;
    }

    /**
     * Проверка доступа к кошельку на объектных маршрутах транзакций.
     *
     * @param list<int>|null $allowedWalletIds
     */
    private function ensureWalletAllowed(array|null $allowedWalletIds, int $walletId): ?ResponseInterface
    {
        return $this->isWalletAllowed($allowedWalletIds, $walletId)
            ? null
            : $this->responseFactory->fail('Forbidden.', httpCode: Status::FORBIDDEN);
    }

    /**
     * Проверка доступа к кошельку транзакции перед операцией над ней.
     * Если транзакция не найдена — проверка не выполняется (404 даст сервис).
     */
    private function ensureTransactionWalletAllowed(int $transactionId, ServerRequestInterface $request): ?ResponseInterface
    {
        $transaction = $this->transactionService->findById($transactionId);
        if ($transaction === null) {
            return null;
        }

        return $this->ensureWalletAllowed(
            $this->allowedWalletIds($request),
            (int) $transaction->getWallet()->getId(),
        );
    }

    #[OA\Get(
        path: '/transactions',
        summary: 'Список операций',
        description: 'Фильтры: walletId, type (income|expense|transfer), from/to (Y-m-d), amountFrom/amountTo (копейки), categoryId, counterpartyId, employeeId, projectId, departmentId. Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Transaction'],
        parameters: [
            new OA\Parameter(name: 'walletId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['income', 'expense', 'transfer'])),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date', pattern: 'Y-m-d')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date', pattern: 'Y-m-d')),
            new OA\Parameter(name: 'amountFrom', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 0), description: 'Минимальная сумма в копейках (по модулю)'),
            new OA\Parameter(name: 'amountTo', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 0), description: 'Максимальная сумма в копейках (по модулю)'),
            new OA\Parameter(name: 'categoryId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по категории'),
            new OA\Parameter(name: 'counterpartyId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по контрагенту'),
            new OA\Parameter(name: 'employeeId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по сотруднику'),
            new OA\Parameter(name: 'projectId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по проекту'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка операций', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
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
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'type' => [new In(self::FILTER_TYPES, skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'amountFrom' => [new Integer(min: 0, skipOnEmpty: true)],
            'amountTo' => [new Integer(min: 0, skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'includeDeleted' => [new In(['true', 'false'], skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $walletId = isset($query['walletId']) ? (int) $query['walletId'] : null;
        $type = isset($query['type']) ? (string) $query['type'] : null;
        $from = isset($query['from']) ? $this->parseDate((string) $query['from']) : null;
        $to = isset($query['to']) ? $this->parseDate((string) $query['to']) : null;
        $projectId = isset($query['projectId']) ? (int) $query['projectId'] : null;
        $includeDeleted = ($query['includeDeleted'] ?? '') === 'true';

        $allowedWalletIds = $this->allowedWalletIds($request);
        if ($walletId !== null && !$this->isWalletAllowed($allowedWalletIds, $walletId)) {
            return $this->responseFactory->fail(
                'Forbidden.',
                httpCode: Status::FORBIDDEN,
            );
        }

        $transactions = $this->transactionService->findPage(
            PaginationParams::fromQuery($query),
            $walletId,
            $type,
            $from,
            $to,
            $projectId,
            $includeDeleted,
            $allowedWalletIds,
            LegalEntityScope::effectiveList($request),
            isset($query['departmentId']) ? (int) $query['departmentId'] : null,
            isset($query['amountFrom']) ? (int) $query['amountFrom'] : null,
            isset($query['amountTo']) ? (int) $query['amountTo'] : null,
            isset($query['categoryId']) ? (int) $query['categoryId'] : null,
            isset($query['counterpartyId']) ? (int) $query['counterpartyId'] : null,
            isset($query['employeeId']) ? (int) $query['employeeId'] : null,
        );

        return $this->responseFactory->paginated(
            $transactions,
            $this->transactionPresenter,
        );
    }

    #[OA\Get(
        path: '/transactions/{id}',
        summary: 'Получить операцию по id',
        tags: ['Transaction'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID операции'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Операция найдена'),
            new OA\Response(response: 404, description: 'Операция не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $transaction = $this->transactionService->findById($id);

        if ($transaction === null) {
            return $this->responseFactory->notFound('Transaction not found.');
        }

$forbidden = $this->ensureWalletAllowed(
            $this->allowedWalletIds($request),
            (int) $transaction->getWallet()->getId(),
        );
        if ($forbidden !== null) {
            return $forbidden;
        }

        return $this->responseFactory->success($transaction, $this->transactionPresenter);
    }

    #[OA\Parameter(
        name: 'Idempotency-Key',
        in: 'header',
        required: false,
        description: 'Ключ идемпотентности: 8..255 символов (A-Z, a-z, 0-9, `.`, `_`, `:`, `-`). Повтор запроса с тем же ключом и тем же телом возвращает сохранённый ответ и НЕ выполняет операцию повторно; в ответе будет заголовок `Idempotency-Replayed`. Срок жизни ключа — 24 часа.',
        schema: new OA\Schema(type: 'string', minLength: 8, maxLength: 255),
    )]
    #[OA\Post(
        path: '/transactions',
        summary: 'Создать операцию (доход/расход)',
        tags: ['Transaction'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['type', 'walletId', 'amount', 'date'],
                properties: [
                    new OA\Property(property: 'type', type: 'string', enum: ['income', 'expense'], description: 'Тип операции'),
                    new OA\Property(property: 'walletId', type: 'integer', description: 'ID кошелька'),
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, description: 'Сумма в копейках'),
                    new OA\Property(property: 'date', type: 'string', format: 'date', example: '2026-09-19', description: 'Дата (Y-m-d)'),
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true, description: 'ID категории'),
                    new OA\Property(property: 'description', type: 'string', maxLength: 500, nullable: true),
                    new OA\Property(property: 'counterpartyId', type: 'integer', minimum: 1, nullable: true, description: 'ID контрагента из справочника'),
                    new OA\Property(property: 'vatRate', type: 'integer', minimum: 0, maximum: 100, nullable: true, description: 'Ставка НДС (%)'),
                    new OA\Property(property: 'vatIncluded', type: 'boolean', default: true, description: 'НДС включён в сумму операции'),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true, description: 'ID проекта'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Операция создана'),
            new OA\Response(response: 404, description: 'Кошелёк или категория не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или несоответствие типа', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'type' => [new Required(), new In(self::VALID_TYPES)],
            'walletId' => [new Required(), new Integer(min: 1)],
            'amount' => [new Required(), new Integer(min: 1)],
            'date' => [new Required(), new Date(format: 'php:Y-m-d')],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true), new Length(max: 500, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'vatRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
            'vatIncluded' => [new BooleanValue(skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'articleId' => [new Integer(min: 1, skipOnEmpty: true)],
            'productId' => [new Integer(min: 1, skipOnEmpty: true)],
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $type = (string) $data['type'];
        $walletId = (int) $data['walletId'];
        $amount = (int) $data['amount'];

        $forbidden = $this->ensureWalletAllowed(
            $this->allowedWalletIds($request),
            $walletId,
        );
        if ($forbidden !== null) {
            return $forbidden;
        }

        $date = $this->parseDate((string) $data['date']);
        $categoryId = isset($data['categoryId']) ? (int) $data['categoryId'] : null;
        $description = isset($data['description']) ? (string) $data['description'] : null;
        $counterpartyId = isset($data['counterpartyId']) ? (int) $data['counterpartyId'] : null;
        $vatRate = isset($data['vatRate']) ? (int) $data['vatRate'] : null;
        $vatIncluded = isset($data['vatIncluded']) ? (bool) $data['vatIncluded'] : true;
        $projectId = isset($data['projectId']) ? (int) $data['projectId'] : null;
        $analytics = $this->analytics($data);

        if ($counterpartyId !== null && $this->counterpartyService->findById($counterpartyId) === null) {
            return $this->responseFactory->fail(
                'Counterparty not found.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $transaction = $type === Transaction::TYPE_INCOME
                ? $this->transactionService->createIncome(
                    $walletId,
                    $amount,
                    $date,
                    $categoryId,
                    $description,
                    $vatRate,
                    $counterpartyId,
                    $vatIncluded,
                    $projectId,
                    $analytics,
                    isset($data['departmentId']) ? (int) $data['departmentId'] : null,
                )
                : $this->transactionService->createExpense(
                    $walletId,
                    $amount,
                    $date,
                    $categoryId,
                    $description,
                    $vatRate,
                    $counterpartyId,
                    $vatIncluded,
                    $projectId,
                    $analytics,
                    isset($data['departmentId']) ? (int) $data['departmentId'] : null,
                );
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Category not found.');
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        } catch (TransactionCategoryMismatchException) {
            return $this->responseFactory->fail(
                'Category type does not match transaction type.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (DepartmentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (TransactionAnalyticsInvalidException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory
            ->success($transaction, $this->transactionPresenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Parameter(
        name: 'Idempotency-Key',
        in: 'header',
        required: false,
        description: 'Ключ идемпотентности: 8..255 символов (A-Z, a-z, 0-9, `.`, `_`, `:`, `-`). Повтор запроса с тем же ключом и тем же телом возвращает сохранённый ответ и НЕ выполняет операцию повторно; в ответе будет заголовок `Idempotency-Replayed`. Срок жизни ключа — 24 часа.',
        schema: new OA\Schema(type: 'string', minLength: 8, maxLength: 255),
    )]
    #[OA\Post(
        path: '/transactions/transfer',
        summary: 'Перевод между кошельками',
        description: 'Создаёт две записи типа transfer, связанные полем transferGroupId.',
        tags: ['Transaction'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['fromWalletId', 'toWalletId', 'amount', 'date'],
                properties: [
                    new OA\Property(property: 'fromWalletId', type: 'integer', description: 'ID кошелька-источника'),
                    new OA\Property(property: 'toWalletId', type: 'integer', description: 'ID кошелька-получателя'),
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, description: 'Сумма в копейках'),
                    new OA\Property(property: 'date', type: 'string', format: 'date', example: '2026-09-19'),
                    new OA\Property(property: 'description', type: 'string', maxLength: 500, nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Перевод создан (пара операций)'),
            new OA\Response(response: 404, description: 'Кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или перевод в тот же кошелёк', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function transfer(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'fromWalletId' => [new Required(), new Integer(min: 1)],
            'toWalletId' => [new Required(), new Integer(min: 1)],
            'amount' => [new Required(), new Integer(min: 1)],
            'date' => [new Required(), new Date(format: 'php:Y-m-d')],
            'description' => [new StringValue(skipOnEmpty: true), new Length(max: 500, skipOnEmpty: true)],
            'toAmount' => [new Integer(min: 1, skipOnEmpty: true)],
            'rate' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $forbidden = $this->ensureWalletAllowed(
            $this->allowedWalletIds($request),
            (int) $data['fromWalletId'],
        );
        if ($forbidden === null) {
            $forbidden = $this->ensureWalletAllowed(
                $this->allowedWalletIds($request),
                (int) $data['toWalletId'],
            );
        }
        if ($forbidden !== null) {
            return $forbidden;
        }

        try {
            $transactions = $this->transactionService->transfer(
                (int) $data['fromWalletId'],
                (int) $data['toWalletId'],
                (int) $data['amount'],
                $this->parseDate((string) $data['date']),
                isset($data['description']) ? (string) $data['description'] : null,
                isset($data['toAmount']) ? (int) $data['toAmount'] : null,
                isset($data['rate']) ? (int) $data['rate'] : null,
            );
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        } catch (TransactionTransferToSameWalletException) {
            return $this->responseFactory->fail(
                'Transfer to the same wallet is not allowed.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (TransactionInvalidTransferCurrencyException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory
            ->success($transactions, new CollectionPresenter($this->transactionPresenter))
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/transactions/{id}',
        summary: 'Обновить операцию',
        tags: ['Transaction'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID операции'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, description: 'Сумма в копейках'),
                    new OA\Property(property: 'date', type: 'string', format: 'date', example: '2026-09-19'),
                    new OA\Property(property: 'description', type: 'string', maxLength: 500, nullable: true),
                    new OA\Property(property: 'vatRate', type: 'integer', minimum: 0, maximum: 100, nullable: true),
                    new OA\Property(property: 'vatIncluded', type: 'boolean', description: 'НДС включён в сумму операции'),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true, description: 'ID проекта (null — снять привязку)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Операция обновлена'),
            new OA\Response(response: 404, description: 'Операция не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Редактирование перевода запрещено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'amount' => [new Integer(min: 1, skipOnEmpty: true)],
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true), new Length(max: 500, skipOnEmpty: true)],
            'vatRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
            'vatIncluded' => [new BooleanValue(skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'articleId' => [new Integer(min: 1, skipOnEmpty: true)],
            'productId' => [new Integer(min: 1, skipOnEmpty: true)],
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $forbidden = $this->ensureTransactionWalletAllowed($id, $request);
        if ($forbidden !== null) {
            return $forbidden;
        }

        try {
            $this->transactionService->update(
                $id,
                isset($data['amount']) ? (int) $data['amount'] : null,
                isset($data['date']) ? $this->parseDate((string) $data['date']) : null,
                isset($data['description']) ? (string) $data['description'] : null,
                isset($data['vatRate']) ? (int) $data['vatRate'] : null,
                array_key_exists('vatIncluded', $data) ? (bool) $data['vatIncluded'] : null,
                array_key_exists('projectId', $data) && $data['projectId'] !== null
                    ? (int) $data['projectId']
                    : null,
                array_key_exists('projectId', $data),
                $this->analytics($data),
                isset($data['departmentId']) ? (int) $data['departmentId'] : null,
            );
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        } catch (TransactionNotFoundException) {
            return $this->responseFactory->notFound('Transaction not found.');
        } catch (TransactionInvalidAmountException) {
            return $this->responseFactory->fail(
                'Transaction amount must be positive.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (TransactionUpdateNotAllowedException) {
            return $this->responseFactory->fail(
                'Transfers cannot be edited.',
                httpCode: Status::CONFLICT,
            );
        } catch (DepartmentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (TransactionAnalyticsInvalidException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->view($id, $request);
    }

    #[OA\Patch(
        path: '/transactions/{id}/category',
        summary: 'Изменить категорию операции',
        tags: ['Transaction'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID операции'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true, description: 'ID новой категории (null — без категории)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Категория изменена'),
            new OA\Response(response: 404, description: 'Операция или категория не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Редактирование перевода запрещено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или несоответствие типа', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function changeCategory(
        #[RouteArgument] int $id,
        ServerRequestInterface $request,
    ): ResponseInterface {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $forbidden = $this->ensureTransactionWalletAllowed($id, $request);
        if ($forbidden !== null) {
            return $forbidden;
        }

        try {
            $this->transactionService->changeCategory(
                $id,
                isset($data['categoryId']) ? (int) $data['categoryId'] : null,
            );
        } catch (TransactionNotFoundException) {
            return $this->responseFactory->notFound('Transaction not found.');
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Category not found.');
        } catch (TransactionCategoryMismatchException) {
            return $this->responseFactory->fail(
                'Category type does not match transaction type.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (TransactionUpdateNotAllowedException) {
            return $this->responseFactory->fail(
                'Transfers cannot be edited.',
                httpCode: Status::CONFLICT,
            );
        }

        return $this->view($id, $request);
    }

    #[OA\Delete(
        path: '/transactions/{id}',
        summary: 'Удалить операцию',
        description: 'Удаление перевода удаляет всю группу.',
        tags: ['Transaction'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID операции'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Операция удалена'),
            new OA\Response(response: 404, description: 'Операция не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $forbidden = $this->ensureTransactionWalletAllowed($id, $request);
        if ($forbidden !== null) {
            return $forbidden;
        }

        try {
            $this->transactionService->delete($id);
        } catch (TransactionNotFoundException) {
            return $this->responseFactory->notFound('Transaction not found.');
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/transactions/{id}/restore',
        summary: 'Восстановить операцию (soft delete)',
        tags: ['Transaction'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID операции'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Операция восстановлена'),
            new OA\Response(response: 404, description: 'Операция не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $transaction = $this->transactionService->findWithDeleted($id);
        if ($transaction !== null) {
            $forbidden = $this->ensureWalletAllowed(
                $this->allowedWalletIds($request),
                (int) $transaction->getWallet()->getId(),
            );
            if ($forbidden !== null) {
                return $forbidden;
            }
        }

        try {
            $this->transactionService->restore($id);
        } catch (TransactionNotFoundException) {
            return $this->responseFactory->notFound('Transaction not found.');
        }

        return $this->view($id, $request);
    }

    /**
     * Собирает аналитику, только если клиент передал хотя бы одно из полей.
     *
     * @param array<string, mixed> $data
     */
    private function analytics(array $data): ?TransactionAnalytics
    {
        if (
            !array_key_exists('articleId', $data)
            && !array_key_exists('productId', $data)
            && !array_key_exists('employeeId', $data)
        ) {
            return null;
        }

        return new TransactionAnalytics(
            isset($data['articleId']) ? (int) $data['articleId'] : null,
            isset($data['productId']) ? (int) $data['productId'] : null,
            isset($data['employeeId']) ? (int) $data['employeeId'] : null,
        );
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}