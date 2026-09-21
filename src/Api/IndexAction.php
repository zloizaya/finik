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

namespace App\Api;

use App\Api\Shared\ResponseFactory;
use App\Shared\ApplicationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

#[OA\Info(
    version: '1.0.0',
    title: 'Finance Management API',
    description: 'Управленческий финансовый учёт малого бизнеса (REST API).',
)]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'token',
    description: 'Bearer-токен, полученный при авторизации через POST /auth/tokens',
)]
#[OA\OpenApi(
    security: [
        ['bearerAuth' => []],
    ],
)]
#[OA\Schema(
    schema: 'ErrorResponse',
    type: 'object',
    required: ['status', 'error_message'],
    properties: [
        new OA\Property(property: 'status', type: 'string', example: 'failed'),
        new OA\Property(property: 'error_message', type: 'string'),
    ],
)]
#[OA\Schema(
    schema: 'SuccessResponse',
    type: 'object',
    required: ['status'],
    properties: [
        new OA\Property(property: 'status', type: 'string', example: 'success'),
        new OA\Property(property: 'data', type: 'object'),
    ],
)]
final class IndexAction
{
    #[OA\Get(
        path: '/',
        summary: 'Информация о приложении',
        description: 'Публичный эндпоинт: имя и версия приложения.',
        security: [[]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Имя и версия приложения',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'name', type: 'string', example: 'Finance'),
                                new OA\Property(property: 'version', type: 'string', example: '1.0.0'),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
        ],
    )]
    public function __invoke(
        ResponseFactory $responseFactory,
        ApplicationParams $applicationParams,
    ): ResponseInterface {
        return $responseFactory->success([
            'name' => $applicationParams->name,
            'version' => $applicationParams->version,
        ]);
    }
}
