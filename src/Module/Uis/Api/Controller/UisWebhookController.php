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

namespace App\Module\Uis\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Uis\Application\Service\UisCallServiceInterface;
use App\Module\Uis\Application\Service\UisSettingsServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function hash_equals;
use function is_array;

final readonly class UisWebhookController
{
    public function __construct(
        private UisCallServiceInterface $calls,
        private UisSettingsServiceInterface $settings,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Post(
        path: '/uis/webhook/{secret}',
        summary: 'HTTP-уведомление от UIS',
        tags: ['Uis'],
        responses: [
            new OA\Response(response: 200, description: 'Событие принято'),
            new OA\Response(response: 401, description: 'Неверный секрет'),
        ],
    )]
    public function handle(ServerRequestInterface $request, #[RouteArgument] string $secret): ResponseInterface
    {
        $expected = $this->settings->getWebhookSecret();
        if ($expected === null || !hash_equals($expected, $secret)) {
            return $this->responseFactory->fail('Invalid webhook secret.', httpCode: Status::UNAUTHORIZED);
        }

        $body = $request->getParsedBody();
        $payload = is_array($body) ? $body : [];

        try {
            $call = $this->calls->handleWebhookEvent($payload);
        } catch (Throwable $exception) {
            // UIS не должен ретраить событие из-за ошибки разбора или записи.
            return $this->responseFactory->success([
                'ok' => false,
                'message' => $exception->getMessage(),
            ]);
        }

        return $this->responseFactory->success([
            'ok' => true,
            'callId' => $call?->getId(),
        ]);
    }
}
