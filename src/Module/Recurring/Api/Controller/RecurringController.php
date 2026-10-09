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

namespace App\Module\Recurring\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Recurring\Api\Presenter\RecurringRulePresenter;
use App\Module\Recurring\Domain\Enum\RecurrenceFrequency;
use App\Module\Recurring\Domain\Exception\RecurringRuleNotFoundException;
use App\Module\Recurring\Domain\Service\RecurringServiceInterface;
use App\Module\Recurring\Domain\ValueObject\TransactionTemplate;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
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

use function array_key_exists;
use function in_array;
use function is_array;
use function is_bool;
use function is_string;
use function strtolower;

final readonly class RecurringController
{
    public function __construct(
        private RecurringServiceInterface $recurringService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/recurring-rules',
        summary: 'Список правил повторов',
        tags: ['Recurring'],
        parameters: [
            new OA\Parameter(name: 'isActive', in: 'query', schema: new OA\Schema(type: 'boolean'), description: 'Фильтр по активности'),
            new OA\Parameter(name: 'frequency', in: 'query', schema: new OA\Schema(type: 'string', enum: ['daily', 'weekly', 'monthly', 'quarterly', 'yearly']), description: 'Фильтр по периодичности'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список правил повторов'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'frequency' => [new In(RecurrenceFrequency::values(), skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $rules = $this->recurringService->findAll(
            isset($data['isActive']) ? $this->queryBool($data['isActive']) : null,
            isset($data['frequency']) ? (string) $data['frequency'] : null,
        );

        return $this->responseFactory->success(
            $rules,
            new CollectionPresenter(new RecurringRulePresenter()),
        );
    }

    #[OA\Get(
        path: '/recurring-rules/{id}',
        summary: 'Получить правило повтора по id',
        tags: ['Recurring'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID правила'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Правило найдено'),
            new OA\Response(response: 404, description: 'Правило не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $rule = $this->recurringService->findById($id);

        if ($rule === null) {
            return $this->responseFactory->notFound('Recurring rule not found.');
        }

        return $this->responseFactory->success($rule, new RecurringRulePresenter());
    }

    #[OA\Post(
        path: '/recurring-rules',
        summary: 'Создать правило повтора',
        tags: ['Recurring'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'frequency', 'startDate', 'template'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Зарплата'),
                    new OA\Property(property: 'frequency', type: 'string', enum: ['daily', 'weekly', 'monthly', 'quarterly', 'yearly']),
                    new OA\Property(property: 'interval', type: 'integer', minimum: 1, maximum: 365, default: 1, description: 'Период повтора (ежедневно/еженедельно/ежемесячно… × interval)'),
                    new OA\Property(property: 'dayOfWeek', type: 'integer', nullable: true, description: 'День недели 1..7 (для weekly)'),
                    new OA\Property(property: 'dayOfMonth', type: 'integer', nullable: true, description: 'День месяца 1..31 (для monthly/quarterly/yearly)'),
                    new OA\Property(property: 'startDate', type: 'string', format: 'date', example: '2026-10-01'),
                    new OA\Property(property: 'endDate', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'template', description: 'Шаблон транзакции', type: 'object', required: ['type', 'amount', 'walletId'], properties: [
                        new OA\Property(property: 'type', type: 'string', enum: ['income', 'expense']),
                        new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, description: 'Сумма в копейках'),
                        new OA\Property(property: 'walletId', type: 'integer', minimum: 1),
                        new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
                        new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                        new OA\Property(property: 'description', type: 'string', nullable: true),
                        new OA\Property(property: 'vatRate', type: 'integer', nullable: true, description: 'Ставка НДС 0..100'),
                    ]),
                    new OA\Property(property: 'autoCreate', type: 'boolean', default: false, description: 'Автосоздание транзакций в runDue'),
                    new OA\Property(property: 'isActive', type: 'boolean', default: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Правило создано'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->bodyOrEmpty($request);

        $result = $this->validator->validate($data, $this->createRules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $templateResult = $this->validator->validate(
            $this->templateOrEmpty($data),
            $this->templateRules(),
        );
        if (!$templateResult->isValid()) {
            return $this->responseFactory->failValidation($templateResult);
        }

        try {
            $rule = $this->recurringService->create(
                name: $this->string($data, 'name', ''),
                frequency: $this->string($data, 'frequency', ''),
                interval: (int) ($data['interval'] ?? 1),
                dayOfWeek: isset($data['dayOfWeek']) && $data['dayOfWeek'] !== '' ? (int) $data['dayOfWeek'] : null,
                dayOfMonth: isset($data['dayOfMonth']) && $data['dayOfMonth'] !== '' ? (int) $data['dayOfMonth'] : null,
                startDate: $this->parseDate((string) $data['startDate']),
                endDate: isset($data['endDate']) && $data['endDate'] !== '' ? $this->parseDate((string) $data['endDate']) : null,
                template: $this->buildTemplate($data),
                autoCreate: isset($data['autoCreate']) ? (bool) $data['autoCreate'] : false,
                isActive: isset($data['isActive']) ? (bool) $data['isActive'] : true,
            );
        } catch (WalletNotFoundException | CategoryNotFoundException) {
            return $this->responseFactory->notFound('Wallet or category not found.');
        } catch (InvalidArgumentException) {
            return $this->responseFactory->fail(
                'Invalid recurring rule data.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory
            ->success($rule, new RecurringRulePresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/recurring-rules/{id}',
        summary: 'Обновить правило повтора',
        tags: ['Recurring'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID правила'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'frequency', type: 'string', enum: ['daily', 'weekly', 'monthly', 'quarterly', 'yearly']),
                    new OA\Property(property: 'interval', type: 'integer', minimum: 1, maximum: 365),
                    new OA\Property(property: 'dayOfWeek', type: 'integer', nullable: true),
                    new OA\Property(property: 'dayOfMonth', type: 'integer', nullable: true),
                    new OA\Property(property: 'startDate', type: 'string', format: 'date'),
                    new OA\Property(property: 'endDate', type: 'string', format: 'date', nullable: true, description: 'null — снять ограничение'),
                    new OA\Property(property: 'template', description: 'Шаблон транзакции', type: 'object', properties: [
                        new OA\Property(property: 'type', type: 'string', enum: ['income', 'expense']),
                        new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1),
                        new OA\Property(property: 'walletId', type: 'integer', minimum: 1),
                        new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
                        new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                        new OA\Property(property: 'description', type: 'string', nullable: true),
                        new OA\Property(property: 'vatRate', type: 'integer', nullable: true),
                    ]),
                    new OA\Property(property: 'autoCreate', type: 'boolean'),
                    new OA\Property(property: 'isActive', type: 'boolean'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Правило обновлено'),
            new OA\Response(response: 404, description: 'Правило не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->bodyOrEmpty($request);

        $result = $this->validator->validate($data, $this->updateRules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        if (array_key_exists('template', $data)) {
            $templateResult = $this->validator->validate(
                $this->templateOrEmpty($data),
                $this->templateRules(),
            );
            if (!$templateResult->isValid()) {
                return $this->responseFactory->failValidation($templateResult);
            }
        }

        $fields = [];
        foreach (array_keys($data) as $key) {
            if (in_array($key, [
                'name',
                'frequency',
                'interval',
                'dayOfWeek',
                'dayOfMonth',
                'startDate',
                'endDate',
                'template',
                'autoCreate',
                'isActive',
            ], true)) {
                $fields[$key] = $data[$key];
            }
        }
        if (array_key_exists('template', $fields)) {
            $fields['template'] = $this->buildTemplate($data);
        }
        if (array_key_exists('startDate', $fields)) {
            $fields['startDate'] = $this->parseDate((string) $fields['startDate']);
        }
        if (array_key_exists('endDate', $fields)) {
            $fields['endDate'] = $fields['endDate'] !== null && $fields['endDate'] !== ''
                ? $this->parseDate((string) $fields['endDate'])
                : null;
        }

        try {
            $rule = $this->recurringService->update($id, $fields);
        } catch (RecurringRuleNotFoundException) {
            return $this->responseFactory->notFound('Recurring rule not found.');
        } catch (WalletNotFoundException | CategoryNotFoundException) {
            return $this->responseFactory->notFound('Wallet or category not found.');
        } catch (InvalidArgumentException) {
            return $this->responseFactory->fail(
                'Invalid recurring rule data.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($rule, new RecurringRulePresenter());
    }

    #[OA\Delete(
        path: '/recurring-rules/{id}',
        summary: 'Удалить правило повтора',
        tags: ['Recurring'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID правила'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Правило удалено'),
            new OA\Response(response: 404, description: 'Правило не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->recurringService->delete($id);
        } catch (RecurringRuleNotFoundException) {
            return $this->responseFactory->notFound('Recurring rule not found.');
        }

        return $this->responseFactory->success();
    }

    #[OA\Parameter(
        name: 'Idempotency-Key',
        in: 'header',
        required: false,
        description: 'Ключ идемпотентности: 8..255 символов (A-Z, a-z, 0-9, `.`, `_`, `:`, `-`). Повтор запроса с тем же ключом и тем же телом возвращает сохранённый ответ и НЕ выполняет операцию повторно; в ответе будет заголовок `Idempotency-Replayed`. Срок жизни ключа — 24 часа.',
        schema: new OA\Schema(type: 'string', minLength: 8, maxLength: 255),
    )]
    #[OA\Post(
        path: '/recurring-rules/{id}/run-now',
        summary: 'Создать транзакцию по шаблону правила немедленно',
        tags: ['Recurring'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID правила'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'date', type: 'string', format: 'date', nullable: true, description: 'Дата транзакции, по умолчанию — сегодня'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Транзакция создана, правило обновлено'),
            new OA\Response(response: 404, description: 'Правило/кошелёк/категория не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или невалидный шаблон', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function runNow(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->bodyOrEmpty($request);

        $result = $this->validator->validate($data, [
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $rule = $this->recurringService->runNow(
                $id,
                isset($data['date']) && $data['date'] !== ''
                    ? $this->parseDate((string) $data['date'])
                    : null,
            );
        } catch (RecurringRuleNotFoundException) {
            return $this->responseFactory->notFound('Recurring rule not found.');
        } catch (WalletNotFoundException | CategoryNotFoundException) {
            return $this->responseFactory->notFound('Wallet or category not found.');
        } catch (InvalidArgumentException) {
            return $this->responseFactory->fail(
                'Invalid recurring rule template.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($rule, new RecurringRulePresenter());
    }

    #[OA\Post(
        path: '/recurring-rules/{id}/toggle',
        summary: 'Включить/выключить правило',
        tags: ['Recurring'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID правила'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['isActive'],
                properties: [
                    new OA\Property(property: 'isActive', type: 'boolean', example: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Правило обновлено'),
            new OA\Response(response: 404, description: 'Правило не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function toggle(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->bodyOrEmpty($request);

        $result = $this->validator->validate($data, [
            'isActive' => [new Required(), new BooleanValue()],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $rule = $this->recurringService->toggle($id, (bool) $data['isActive']);
        } catch (RecurringRuleNotFoundException) {
            return $this->responseFactory->notFound('Recurring rule not found.');
        }

        return $this->responseFactory->success($rule, new RecurringRulePresenter());
    }

    /**
     * @return array<string, list<object>>
     */
    private function createRules(): array
    {
        return [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'frequency' => [new Required(), new In(RecurrenceFrequency::values())],
            'interval' => [new Integer(min: 1, max: 365, skipOnEmpty: true)],
            'dayOfWeek' => [new Integer(min: 1, max: 7, skipOnEmpty: true)],
            'dayOfMonth' => [new Integer(min: 1, max: 31, skipOnEmpty: true)],
            'startDate' => [new Required(), new Date(format: 'php:Y-m-d')],
            'endDate' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'template' => [new Required()],
            'autoCreate' => [new BooleanValue(skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ];
    }

    /**
     * @return array<string, list<object>>
     */
    private function updateRules(): array
    {
        return [
            'name' => [new StringValue(skipOnEmpty: true), new Length(min: 1, max: 255, skipOnEmpty: true)],
            'frequency' => [new In(RecurrenceFrequency::values(), skipOnEmpty: true)],
            'interval' => [new Integer(min: 1, max: 365, skipOnEmpty: true)],
            'dayOfWeek' => [new Integer(min: 1, max: 7, skipOnEmpty: true)],
            'dayOfMonth' => [new Integer(min: 1, max: 31, skipOnEmpty: true)],
            'startDate' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'endDate' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'template' => [],
            'autoCreate' => [new BooleanValue(skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ];
    }

    /**
     * @return array<string, list<object>>
     */
    private function templateRules(): array
    {
        return [
            'type' => [new Required(), new In(['income', 'expense'])],
            'amount' => [new Required(), new Integer(min: 1)],
            'walletId' => [new Required(), new Integer(min: 1)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true)],
            'vatRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
        ];
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function templateOrEmpty(array $data): array
    {
        $template = $data['template'] ?? null;

        return is_array($template) ? $template : [];
    }

    /**
     * @param array<mixed> $data
     */
    private function buildTemplate(array $data): TransactionTemplate
    {
        $template = $this->templateOrEmpty($data);

        return new TransactionTemplate(
            type: $this->string($template, 'type', ''),
            amount: (int) ($template['amount'] ?? 0),
            walletId: (int) ($template['walletId'] ?? 0),
            categoryId: isset($template['categoryId']) && $template['categoryId'] !== '' ? (int) $template['categoryId'] : null,
            counterpartyId: isset($template['counterpartyId']) && $template['counterpartyId'] !== '' ? (int) $template['counterpartyId'] : null,
            description: isset($template['description']) && $template['description'] !== '' ? (string) $template['description'] : null,
            vatRate: isset($template['vatRate']) && $template['vatRate'] !== '' ? (int) $template['vatRate'] : null,
        );
    }

    /**
     * @return array<mixed>
     */
    private function bodyOrEmpty(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }

    /**
     * @param array<mixed> $data
     */
    private function string(array $data, string $key, string $default): string
    {
        $value = $data[$key] ?? $default;

        return is_string($value) ? $value : $default;
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    /**
     * Преобразует query-параметр булева значения (строка из ?isActive=false)
     * в bool. Валидатор BooleanValue уже гарантировал корректность формы.
     */
    private function queryBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return !in_array(strtolower((string) $value), ['false', 'off', 'no', '0'], true);
    }
}