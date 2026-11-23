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

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealHistoryPresenter;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

/**
 * История сделки: аудит-события самой карточки и связанных бизнес-операций.
 *
 * Отдельный маршрут (а не прямой `/audit`) нужен, чтобы менеджер и бухгалтер
 * видели историю доступной им сделки без доступа к журналу аудита всей компании.
 */
final readonly class DealHistoryController
{
    public function __construct(
        private DealServiceInterface $deals,
        private AuditServiceInterface $audit,
        private DealHistoryPresenter $presenter,
        private ResponseFactory $responseFactory,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/deals/{id}/history',
        summary: 'История изменений сделки',
        description: 'Аудит-события сделки (карточка, стадии, документы, счета, платежи), новые сверху.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'История сделки'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сделка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->deals->findById($id);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success(
            $this->presenter->presentMany($this->audit->history('deal', (string) $id)),
        );
    }
}
