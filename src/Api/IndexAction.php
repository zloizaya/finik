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
    schema: 'MoneyMinor',
    description: 'Сумма в минорных единицах (копейки). Безопасна '
        . 'для JavaScript только до 2^53-1 = 9007199254740991. '
        . 'При превышении клиент обязан использовать '
        . 'BigInt/строку.',
    type: 'integer',
    format: 'int64',
    minimum: -9007199254740991, // JS-safe
    maximum: 9007199254740991,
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
#[OA\Schema(
    schema: 'PaginatedResponse',
    type: 'object',
    required: ['status', 'data'],
    description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
    properties: [
        new OA\Property(property: 'status', type: 'string', example: 'success'),
        new OA\Property(
            property: 'data',
            type: 'object',
            required: ['items', 'total', 'page', 'perPage', 'pages'],
            properties: [
                new OA\Property(
                    property: 'items',
                    type: 'array',
                    description: 'Элементы текущей страницы.',
                    items: new OA\Items(type: 'object', additionalProperties: true),
                ),
                new OA\Property(property: 'total', type: 'integer', example: 137, description: 'Всего записей по фильтру.'),
                new OA\Property(property: 'page', type: 'integer', example: 1, description: 'Номер страницы (с 1).'),
                new OA\Property(property: 'perPage', type: 'integer', example: 50, description: 'Размер страницы (1..200).'),
                new OA\Property(property: 'pages', type: 'integer', example: 3, description: 'Количество страниц.'),
            ],
        ),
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
