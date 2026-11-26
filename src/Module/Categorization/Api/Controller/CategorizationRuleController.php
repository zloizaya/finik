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

namespace App\Module\Categorization\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Categorization\Api\Presenter\CategorizationMatchPresenter;
use App\Module\Categorization\Api\Presenter\CategorizationRulePresenter;
use App\Module\Categorization\Domain\Exception\CategorizationInvalidAmountRangeException;
use App\Module\Categorization\Domain\Exception\CategorizationInvalidConditionException;
use App\Module\Categorization\Domain\Exception\CategorizationRuleNotFoundException;
use App\Module\Categorization\Application\Service\CategorizationServiceInterface;
use App\Module\Categorization\Domain\ValueObject\CategorizationCondition;
use App\Module\Categorization\Domain\ValueObject\CategorizationContext;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function array_values;
use function filter_var;
use function is_array;

use const FILTER_VALIDATE_BOOL;

/**
 * Правила автоматической категоризации операций (CRUD + dry-run).
 *
 * Правило применяется к операции без категории: при импорте банковской выписки
 * первое совпавшее активное правило (порядок — `priority`) проставляет свою
 * категорию. Правила, категория которых не совпадает по типу с типом операции,
 * пропускаются.
 */
final readonly class CategorizationRuleController
{
    /** Максимальный priority — чтобы порядок был предсказуемым. */
    private const MAX_PRIORITY = 100_000;

    private const UPDATABLE_FIELDS = [
        'priority',
        'condition',
        'categoryId',
        'counterpartyId',
        'isActive',
        'name',
        'description',
        'conditions',
        'walletId',
        'legalEntityId',
        'projectId',
        'transactionType',
        'minAmount',
        'maxAmount',
    ];

    public function __construct(
        private CategorizationServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
        private CategoryRepositoryInterface $categoryRepository,
    ) {
    }

    #[OA\Get(
        path: '/categorization-rules',
        summary: 'Список правил категоризации',
        description: 'Фильтры: `isActive`, `categoryId`, `counterpartyId`. Порядок — priority, id.',
        tags: ['Categorization'],
        parameters: [
            new OA\Parameter(name: 'isActive', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Только активные/неактивные'),
            new OA\Parameter(name: 'categoryId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Категория правила'),
            new OA\Parameter(name: 'counterpartyId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Ограничение правила контрагентом'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница правил', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate(
            $query,
            [
                'isActive' => [new BooleanValue(skipOnEmpty: true)],
                'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
                'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            ] + PaginationParams::rules(),
        );

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->list(
            isset($query['isActive']) ? filter_var($query['isActive'], FILTER_VALIDATE_BOOL) : null,
            isset($query['categoryId']) ? (int) $query['categoryId'] : null,
            isset($query['counterpartyId']) ? (int) $query['counterpartyId'] : null,
            PaginationParams::fromQuery($query),
        );

        return $this->responseFactory->paginated($page, new CategorizationRulePresenter($this->categoryRepository));
    }

    #[OA\Get(
        path: '/categorization-rules/{id}',
        summary: 'Правило категоризации по id',
        tags: ['Categorization'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Правило', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Правило не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $rule = $this->service->get($id);
        } catch (CategorizationRuleNotFoundException) {
            return $this->responseFactory->notFound('Categorization rule not found.');
        }

        return $this->responseFactory->success($rule, new CategorizationRulePresenter($this->categoryRepository));
    }

    #[OA\Post(
        path: '/categorization-rules',
        summary: 'Создать правило категоризации',
        tags: ['Categorization'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'priority', type: 'integer', minimum: 0, maximum: 100000, example: 10, description: 'Меньше — раньше применяется'),
                    new OA\Property(
                        property: 'condition',
                        type: 'object',
                        description: 'Legacy-условие (одно): поле (description|purpose|counterpartyInn), оператор (contains|equals|startsWith|regex) и значение. '
                            . 'description и purpose — синонимы текста операции; сравнение регистронезависимое. '
                            . 'Если задан `conditions`, это условие не используется.',
                        example: ['field' => 'description', 'operator' => 'contains', 'value' => 'аренд'],
                    ),
                    new OA\Property(property: 'categoryId', type: 'integer', example: 12, description: 'Категория, которую проставляет правило'),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true, example: null, description: 'Необязательное ограничение правила одним контрагентом'),
                    new OA\Property(property: 'isActive', type: 'boolean', example: true),
                    new OA\Property(property: 'name', type: 'string', nullable: true, maxLength: 120, example: 'Аренда офиса', description: 'Название правила'),
                    new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Регулярные платежи арендодателю'),
                    new OA\Property(
                        property: 'conditions',
                        type: 'array',
                        description: 'Многоусловный список (ИЛИ): матчится, если совпало любое условие; confidence = доля совпавших. '
                            . 'Максимум 20 условий. Поле условия: `description`/`purpose` (текст операции), `counterpartyInn` '
                            . '(операторы contains|equals|startsWith|regex), `counterpartyId` (только equals). '
                            . 'Сумма/тип/счёт/юрлицо — это фильтры `minAmount`/`maxAmount`/`transactionType`/`walletId`/`legalEntityId` '
                            . 'правила, а не условия. Если задан — legacy `condition` не используется.',
                        items: new OA\Items(
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'field', type: 'string', example: 'description'),
                                new OA\Property(property: 'operator', type: 'string', example: 'contains'),
                                new OA\Property(property: 'value', type: 'string', example: 'аренд'),
                            ],
                        ),
                        maxItems: 20,
                    ),
                    new OA\Property(property: 'walletId', type: 'integer', nullable: true, example: null, description: 'Ограничение правила кошельком'),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, example: null, description: 'Ограничение правила юрлицом'),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true, example: null, description: 'Ограничение правила проектом'),
                    new OA\Property(property: 'transactionType', type: 'string', nullable: true, enum: ['income', 'expense'], example: 'expense', description: 'Ограничение типа операции (правило с категорией другого типа и так пропускается)'),
                    new OA\Property(property: 'minAmount', type: 'integer', nullable: true, minimum: 0, example: null, description: 'Минимальная сумма операции, копейки'),
                    new OA\Property(property: 'maxAmount', type: 'integer', nullable: true, minimum: 0, example: null, description: 'Максимальная сумма операции, копейки (min ≤ max)'),
                ],
                required: ['priority', 'condition', 'categoryId'],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Созданное правило', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Категория, контрагент, кошелёк, юрлицо или проект не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate(
            $data,
            [
                'priority' => [new Required(), new Integer(min: 0, max: self::MAX_PRIORITY)],
                'categoryId' => [new Required(), new Integer(min: 1)],
                'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
                'isActive' => [new BooleanValue(skipOnEmpty: true)],
                'name' => [new StringValue(skipOnEmpty: true), new Length(max: 120, skipOnEmpty: true)],
                'description' => [new StringValue(skipOnEmpty: true)],
                'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
                'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
                'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
                'transactionType' => [new In([Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE], skipOnEmpty: true)],
                'minAmount' => [new Integer(min: 0, skipOnEmpty: true)],
                'maxAmount' => [new Integer(min: 0, skipOnEmpty: true)],
            ],
        );

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $rule = $this->service->create(
                priority: (int) $data['priority'],
                condition: $this->condition($data),
                categoryId: (int) $data['categoryId'],
                counterpartyId: isset($data['counterpartyId']) ? (int) $data['counterpartyId'] : null,
                isActive: isset($data['isActive']) ? filter_var($data['isActive'], FILTER_VALIDATE_BOOL) : true,
                name: isset($data['name']) ? (string) $data['name'] : null,
                description: isset($data['description']) ? (string) $data['description'] : null,
                conditions: $this->conditions($data),
                walletId: isset($data['walletId']) ? (int) $data['walletId'] : null,
                legalEntityId: isset($data['legalEntityId']) ? (int) $data['legalEntityId'] : null,
                projectId: isset($data['projectId']) ? (int) $data['projectId'] : null,
                transactionType: isset($data['transactionType']) ? (string) $data['transactionType'] : null,
                minAmount: isset($data['minAmount']) ? (int) $data['minAmount'] : null,
                maxAmount: isset($data['maxAmount']) ? (int) $data['maxAmount'] : null,
            );
        } catch (CategorizationInvalidConditionException|CategorizationInvalidAmountRangeException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (
            CategoryNotFoundException
            | CounterpartyNotFoundException
            | WalletNotFoundException
            | LegalEntityNotFoundException
            | ProjectNotFoundException $e
        ) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($rule, new CategorizationRulePresenter($this->categoryRepository))
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/categorization-rules/{id}',
        summary: 'Изменить правило категоризации',
        description: 'Все поля опциональны, хотя бы одно должно быть передано. '
            . '`null` у nullable-полей (`counterpartyId`, `name`, `description`, `conditions`, `walletId`, `legalEntityId`, '
            . '`projectId`, `transactionType`, `minAmount`, `maxAmount`) снимает значение; `minAmount`/`maxAmount` проверяются на min ≤ max.',
        tags: ['Categorization'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'priority', type: 'integer', minimum: 0, maximum: 100000),
                    new OA\Property(
                        property: 'condition',
                        type: 'object',
                        example: ['field' => 'counterpartyInn', 'operator' => 'equals', 'value' => '7707083893'],
                    ),
                    new OA\Property(property: 'categoryId', type: 'integer'),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                    new OA\Property(property: 'isActive', type: 'boolean'),
                    new OA\Property(property: 'name', type: 'string', nullable: true, maxLength: 120),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(
                        property: 'conditions',
                        type: 'array',
                        nullable: true,
                        description: 'Список условий (ИЛИ), максимум 20; `null`/`[]` — вернуться к legacy `condition`',
                        items: new OA\Items(
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'field', type: 'string'),
                                new OA\Property(property: 'operator', type: 'string'),
                                new OA\Property(property: 'value', type: 'string'),
                            ],
                        ),
                        maxItems: 20,
                    ),
                    new OA\Property(property: 'walletId', type: 'integer', nullable: true),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true),
                    new OA\Property(property: 'transactionType', type: 'string', nullable: true, enum: ['income', 'expense']),
                    new OA\Property(property: 'minAmount', type: 'integer', nullable: true, minimum: 0),
                    new OA\Property(property: 'maxAmount', type: 'integer', nullable: true, minimum: 0),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Изменённое правило', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Правило, категория, контрагент, кошелёк, юрлицо или проект не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);

        $rules = [];
        if (array_key_exists('priority', $data)) {
            $rules['priority'] = [new Integer(min: 0, max: self::MAX_PRIORITY)];
        }
        if (array_key_exists('categoryId', $data)) {
            $rules['categoryId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('counterpartyId', $data) && $data['counterpartyId'] !== null) {
            $rules['counterpartyId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }
        if (array_key_exists('name', $data) && $data['name'] !== null) {
            $rules['name'] = [new StringValue(), new Length(max: 120)];
        }
        if (array_key_exists('description', $data) && $data['description'] !== null) {
            $rules['description'] = [new StringValue()];
        }
        if (array_key_exists('walletId', $data) && $data['walletId'] !== null) {
            $rules['walletId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('legalEntityId', $data) && $data['legalEntityId'] !== null) {
            $rules['legalEntityId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('projectId', $data) && $data['projectId'] !== null) {
            $rules['projectId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('transactionType', $data) && $data['transactionType'] !== null) {
            $rules['transactionType'] = [new In([Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE])];
        }
        if (array_key_exists('minAmount', $data) && $data['minAmount'] !== null) {
            $rules['minAmount'] = [new Integer(min: 0)];
        }
        if (array_key_exists('maxAmount', $data) && $data['maxAmount'] !== null) {
            $rules['maxAmount'] = [new Integer(min: 0)];
        }

        $hasKnownField = false;
        foreach (self::UPDATABLE_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $hasKnownField = true;
                break;
            }
        }

        if (!$hasKnownField) {
            return $this->responseFactory->fail(
                'At least one field must be provided.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $changes = $this->changes($data);

            $rule = $this->service->update($id, $changes);
        } catch (CategorizationRuleNotFoundException) {
            return $this->responseFactory->notFound('Categorization rule not found.');
        } catch (CategorizationInvalidConditionException|CategorizationInvalidAmountRangeException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (
            CategoryNotFoundException
            | CounterpartyNotFoundException
            | WalletNotFoundException
            | LegalEntityNotFoundException
            | ProjectNotFoundException $e
        ) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($rule, new CategorizationRulePresenter($this->categoryRepository));
    }

    #[OA\Delete(
        path: '/categorization-rules/{id}',
        summary: 'Удалить правило категоризации',
        tags: ['Categorization'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Правило удалено', content: new OA\JsonContent(type: 'object')),
            new OA\Response(response: 404, description: 'Правило не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (CategorizationRuleNotFoundException) {
            return $this->responseFactory->notFound('Categorization rule not found.');
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    #[OA\Post(
        path: '/categorization-rules/test',
        summary: 'Dry-run правил категоризации',
        description: 'Проверяет, какое правило сработает на переданных данных операции; ничего не изменяет.',
        tags: ['Categorization'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Оплата аренды офиса за сентябрь'),
                    new OA\Property(property: 'counterpartyInn', type: 'string', nullable: true, example: '7707083893'),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true, example: null),
                    new OA\Property(property: 'type', type: 'string', nullable: true, enum: ['income', 'expense'], example: 'expense', description: 'Тип операции: правила с категорией другого типа пропускаются'),
                ],
                required: ['description'],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Совпавшее правило либо `matched: false`', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function test(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate(
            $data,
            [
                'description' => [new Required(), new StringValue()],
                'counterpartyInn' => [new StringValue(skipOnEmpty: true), new Regex('/^[0-9]{10,12}$/', skipOnEmpty: true)],
                'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
                'type' => [new In([Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE], skipOnEmpty: true)],
            ],
        );

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $counterpartyId = isset($data['counterpartyId']) ? (int) $data['counterpartyId'] : null;

        $match = $this->service->testMatch(
            new CategorizationContext(
                (string) $data['description'],
                isset($data['counterpartyInn']) ? (string) $data['counterpartyInn'] : null,
                $counterpartyId,
                isset($data['type']) ? (string) $data['type'] : null,
            ),
        );

        $presenter = new CategorizationMatchPresenter($this->categoryRepository);

        if ($match === null) {
            return $this->responseFactory->success($presenter->presentMiss());
        }

        return $this->responseFactory->success($match, $presenter);
    }

    /**
     * @param array<array-key, mixed> $data
     * @throws CategorizationInvalidConditionException
     */
    private function condition(array $data): CategorizationCondition
    {
        $condition = $data['condition'] ?? null;
        if (!is_array($condition)) {
            throw CategorizationInvalidConditionException::forShape();
        }

        /** @var array<array-key, mixed> $condition */
        return CategorizationCondition::fromArray($condition);
    }

    /**
     * `conditions` в теле запроса: `null`/отсутствие = нет значения, не-массив
     * → 422 (`forListShape`), элемент-не-массив → 422 (`forShape`). Канонизацию
     * и доп. валидацию полей условий делает сервис.
     *
     * @param array<array-key, mixed> $data
     * @return list<array<array-key, mixed>>|null
     *
     * @throws CategorizationInvalidConditionException
     */
    private function conditions(array $data): ?array
    {
        $conditions = $data['conditions'] ?? null;
        if ($conditions === null) {
            return null;
        }
        if (!is_array($conditions)) {
            throw CategorizationInvalidConditionException::forListShape();
        }

        $items = [];
        foreach (array_values($conditions) as $item) {
            if (!is_array($item)) {
                throw CategorizationInvalidConditionException::forShape();
            }

            /** @var array<array-key, mixed> $item */
            $items[] = $item;
        }

        return $items;
    }

    /**
     * Собирает карту изменений для `CategorizationService::update`: только ключи,
     * реально присутствующие в теле (отсутствующий ключ = не менять).
     *
     * @param array<array-key, mixed> $data
     * @return array<string, mixed>
     *
     * @throws CategorizationInvalidConditionException
     */
    private function changes(array $data): array
    {
        $changes = [];

        if (array_key_exists('priority', $data)) {
            $changes['priority'] = (int) $data['priority'];
        }
        if (array_key_exists('condition', $data)) {
            $changes['condition'] = $this->condition($data);
        }
        if (array_key_exists('categoryId', $data)) {
            $changes['categoryId'] = (int) $data['categoryId'];
        }
        if (array_key_exists('counterpartyId', $data)) {
            $changes['counterpartyId'] = self::nullableInt($data['counterpartyId']);
        }
        if (array_key_exists('isActive', $data)) {
            $changes['isActive'] = filter_var($data['isActive'], FILTER_VALIDATE_BOOL);
        }
        if (array_key_exists('name', $data)) {
            $changes['name'] = self::nullableText($data['name']);
        }
        if (array_key_exists('description', $data)) {
            $changes['description'] = self::nullableText($data['description']);
        }
        if (array_key_exists('conditions', $data)) {
            $changes['conditions'] = $this->conditions($data);
        }
        if (array_key_exists('walletId', $data)) {
            $changes['walletId'] = self::nullableInt($data['walletId']);
        }
        if (array_key_exists('legalEntityId', $data)) {
            $changes['legalEntityId'] = self::nullableInt($data['legalEntityId']);
        }
        if (array_key_exists('projectId', $data)) {
            $changes['projectId'] = self::nullableInt($data['projectId']);
        }
        if (array_key_exists('transactionType', $data)) {
            $changes['transactionType'] = self::nullableText($data['transactionType']);
        }
        if (array_key_exists('minAmount', $data)) {
            $changes['minAmount'] = self::nullableInt($data['minAmount']);
        }
        if (array_key_exists('maxAmount', $data)) {
            $changes['maxAmount'] = self::nullableInt($data['maxAmount']);
        }

        return $changes;
    }

    /**
     * Nullable-число в теле PATCH: `null`/пустая строка = очистить поле.
     */
    private static function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    /**
     * Nullable-текст в теле PATCH: `null` = очистить поле, остальное — строка
     * (валидация уже отсекла не-строки).
     */
    private static function nullableText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return (string) $value;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }
}
