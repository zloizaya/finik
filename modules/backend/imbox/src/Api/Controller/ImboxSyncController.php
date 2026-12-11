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

use App\Api\Shared\ResponseFactory;
use App\Module\Imbox\Application\Service\ImboxSyncServiceInterface;
use App\Module\Imbox\Domain\Exception\ImboxAmoOAuthException;
use App\Module\Imbox\Domain\Exception\ImboxException;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Yiisoft\Http\Status;

use function filter_var;
use function is_array;
use function is_bool;
use function is_string;
use function trim;

use const FILTER_NULL_ON_FAILURE;
use const FILTER_VALIDATE_BOOLEAN;

final readonly class ImboxSyncController
{
    public function __construct(
        private ImboxSyncServiceInterface $syncService,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Post(
        path: '/imbox/sync',
        summary: 'Синхронизировать чаты amoCRM',
        tags: ['Imbox'],
        responses: [
            new OA\Response(response: 200, description: 'Результат синхронизации'),
            new OA\Response(response: 403, description: 'Нужна повторная OAuth-авторизация amoCRM'),
            new OA\Response(response: 422, description: 'amoCRM/OAuth не настроен или тариф без истории чатов'),
        ],
    )]
    public function sync(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];
        $full = true;
        $fullValue = $data['full'] ?? null;
        if (is_string($fullValue)) {
            $parsed = filter_var($fullValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $full = $parsed ?? true;
        } elseif (is_bool($fullValue)) {
            $full = $fullValue;
        }

        $since = null;
        $sinceValue = $data['since'] ?? null;
        if (is_string($sinceValue) && trim($sinceValue) !== '') {
            try {
                $since = new DateTimeImmutable($sinceValue);
            } catch (Throwable) {
                return $this->responseFactory->fail(
                    'Field "since" must be an ISO date-time.',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
        }

        try {
            $result = $this->syncService->sync($full, $since);
        } catch (ImboxAmoOAuthException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                data: $exception->getErrorData(),
                httpCode: $exception->getHttpStatusCode(),
            );
        } catch (ImboxException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: $exception->getHttpStatusCode(),
            );
        } catch (Throwable $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::BAD_GATEWAY,
            );
        }

        return $this->responseFactory->success($result->toArray());
    }
}
