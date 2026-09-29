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

namespace App\Module\Health\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Health\Domain\Service\HealthServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Http\Status;

/**
 * Healthcheck-эндпоинты для Docker/оркестратора (Этап E3).
 *
 * Оба маршрута публичные: проверки выполняются до прохождения аутентификации.
 */
final readonly class HealthController
{
    public function __construct(
        private HealthServiceInterface $healthService,
        private ResponseFactory $responseFactory,
    ) {
    }

    /**
     * Liveness: процесс работает и БД отвечает.
     */
    #[OA\Get(
        path: '/health',
        summary: 'Liveness-проверка приложения',
        description: 'Публичный эндпоинт: статус процесса и доступность БД.',
        tags: ['System'],
        security: [[]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Приложение живо',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            required: ['status', 'db', 'timestamp'],
                            properties: [
                                new OA\Property(property: 'status', type: 'string', example: 'ok'),
                                new OA\Property(property: 'db', type: 'string', example: 'ok'),
                                new OA\Property(property: 'timestamp', type: 'string', format: 'date-time', example: '2026-09-25T10:00:00+00:00'),
                            ],
                        ),
                    ],
                ),
            ),
            new OA\Response(
                response: 503,
                description: 'База данных недоступна',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
        ],
    )]
    public function health(): ResponseInterface
    {
        $report = $this->healthService->checkHealth();
        $response = $this->responseFactory->success($report);

        return $report['db'] === 'ok' ? $response : $response->withStatus(Status::SERVICE_UNAVAILABLE);
    }

    /**
     * Readiness: БД доступна и все миграции применены.
     */
    #[OA\Get(
        path: '/ready',
        summary: 'Readiness-проверка приложения',
        description: 'Публичный эндпоинт: БД доступна и применены все миграции.',
        tags: ['System'],
        security: [[]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Приложение готово принимать трафик',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            required: ['status', 'db', 'migrations', 'timestamp'],
                            properties: [
                                new OA\Property(property: 'status', type: 'string', example: 'ok'),
                                new OA\Property(property: 'db', type: 'string', example: 'ok'),
                                new OA\Property(
                                    property: 'migrations',
                                    type: 'object',
                                    required: ['applied', 'total', 'latest'],
                                    properties: [
                                        new OA\Property(property: 'applied', type: 'integer', example: 16),
                                        new OA\Property(property: 'total', type: 'integer', example: 16),
                                        new OA\Property(property: 'latest', type: 'string', nullable: true, example: '0_default_add_performance_indexes'),
                                    ],
                                ),
                                new OA\Property(property: 'timestamp', type: 'string', format: 'date-time', example: '2026-09-25T10:00:00+00:00'),
                            ],
                        ),
                    ],
                ),
            ),
            new OA\Response(
                response: 503,
                description: 'Не применены все миграции или БД недоступна',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
        ],
    )]
    public function ready(): ResponseInterface
    {
        $report = $this->healthService->checkReadiness();
        $response = $this->responseFactory->success($report);

        return $report['status'] === 'ok' ? $response : $response->withStatus(Status::SERVICE_UNAVAILABLE);
    }
}
