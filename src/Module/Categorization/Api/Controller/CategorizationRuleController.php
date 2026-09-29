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
use App\Module\Categorization\Domain\Exception\CategorizationInvalidConditionException;
use App\Module\Categorization\Domain\Exception\CategorizationRuleNotFoundException;
use App\Module\Categorization\Domain\Service\CategorizationServiceInterface;
use App\Module\Categorization\Domain\ValueObject\CategorizationCondition;
use App\Module\Categorization\Domain\ValueObject\CategorizationContext;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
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
    ];

    public function __construct(
        private CategorizationServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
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

        return $this->responseFactory->paginated($page, new CategorizationRulePresenter());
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

        return $this->responseFactory->success($rule, new CategorizationRulePresenter());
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
                        description: 'Условие: поле (description|purpose|counterpartyInn), оператор (contains|equals|startsWith|regex) и значение. '
                            . 'description и purpose — синонимы текста операции; сравнение регистронезависимое.',
                        example: ['field' => 'description', 'operator' => 'contains', 'value' => 'аренд'],
                    ),
                    new OA\Property(property: 'categoryId', type: 'integer', example: 12, description: 'Категория, которую проставляет правило'),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true, example: null, description: 'Необязательное ограничение правила одним контрагентом'),
                    new OA\Property(property: 'isActive', type: 'boolean', example: true),
                ],
                required: ['priority', 'condition', 'categoryId'],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Созданное правило', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Категория или контрагент не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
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
            ],
        );

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $rule = $this->service->create(
                (int) $data['priority'],
                $this->condition($data),
                (int) $data['categoryId'],
                isset($data['counterpartyId']) ? (int) $data['counterpartyId'] : null,
                isset($data['isActive']) ? filter_var($data['isActive'], FILTER_VALIDATE_BOOL) : true,
            );
        } catch (CategorizationInvalidConditionException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (CategoryNotFoundException|CounterpartyNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($rule, new CategorizationRulePresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/categorization-rules/{id}',
        summary: 'Изменить правило категоризации',
        description: 'Все поля опциональны, хотя бы одно должно быть передано. '
            . '`"counterpartyId": null` снимает ограничение правила по контрагенту.',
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
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Изменённое правило', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Правило, категория или контрагент не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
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
            $rule = $this->service->update(
                $id,
                array_key_exists('priority', $data) ? (int) $data['priority'] : null,
                array_key_exists('condition', $data) ? $this->condition($data) : null,
                array_key_exists('categoryId', $data) ? (int) $data['categoryId'] : null,
                array_key_exists('counterpartyId', $data) ? $this->counterpartyId($data) : null,
                array_key_exists('counterpartyId', $data),
                array_key_exists('isActive', $data) ? filter_var($data['isActive'], FILTER_VALIDATE_BOOL) : null,
            );
        } catch (CategorizationRuleNotFoundException) {
            return $this->responseFactory->notFound('Categorization rule not found.');
        } catch (CategorizationInvalidConditionException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (CategoryNotFoundException|CounterpartyNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($rule, new CategorizationRulePresenter());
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

        $presenter = new CategorizationMatchPresenter();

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
     * `counterpartyId: null` означает «снять ограничение», любое другое
     * значение приводится к int (валидация уже отсекла мусор).
     *
     * @param array<array-key, mixed> $data
     */
    private function counterpartyId(array $data): ?int
    {
        $value = $data['counterpartyId'] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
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
