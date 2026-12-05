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

namespace App\Module\Salebot\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Salebot\Domain\Exception\SalebotWebhookException;
use App\Module\Salebot\Domain\Service\SalebotSettingsServiceInterface;
use App\Module\Salebot\Domain\Service\SalebotWebhookServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function is_array;

/**
 * Публичный webhook Salebot.
 *
 * Salebot не подписывает запросы, поэтому доступ определяется токеном в URL.
 * После успешной проверки токена всегда отвечаем 200: ошибка разбора не должна
 * приводить к бесконечной повторной доставке.
 */
final readonly class SalebotWebhookController
{
    public function __construct(
        private SalebotWebhookServiceInterface $webhook,
        private SalebotSettingsServiceInterface $settings,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Post(
        path: '/salebot/webhook/{token}',
        summary: 'Webhook Salebot',
        description: 'Публичный маршрут: native-сообщения проекта и custom-события из блоков воронки.',
        tags: ['Salebot'],
        responses: [
            new OA\Response(response: 200, description: 'Событие принято или пропущено'),
            new OA\Response(response: 401, description: 'Неверный токен'),
        ],
    )]
    public function handle(ServerRequestInterface $request, #[RouteArgument] string $token): ResponseInterface
    {
        if (!$this->settings->isEnabled()) {
            return $this->responseFactory->success(['ok' => true, 'skipped' => 'disabled']);
        }

        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return $this->responseFactory->success([
                'ok' => false,
                'error' => 'Webhook payload must be a JSON object.',
            ]);
        }

        /** @var array<string, mixed> $body */
        try {
            $event = $this->webhook->handle($body, $token);
        } catch (SalebotWebhookException $exception) {
            $code = $exception->getMessage() === 'Неверный токен webhook Salebot.'
                ? Status::UNAUTHORIZED
                : Status::OK;

            return $this->responseFactory->fail($exception->getMessage(), httpCode: $code);
        } catch (Throwable $exception) {
            return $this->responseFactory->success([
                'ok' => false,
                'error' => $exception->getMessage(),
            ]);
        }

        return $this->responseFactory->success([
            'ok' => true,
            'event' => [
                'id' => $event->getId(),
                'type' => $event->getEventType()->value,
                'status' => $event->getStatus()->value,
            ],
        ]);
    }
}
