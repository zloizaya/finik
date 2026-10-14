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

namespace App\Module\Bot\Api\Controller;

use App\Module\Bot\Application\Service\BotProviderRegistry;
use App\Module\Bot\Application\Service\BotService;
use App\Module\Bot\Domain\Exception\BotProviderNotSupportedException;
use App\Module\Bot\Domain\Service\BotSettingsServiceInterface;
use App\Module\Bot\Domain\ValueObject\BotReply;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Yiisoft\Http\Status;
use Yiisoft\Router\CurrentRoute;

use function is_array;
use function json_encode;

use const JSON_UNESCAPED_UNICODE;

/**
 * Webhook мессенджеров: `POST /bot/webhook/{provider}/{secret}`.
 *
 * Публичный маршрут (bypass `AccessControlMiddleware`). Секрет проверяется по
 * заголовку мессенджера или сегменту пути.
 *
 * Мессенджеры повторяют запрос при не-2xx ответе, поэтому успех и ошибки
 * разбора отдаются кодом 200: `ok: false` + текст ошибки. Исключение — неверный
 * секрет (401) и неизвестный мессенджер (404): это ошибка конфигурации, и
 * молчаливый 200 заставил бы мессенджер бесконечно ретраить.
 */
final readonly class BotWebhookController
{
    public function __construct(
        private BotProviderRegistry $providers,
        private BotService $botService,
        private BotSettingsServiceInterface $settings,
        private ResponseFactoryInterface $psrResponseFactory,
        private CurrentRoute $currentRoute,
    ) {
    }

    #[OA\Post(
        path: '/bot/webhook/{provider}/{secret}',
        summary: 'Webhook мессенджера (Telegram/MAX)',
        description: 'Принимает сообщение бота и создаёт операцию. Публичный маршрут: доступ определяется '
            . 'секретом в URL и заголовке мессенджера. Всегда отвечает 200 при успешном разборе — '
            . 'мессенджеры повторяют запрос при ошибке.',
        tags: ['Bot'],
        parameters: [
            new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['telegram', 'max'])),
            new OA\Parameter(name: 'secret', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Сообщение обработано (ok: true/false)'),
            new OA\Response(response: 401, description: 'Неверный секрет', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Неизвестный мессенджер', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function webhook(ServerRequestInterface $request): ResponseInterface
    {
        $providerCode = (string) $this->currentRoute->getArgument('provider');
        $urlSecret = (string) $this->currentRoute->getArgument('secret');

        if (!$this->providers->has($providerCode)) {
            return $this->json(
                Status::NOT_FOUND,
                false,
                BotProviderNotSupportedException::forCode($providerCode)->getMessage(),
            );
        }

        $provider = $this->providers->get($providerCode);

        if (!$provider->verifySecret($request, $urlSecret)) {
            return $this->json(Status::UNAUTHORIZED, false, 'Неверный секрет webhook\'а.');
        }

        $payload = $this->payload($request);

        // Update без сообщения (подписка, реакция) — отвечаем успехом молча.
        $message = $provider->parseUpdate($payload);
        if ($message === null) {
            return $this->json(Status::OK, true);
        }

        if (!$this->settings->isEnabled($message->provider)) {
            return $this->json(Status::OK, false, 'Бот выключен в настройках Finik.');
        }

        try {
            $text = $this->botService->handle(
                $message->provider->value,
                $message->chatId,
                $message->externalUserId,
                $message->text,
                $message->updateId,
            );
        } catch (Throwable $e) {
            // Ошибка разбора/исполнения — не повод для ретрая мессенджера: операция
            // либо создана, либо понятно почему нет. Отвечаем 200 с текстом ошибки.
            return $this->json(Status::OK, false, 'Не удалось обработать сообщение: ' . $e->getMessage());
        }

        // Без токена ответ отправить нельзя, но операция уже создана — молчим.
        if ($this->settings->getToken($message->provider) !== null) {
            try {
                $provider->sendReply($message->chatId, new BotReply($text));
            } catch (Throwable) {
                // Ответ не доставлен (сеть/токен) — статус уже 200, чтобы не было ретрая.
            }
        }

        // `reply` в ответе: мессенджер тело игнорирует, а для отладки
        // (что понял бот) и функциональных тестов оно необходимо.
        return $this->json(Status::OK, true, reply: $text);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        if (!is_array($body)) {
            return [];
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    private function json(int $status, bool $ok, ?string $error = null, ?string $reply = null): ResponseInterface
    {
        $payload = ['ok' => $ok];
        if ($error !== null) {
            $payload['error'] = $error;
        }
        if ($reply !== null) {
            $payload['reply'] = $reply;
        }

        $response = $this->psrResponseFactory->createResponse($status);
        $response->getBody()->write((string) json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}