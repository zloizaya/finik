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

namespace App\Module\Notification\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Notification\Api\Presenter\NotificationRulePresenter;
use App\Module\Notification\Domain\Enum\NotificationChannel;
use App\Module\Notification\Domain\Enum\NotificationEvent;
use App\Module\Notification\Domain\Exception\NotificationInvalidConditionsException;
use App\Module\Notification\Domain\Exception\NotificationInvalidRecipientException;
use App\Module\Notification\Domain\Exception\NotificationRuleNotFoundException;
use App\Module\Notification\Domain\Exception\NotificationUnknownChannelException;
use App\Module\Notification\Domain\Exception\NotificationUnknownEventException;
use App\Module\Notification\Domain\Service\NotificationRuleServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\AnyRule;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Number;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function array_values;
use function explode;
use function filter_var;
use function is_array;
use function is_scalar;
use function is_string;
use function trim;

use const FILTER_VALIDATE_BOOL;

/**
 * Правила уведомлений: CRUD для администратора.
 *
 * `conditions` — объект «ключ => скаляр» (фильтр контекста события плюс
 * служебный `throttleHours`), `recipients` — список email / chat_id / url /
 * userId (для in_app).
 */
final readonly class NotificationRuleController
{
    public function __construct(
        private NotificationRuleServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/notification-rules',
        summary: 'Список правил уведомлений',
        description: 'Фильтры: `event`, `channel`, `isActive` (значения можно перечислять через запятую).',
        tags: ['Notification'],
        parameters: [
            new OA\Parameter(name: 'event', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Бизнес-событие (список через запятую)'),
            new OA\Parameter(name: 'channel', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Канал (список через запятую)'),
            new OA\Parameter(name: 'isActive', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Только активные/неактивные'),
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

        // Фильтры event/channel принимают и одиночное значение, и список через запятую:
        // нормализуем ДО валидации, иначе неизвестное значение молча даёт пустую выдачу.
        $event = $this->list($query['event'] ?? null);
        $channel = $this->list($query['channel'] ?? null);

        $params = $query;
        $params['event'] = $event;
        $params['channel'] = $channel;

        $result = $this->validator->validate(
            $params,
            [
                'event' => [new Each(new In(NotificationEvent::values()), skipOnEmpty: true)],
                'channel' => [new Each(new In(NotificationChannel::values()), skipOnEmpty: true)],
                'isActive' => [new BooleanValue(skipOnEmpty: true)],
            ] + PaginationParams::rules(),
        );

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->list(
            $event,
            $channel,
            isset($query['isActive']) ? filter_var($query['isActive'], FILTER_VALIDATE_BOOL) : null,
            PaginationParams::fromQuery($query),
        );

        return $this->responseFactory->paginated($page, new NotificationRulePresenter());
    }

    #[OA\Get(
        path: '/notification-rules/{id}',
        summary: 'Правило уведомления по id',
        tags: ['Notification'],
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
        } catch (NotificationRuleNotFoundException) {
            return $this->responseFactory->notFound('Notification rule not found.');
        }

        return $this->responseFactory->success($rule, new NotificationRulePresenter());
    }

    #[OA\Post(
        path: '/notification-rules',
        summary: 'Создать правило уведомления',
        tags: ['Notification'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', example: 'Лимит бюджета маркетинг'),
                    new OA\Property(property: 'event', type: 'string', enum: ['budget.threshold', 'invoice.overdue', 'balance.low', 'scheduled.due', 'contract.expiring', 'employee.document_expiring', 'employee.contract_expiring', 'employee.probation_ending', 'employee.birthday'], example: 'budget.threshold'),
                    new OA\Property(property: 'channel', type: 'string', enum: ['in_app', 'email', 'telegram', 'webhook'], example: 'in_app'),
                    new OA\Property(
                        property: 'conditions',
                        type: 'object',
                        additionalProperties: true,
                        description: 'Фильтр по контексту события. Обычные ключи — точное совпадение; '
                            . 'служебные: throttleHours (окно дублей, ч), percentAtLeast (порог в %), '
                            . 'balanceBelow (остаток в копейках), daysLeftBelow (дней до даты).',
                        example: ['budgetId' => 3, 'throttleHours' => 12],
                    ),
                    new OA\Property(property: 'recipients', type: 'array', items: new OA\Items(type: 'string'), example: ['finance@example.com']),
                    new OA\Property(property: 'subject', type: 'string', nullable: true, example: 'Бюджет {budgetName}: {percent}%'),
                    new OA\Property(property: 'isActive', type: 'boolean', example: true),
                ],
                required: ['name', 'event', 'channel'],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Созданное правило', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->bodyOrEmpty($request);

        $rules = [
            'name' => [new Required(), new Length(min: 1, max: 128)],
            'event' => [new Required(), new In(NotificationEvent::values())],
            'channel' => [new Required(), new In(NotificationChannel::values())],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ];
        // null/отсутствие = значение по умолчанию, поэтому такие поля не валидируем
        if (($data['conditions'] ?? null) !== null) {
            $rules['conditions'] = [new Each(self::scalarRule())];
        }
        if (($data['recipients'] ?? null) !== null) {
            $rules['recipients'] = [new Each([new StringValue(), new Length(min: 1, max: 255)])];
        }
        if (($data['subject'] ?? null) !== null) {
            $rules['subject'] = [new StringValue(), new Length(max: 255)];
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $rule = $this->service->create(
                (string) $data['name'],
                (string) $data['event'],
                (string) $data['channel'],
                $this->conditions($data),
                $this->recipients($data),
                isset($data['subject']) ? (string) $data['subject'] : null,
                isset($data['isActive']) ? filter_var($data['isActive'], FILTER_VALIDATE_BOOL) : true,
            );
        } catch (NotificationUnknownEventException|NotificationUnknownChannelException|NotificationInvalidRecipientException|NotificationInvalidConditionsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($rule, new NotificationRulePresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/notification-rules/{id}',
        summary: 'Изменить правило уведомления',
        description: 'Все поля опциональны; передача `recipients: []` очищает список. '
            . 'Хотя бы одно поле должно быть передано.',
        tags: ['Notification'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'event', type: 'string', enum: ['budget.threshold', 'invoice.overdue', 'balance.low', 'scheduled.due', 'contract.expiring', 'employee.document_expiring', 'employee.contract_expiring', 'employee.probation_ending', 'employee.birthday']),
                    new OA\Property(property: 'channel', type: 'string', enum: ['in_app', 'email', 'telegram', 'webhook']),
                    new OA\Property(property: 'conditions', type: 'object', additionalProperties: true),
                    new OA\Property(property: 'recipients', type: 'array', items: new OA\Items(type: 'string')),
                    new OA\Property(property: 'subject', type: 'string', nullable: true),
                    new OA\Property(property: 'isActive', type: 'boolean'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Изменённое правило', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Правило не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->bodyOrEmpty($request);

        $rules = [];
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 128)];
        }
        if (array_key_exists('event', $data)) {
            $rules['event'] = [new In(NotificationEvent::values())];
        }
        if (array_key_exists('channel', $data)) {
            $rules['channel'] = [new In(NotificationChannel::values())];
        }
        if (array_key_exists('conditions', $data)) {
            $rules['conditions'] = [new Each(self::scalarRule())];
        }
        if (array_key_exists('recipients', $data)) {
            $rules['recipients'] = [new Each([new StringValue(), new Length(min: 1, max: 255)])];
        }
        if (array_key_exists('subject', $data) && $data['subject'] !== null) {
            $rules['subject'] = [new StringValue(), new Length(max: 255)];
        }
        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }

        // Явный null тоже считается переданным полем (например, очистка subject),
        // поэтому проверяем наличие ключей, а не собранные правила.
        $hasKnownField = false;
        foreach (['name', 'event', 'channel', 'conditions', 'recipients', 'subject', 'isActive'] as $field) {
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
                array_key_exists('name', $data) ? (string) $data['name'] : null,
                array_key_exists('event', $data) ? (string) $data['event'] : null,
                array_key_exists('channel', $data) ? (string) $data['channel'] : null,
                array_key_exists('conditions', $data) ? $this->conditions($data) : null,
                array_key_exists('recipients', $data) ? $this->recipients($data) : null,
                array_key_exists('subject', $data) && $data['subject'] !== null ? (string) $data['subject'] : null,
                array_key_exists('subject', $data),
                array_key_exists('isActive', $data) ? filter_var($data['isActive'], FILTER_VALIDATE_BOOL) : null,
            );
        } catch (NotificationRuleNotFoundException) {
            return $this->responseFactory->notFound('Notification rule not found.');
        } catch (NotificationUnknownEventException|NotificationUnknownChannelException|NotificationInvalidRecipientException|NotificationInvalidConditionsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($rule, new NotificationRulePresenter());
    }

    #[OA\Delete(
        path: '/notification-rules/{id}',
        summary: 'Удалить правило уведомления',
        tags: ['Notification'],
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
        } catch (NotificationRuleNotFoundException) {
            return $this->responseFactory->notFound('Notification rule not found.');
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function conditions(array $data): array
    {
        $conditions = $data['conditions'] ?? null;

        return is_array($conditions) ? $conditions : [];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<string>
     */
    private function recipients(array $data): array
    {
        $recipients = $data['recipients'] ?? null;
        if (!is_array($recipients)) {
            return [];
        }

        $items = [];
        foreach ($recipients as $recipient) {
            if (is_scalar($recipient)) {
                $items[] = (string) $recipient;
            }
        }

        return $items;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function bodyOrEmpty(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }

    /**
     * Значение условия — любое скалярное (строка, число, bool) либо null.
     */
    private static function scalarRule(): AnyRule
    {
        return new AnyRule([new StringValue(), new Number(), new BooleanValue()]);
    }

    /**
     * Значение фильтра «a,b» или одиночное значение → список строк.
     *
     * @return list<string>
     */
    private function list(mixed $value): array
    {
        if (!is_string($value) || $value === '') {
            return [];
        }

        $items = [];
        foreach (explode(',', $value) as $item) {
            $item = trim($item);
            if ($item !== '') {
                $items[] = $item;
            }
        }

        return $items;
    }
}
