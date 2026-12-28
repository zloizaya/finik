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

namespace App\Module\Imbox\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Imbox\Api\Presenter\ImboxConversationPresenter;
use App\Module\Imbox\Api\Service\ImboxAccessScopeFactory;
use App\Module\Imbox\Application\Service\ImboxServiceInterface;
use App\Module\Imbox\Domain\Enum\ConversationStatus;
use App\Module\Imbox\Domain\Enum\ImboxChannel;
use App\Module\Imbox\Domain\Enum\ImboxLinkEntityType;
use App\Module\Imbox\Domain\Enum\ImboxProvider;
use App\Module\Imbox\Domain\Exception\ImboxException;
use App\Module\Imbox\Domain\ValueObject\ImboxAccessScope;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function array_key_exists;
use function array_unique;
use function array_values;
use function filter_var;
use function is_array;
use function is_bool;
use function is_numeric;
use function is_string;
use function max;
use function min;
use function trim;

use const FILTER_NULL_ON_FAILURE;
use const FILTER_VALIDATE_BOOLEAN;

final readonly class ImboxConversationController
{
    public function __construct(
        private ImboxServiceInterface $service,
        private ImboxAccessScopeFactory $scopeFactory,
        private ImboxConversationPresenter $presenter,
        private CurrentUserIdHolder $currentUser,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/imbox/conversations',
        summary: 'Список бесед imBox',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Постраничный список бесед')],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $params = PaginationParams::fromQuery($request->getQueryParams());
        } catch (\InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $scope = $this->scopeFactory->forCurrentUser();

        try {
            $result = $this->service->getConversations($this->filters($request), $params, $scope);
        } catch (ImboxException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->paginated($result, $this->presenter);
    }

    #[OA\Get(
        path: '/imbox/conversations/poll',
        summary: 'Изменённые беседы для polling',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Беседы, изменённые после since')],
    )]
    public function poll(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $since = $this->dateTime($query['since'] ?? null);
        if ($since === null) {
            return $this->responseFactory->fail(
                'Query parameter "since" must be an ISO date-time.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $limit = $this->int($query['limit'] ?? null);
        $limit = $limit === null ? 100 : min(200, max(1, $limit));

        try {
            $items = $this->service->poll($since, $this->scopeFactory->forCurrentUser(), $limit);
        } catch (ImboxException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($items, new CollectionPresenter($this->presenter));
    }

    #[OA\Get(
        path: '/imbox/conversations/recent',
        summary: 'Последние беседы по связанной сущности',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Последние беседы')],
    )]
    public function recent(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $filters = [];
        foreach (['counterpartyId', 'contactId', 'dealId'] as $field) {
            $value = $this->int($query[$field] ?? null);
            if ($value !== null && $value > 0) {
                $filters[$field] = $value;
            }
        }

        if ($filters === []) {
            return $this->responseFactory->fail(
                'One of counterpartyId, contactId or dealId is required.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $limit = $this->int($query['limit'] ?? null);
        $limit = $limit === null ? 5 : min(50, max(1, $limit));

        try {
            $result = $this->service->getConversations(
                $filters,
                new PaginationParams(1, $limit),
                $this->scopeFactory->forCurrentUser(),
            );
        } catch (ImboxException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success(
            $result->getItems(),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Get(
        path: '/imbox/conversations/{id}',
        summary: 'Беседа imBox',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Беседа')],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $conversation = $this->service->getConversation($id, $this->scopeFactory->forCurrentUser());
        } catch (ImboxException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($conversation, $this->presenter);
    }

    #[OA\Patch(
        path: '/imbox/conversations/{id}/status',
        summary: 'Изменить статус беседы',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Статус изменён')],
    )]
    public function status(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $this->body($request);
        $value = $body['status'] ?? null;
        $status = is_string($value) ? ConversationStatus::tryFrom($value) : null;
        if ($status === null) {
            return $this->responseFactory->fail(
                'Field "status" must be one of: open, closed, needs_reply, no_reply_needed.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $conversation = $this->service->updateStatus(
                $id,
                $status,
                $this->scopeFactory->forCurrentUser(),
                $this->currentUser->get(),
            );
        } catch (ImboxException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($conversation, $this->presenter);
    }

    #[OA\Patch(
        path: '/imbox/conversations/{id}/responsible',
        summary: 'Назначить ответственного',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Ответственный изменён')],
    )]
    public function responsible(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $this->body($request);
        if (!array_key_exists('responsibleUserId', $body)) {
            return $this->responseFactory->fail(
                'Field "responsibleUserId" must be a positive integer or null.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $raw = $body['responsibleUserId'];
        if ($raw === null) {
            $userId = null;
        } else {
            $parsed = $this->int($raw);
            if ($parsed === null || $parsed < 1) {
                return $this->responseFactory->fail(
                    'Field "responsibleUserId" must be a positive integer or null.',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
            $userId = $parsed;
        }

        try {
            $conversation = $this->service->updateResponsible(
                $id,
                $userId,
                $this->scopeFactory->forCurrentUser(),
                $this->currentUser->get(),
            );
        } catch (ImboxException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($conversation, $this->presenter);
    }

    #[OA\Post(
        path: '/imbox/conversations/bulk-status',
        summary: 'Массово изменить статус бесед',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Количество обновлённых бесед')],
    )]
    public function bulkStatus(ServerRequestInterface $request): ResponseInterface
    {
        $body = $this->body($request);
        $statusValue = $body['status'] ?? null;
        $status = is_string($statusValue) ? ConversationStatus::tryFrom($statusValue) : null;
        if ($status === null) {
            return $this->responseFactory->fail(
                'Field "status" must be one of: open, closed, needs_reply, no_reply_needed.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rawIds = $body['ids'] ?? null;
        if (!is_array($rawIds) || $rawIds === []) {
            return $this->responseFactory->fail('Field "ids" must be a non-empty array.', httpCode: 422);
        }

        $ids = [];
        foreach ($rawIds as $rawId) {
            $id = $this->int($rawId);
            if ($id !== null && $id > 0) {
                $ids[] = $id;
            }
        }

        if ($ids === []) {
            return $this->responseFactory->fail('Field "ids" must contain numeric ids.', httpCode: 422);
        }

        try {
            $updated = $this->service->bulkUpdateStatus(
                array_values(array_unique($ids)),
                $status,
                $this->scopeFactory->forCurrentUser(),
                $this->currentUser->get(),
            );
        } catch (ImboxException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success(['updated' => $updated]);
    }

    #[OA\Patch(
        path: '/imbox/conversations/{id}/favorite',
        summary: 'Добавить или убрать беседу из избранного',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Избранное обновлено')],
    )]
    public function favorite(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $this->body($request);
        $value = $body['isFavorite'] ?? null;
        $isFavorite = is_bool($value)
            ? $value
            : (is_string($value)
                ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                : (is_numeric($value) ? (bool) (int) $value : null));
        if ($isFavorite === null) {
            return $this->responseFactory->fail('Field "isFavorite" must be boolean.', httpCode: 422);
        }

        try {
            $conversation = $this->service->markFavorite(
                $id,
                $isFavorite,
                $this->scopeFactory->forCurrentUser(),
                $this->currentUser->get(),
            );
        } catch (ImboxException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($conversation, $this->presenter);
    }

    #[OA\Post(
        path: '/imbox/conversations/{id}/read',
        summary: 'Отметить беседу прочитанной',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Беседа прочитана')],
    )]
    public function read(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $conversation = $this->service->markRead(
                $id,
                $this->scopeFactory->forCurrentUser(),
                $this->currentUser->get(),
            );
        } catch (ImboxException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($conversation, $this->presenter);
    }

    #[OA\Post(
        path: '/imbox/conversations/{id}/link',
        summary: 'Привязать беседу к сущности',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Связь добавлена')],
    )]
    public function link(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $this->body($request);
        $rawType = $body['entityType'] ?? null;
        $type = is_string($rawType) ? ImboxLinkEntityType::tryFromInput($rawType) : null;
        if ($type === null) {
            return $this->responseFactory->fail(
                'Field "entityType" must be one of: deal, contact, counterparty.',
                httpCode: 422,
            );
        }

        $entityId = $this->int($body['entityId'] ?? null);
        if ($entityId === null || $entityId < 1) {
            return $this->responseFactory->fail('Field "entityId" must be a positive integer.', httpCode: 422);
        }

        try {
            $conversation = $this->service->link(
                $id,
                $type,
                $entityId,
                $this->scopeFactory->forCurrentUser(),
            );
        } catch (ImboxException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($conversation, $this->presenter);
    }

    #[OA\Delete(
        path: '/imbox/conversations/{id}/link/{entityType}',
        summary: 'Отвязать беседу от сущности',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Связь удалена')],
    )]
    public function unlink(#[RouteArgument] int $id, #[RouteArgument] string $entityType): ResponseInterface
    {
        $type = ImboxLinkEntityType::tryFromInput($entityType);
        if ($type === null) {
            return $this->responseFactory->fail(
                'Entity type must be one of: deal, contact, counterparty.',
                httpCode: 422,
            );
        }

        try {
            $conversation = $this->service->unlink(
                $id,
                $type,
                $this->scopeFactory->forCurrentUser(),
            );
        } catch (ImboxException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($conversation, $this->presenter);
    }

    private function fail(ImboxException $exception): ResponseInterface
    {
        return $this->responseFactory->fail(
            $exception->getMessage(),
            httpCode: $exception->getHttpStatusCode(),
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    private function filters(ServerRequestInterface $request): array
    {
        $query = $request->getQueryParams();
        $filters = [];

        $provider = $query['provider'] ?? null;
        if (is_string($provider) && ImboxProvider::tryFrom($provider) !== null) {
            $filters['provider'] = $provider;
        }

        $channel = $query['channel'] ?? null;
        if (is_string($channel) && ImboxChannel::tryFrom($channel) !== null) {
            $filters['channel'] = $channel;
        }

        $status = $query['status'] ?? null;
        if (is_string($status) && ConversationStatus::tryFrom($status) !== null) {
            $filters['status'] = $status;
        }

        foreach (['counterpartyId', 'contactId', 'dealId', 'responsibleUserId'] as $field) {
            $value = $this->int($query[$field] ?? null);
            if ($value !== null && $value > 0) {
                $filters[$field] = $value;
            }
        }

        $isFavorite = $query['isFavorite'] ?? null;
        if (is_string($isFavorite)) {
            $parsed = filter_var($isFavorite, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $filters['isFavorite'] = $parsed;
            }
        }

        $search = $query['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $filters['search'] = trim($search);
        }

        $dateFrom = $this->dateTime($query['dateFrom'] ?? null);
        if ($dateFrom !== null) {
            $filters['dateFrom'] = $dateFrom;
        }

        $dateTo = $this->dateTime($query['dateTo'] ?? null);
        if ($dateTo !== null) {
            $filters['dateTo'] = $dateTo;
        }

        $sort = $query['sort'] ?? null;
        if (is_string($sort) && $sort !== '') {
            $filters['sort'] = $sort;
        }

        return $filters;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }

    private function int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }

    private function dateTime(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Throwable) {
            return null;
        }
    }
}
