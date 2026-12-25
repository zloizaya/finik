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

namespace App\Module\Audit\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Audit\Api\Presenter\AuditLogPresenter;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\ValidatorInterface;

use function array_filter;

final readonly class AuditController
{
    public function __construct(
        private AuditServiceInterface $auditService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
        private UserRepositoryInterface $users,
    ) {
    }

    #[OA\Get(
        path: '/audit',
        summary: 'Журнал аудита (список)',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Audit'],
        parameters: [
            new OA\Parameter(name: 'entityType', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Тип сущности (wallet, transaction, …)'),
            new OA\Parameter(name: 'entityId', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Id сущности'),
            new OA\Parameter(name: 'userId', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Id пользователя'),
            new OA\Parameter(name: 'action', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['create', 'update', 'delete', 'restore', 'approve', 'reject', 'sync']), description: 'Действие'),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date'), description: 'Дата начала (Y-m-d)'),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date'), description: 'Дата конца (Y-m-d)'),
            new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['createdAt', 'user'], default: 'createdAt'), description: 'Поле сортировки'),
            new OA\Parameter(name: 'order', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'], default: 'desc'), description: 'Направление сортировки'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница журнала аудита', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'action' => [new In(['create', 'update', 'delete', 'restore', 'approve', 'reject', 'sync'], skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'sort' => [new In(['createdAt', 'user'], skipOnEmpty: true)],
            'order' => [new In(['asc', 'desc'], skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $filters = array_filter([
            'entityType' => isset($query['entityType']) ? (string) $query['entityType'] : null,
            'entityId' => isset($query['entityId']) ? (string) $query['entityId'] : null,
            'userId' => isset($query['userId']) ? (string) $query['userId'] : null,
            'action' => isset($query['action']) ? (string) $query['action'] : null,
            'from' => isset($query['from']) ? (string) $query['from'] : null,
            'to' => isset($query['to']) ? (string) $query['to'] : null,
            'sort' => isset($query['sort']) ? (string) $query['sort'] : null,
            'order' => isset($query['order']) ? (string) $query['order'] : null,
        ], static fn(?string $value): bool => $value !== null && $value !== '');

        $logs = $this->auditService->historyPage(PaginationParams::fromQuery($query), $filters);

        return $this->responseFactory->paginated(
            $logs,
            new AuditLogPresenter($this->users),
        );
    }

    #[OA\Get(
        path: '/audit/{id}',
        summary: 'Запись аудита по id',
        tags: ['Audit'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID записи'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Запись найдена'),
            new OA\Response(response: 404, description: 'Запись не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id, AuditServiceInterface $auditService): ResponseInterface
    {
        $log = $auditService->findById($id);

        if ($log === null) {
            return $this->responseFactory->notFound('Audit log not found.');
        }

        return $this->responseFactory->success($log, new AuditLogPresenter($this->users));
    }

    #[OA\Get(
        path: '/audit/entities/{type}/{id}/history',
        summary: 'История изменений сущности',
        tags: ['Audit'],
        parameters: [
            new OA\Parameter(name: 'type', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Тип сущности'),
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Id сущности'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'История сущности'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function history(#[RouteArgument] string $type, #[RouteArgument] string $id): ResponseInterface
    {
        $logs = $this->auditService->history($type, $id);

        return $this->responseFactory->success(
            $logs,
            new CollectionPresenter(new AuditLogPresenter($this->users)),
        );
    }
}