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
use App\Module\Notification\Api\Presenter\NotificationPresenter;
use App\Module\Notification\Domain\Entity\Notification;
use App\Module\Notification\Domain\Enum\NotificationChannel;
use App\Module\Notification\Domain\Enum\NotificationEvent;
use App\Module\Notification\Domain\Enum\NotificationStatus;
use App\Module\Notification\Domain\Exception\NotificationForbiddenException;
use App\Module\Notification\Domain\Exception\NotificationInvalidRetryException;
use App\Module\Notification\Domain\Exception\NotificationNotFoundException;
use App\Module\Notification\Domain\Service\NotificationServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\ValidatorInterface;

use function ctype_digit;
use function explode;
use function filter_var;
use function is_string;
use function trim;

use const FILTER_VALIDATE_BOOL;

/**
 * Inbox уведомлений текущего пользователя.
 *
 * Доступен любому аутентифицированному пользователю (см.
 * `AUTHENTICATED_ROUTES` в AccessControlMiddleware): правила создаёт админ,
 * а свои уведомления видит каждый.
 */
final readonly class NotificationController
{
    public function __construct(
        private NotificationServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/notifications',
        summary: 'Список уведомлений (inbox)',
        description: 'Собственные уведомления и broadcast-записи. '
            . 'Фильтры: `status` (один или список через запятую), `channel`, `unread`.',
        tags: ['Notification'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'sent', 'failed']), description: 'Статус доставки (можно перечислить через запятую)'),
            new OA\Parameter(name: 'channel', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['in_app', 'email', 'telegram', 'webhook']), description: 'Канал доставки (можно перечислить через запятую)'),
            new OA\Parameter(name: 'unread', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Только непрочитанные'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
            new OA\Parameter(name: 'event', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['budget.threshold', 'invoice.overdue', 'balance.low', 'scheduled.due', 'contract.expiring', 'employee.document_expiring', 'employee.contract_expiring', 'employee.probation_ending', 'employee.birthday']), description: 'Фильтр по событию'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница уведомлений', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        // Фильтры status/channel принимают и одиночное значение, и список через запятую,
        // поэтому нормализуем их ДО валидации: иначе `In` проверял бы строку «a,b» целиком.
        $status = $this->list($query['status'] ?? null);
        $channel = $this->list($query['channel'] ?? null);

        $params = $query;
        $params['status'] = $status;
        $params['channel'] = $channel;

        $result = $this->validator->validate(
            $params,
            [
                'status' => [new Each(new In(NotificationStatus::values()), skipOnEmpty: true)],
                'channel' => [new Each(new In(NotificationChannel::values()), skipOnEmpty: true)],
                'event' => [new In(NotificationEvent::values(), skipOnEmpty: true)],
                'unread' => [new BooleanValue(skipOnEmpty: true)],
            ] + PaginationParams::rules(),
        );

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->listForUser(
            $this->currentUserId($request),
            $status,
            $channel,
            isset($query['unread']) ? filter_var($query['unread'], FILTER_VALIDATE_BOOL) : null,
            isset($query['event']) ? (string) $query['event'] : null,
            PaginationParams::fromQuery($query),
        );

        $userId = $this->currentUserId($request);
        $ids = [];

        foreach ($page->getItems() as $item) {
            $id = $item->getId();

            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $this->responseFactory->paginated($page, new NotificationPresenter($this->service->readAtMapForUser($userId, $ids)));
    }

    #[OA\Get(
        path: '/notifications/unread-count',
        summary: 'Количество непрочитанных уведомлений (для бейджа)',
        tags: ['Notification'],
        responses: [
            new OA\Response(response: 200, description: 'Счётчик непрочитанных', content: new OA\JsonContent(type: 'object', properties: [new OA\Property(property: 'data', type: 'object', properties: [new OA\Property(property: 'unread', type: 'integer', example: 3)])])),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function unreadCount(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->success([
            'unread' => $this->service->unreadCount($this->currentUserId($request)),
        ]);
    }

    #[OA\Get(
        path: '/notifications/{id}',
        summary: 'Уведомление по id',
        tags: ['Notification'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Уведомление', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Не найдено или нет доступа', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function view(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        try {
            $notification = $this->service->view($id, $this->currentUserId($request));
        } catch (NotificationForbiddenException) {
            return $this->responseFactory->notFound('Notification not found.');
        } catch (NotificationNotFoundException) {
            return $this->responseFactory->notFound('Notification not found.');
        }

        return $this->responseFactory->success($notification, new NotificationPresenter($this->readAtByUser($request, $notification)));
    }

    #[OA\Post(
        path: '/notifications/{id}/read',
        summary: 'Отметить уведомление прочитанным',
        tags: ['Notification'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Уведомление', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Не найдено или нет доступа', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function read(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        try {
            $notification = $this->service->markRead($id, $this->currentUserId($request));
        } catch (NotificationForbiddenException|NotificationNotFoundException) {
            return $this->responseFactory->notFound('Notification not found.');
        }

        return $this->responseFactory->success($notification, new NotificationPresenter($this->readAtByUser($request, $notification)));
    }

    #[OA\Post(
        path: '/notifications/read-all',
        summary: 'Отметить все свои уведомления прочитанными',
        tags: ['Notification'],
        responses: [
            new OA\Response(response: 200, description: 'Сколько отмечено', content: new OA\JsonContent(type: 'object')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function readAll(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->success([
            'marked' => $this->service->markAllRead($this->currentUserId($request)),
        ]);
    }

    #[OA\Post(
        path: '/notifications/{id}/retry',
        summary: 'Повторить доставку уведомления',
        description: 'Возвращает failed-уведомление в очередь; фактическую отправку выполняет `notification:process`.',
        tags: ['Notification'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Уведомление в статусе pending', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Не найдено или нет доступа', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Повтор возможен только для failed', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function retry(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        try {
            $notification = $this->service->retry($id, $this->currentUserId($request));
        } catch (NotificationForbiddenException|NotificationNotFoundException) {
            return $this->responseFactory->notFound('Notification not found.');
        } catch (NotificationInvalidRetryException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::CONFLICT,
            );
        }

        return $this->responseFactory->success($notification, new NotificationPresenter($this->readAtByUser($request, $notification)));
    }

    #[OA\Delete(
        path: '/notifications/{id}',
        summary: 'Удалить уведомление из inbox',
        tags: ['Notification'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Удалённое уведомление', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Не найдено или нет доступа', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function delete(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        try {
            $notification = $this->service->delete($id, $this->currentUserId($request));
        } catch (NotificationForbiddenException|NotificationNotFoundException) {
            return $this->responseFactory->notFound('Notification not found.');
        }

        return $this->responseFactory->success($notification, new NotificationPresenter($this->readAtByUser($request, $notification)));
    }

    /** @return array<int, string> */
    private function readAtByUser(ServerRequestInterface $request, mixed $notification): array
    {
        if ($notification instanceof Notification) {
            $id = $notification->getId();

            if ($id !== null) {
                return $this->service->readAtMapForUser($this->currentUserId($request), [$id]);
            }
        }

        return [];
    }

    /**
     * `userId` кладёт AuthenticationMiddleware; приводим к int (в БД users.id int).
     */
    private function currentUserId(ServerRequestInterface $request): int
    {
        $userId = $request->getAttribute('userId');

        if (!is_string($userId) || !ctype_digit($userId)) {
            return 0;
        }

        return (int) $userId;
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
