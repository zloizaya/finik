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

namespace App\Module\Bizon365\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Bizon365\Domain\Exception\Bizon365Exception;
use App\Module\Bizon365\Domain\Exception\Bizon365NotFoundException;
use App\Module\Bizon365\Domain\Service\Bizon365SettingsServiceInterface;
use App\Module\Bizon365\Domain\Service\Bizon365SyncServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function array_key_exists;
use function is_array;
use function is_scalar;
use function trim;

final readonly class Bizon365SyncController
{
    public function __construct(
        private Bizon365SyncServiceInterface $sync,
        private Bizon365SettingsServiceInterface $settings,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Post(
        path: '/bizon365/sync/webinars',
        summary: 'Синхронизировать вебинары Bizon365',
        tags: ['Bizon365'],
        responses: [new OA\Response(response: 200, description: 'Синхронизация завершена')],
    )]
    public function webinars(): ResponseInterface
    {
        try {
            $result = $this->sync->syncWebinars();
        } catch (Bizon365Exception $exception) {
            return $this->failure($exception);
        }

        return $this->responseFactory->success(['result' => $result->toArray()]);
    }

    #[OA\Post(
        path: '/bizon365/sync/webinars/{id}/viewers',
        summary: 'Синхронизировать зрителей вебинара',
        tags: ['Bizon365'],
        responses: [
            new OA\Response(response: 200, description: 'Зрители синхронизированы'),
            new OA\Response(response: 404, description: 'Вебинар не найден'),
        ],
    )]
    public function viewers(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $result = $this->sync->syncViewers($id);
        } catch (Bizon365NotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (Bizon365Exception $exception) {
            return $this->failure($exception);
        }

        return $this->responseFactory->success(['result' => $result->toArray()]);
    }

    #[OA\Post(
        path: '/bizon365/sync/orders',
        summary: 'Синхронизировать заказы Bizon365',
        tags: ['Bizon365'],
        responses: [new OA\Response(response: 200, description: 'Синхронизация завершена')],
    )]
    public function orders(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $filters = [];
        foreach (['from', 'to', 'status', 'search'] as $key) {
            if (array_key_exists($key, $body) && is_scalar($body[$key])) {
                $value = trim((string) $body[$key]);
                if ($value !== '') {
                    $filters[$key] = $value;
                }
            }
        }

        try {
            $result = $this->sync->syncOrders($filters);
        } catch (Bizon365Exception $exception) {
            return $this->failure($exception);
        }

        return $this->responseFactory->success(['result' => $result->toArray()]);
    }

    #[OA\Post(
        path: '/bizon365/sync/match',
        summary: 'Сопоставить зрителей и заказы с CRM',
        tags: ['Bizon365'],
        responses: [new OA\Response(response: 200, description: 'Сопоставление завершено')],
    )]
    public function match(): ResponseInterface
    {
        try {
            $result = $this->sync->matchEntities();
        } catch (Bizon365Exception $exception) {
            return $this->failure($exception);
        }

        return $this->responseFactory->success(['result' => $result->toArray()]);
    }

    #[OA\Get(
        path: '/bizon365/sync/status',
        summary: 'Статус интеграции Bizon365',
        tags: ['Bizon365'],
        responses: [new OA\Response(response: 200, description: 'Статус')],
    )]
    public function status(): ResponseInterface
    {
        return $this->responseFactory->success([
            'enabled' => $this->settings->isEnabled(),
            'tokenConfigured' => $this->settings->hasToken(),
            'projectId' => $this->settings->getProjectId(),
            'lastSyncAt' => $this->settings->getLastSyncAt()?->format(DATE_ATOM),
            'counts' => $this->sync->status(),
        ]);
    }

    private function failure(Bizon365Exception $exception): ResponseInterface
    {
        return $this->responseFactory->fail(
            $exception->getMessage(),
            httpCode: Status::UNPROCESSABLE_ENTITY,
        );
    }
}
