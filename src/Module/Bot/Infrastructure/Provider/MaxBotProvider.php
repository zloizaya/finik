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

namespace App\Module\Bot\Infrastructure\Provider;

use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Bot\Domain\Service\BotSettingsServiceInterface;
use App\Module\Bot\Domain\ValueObject\BotReply;
use App\Module\Bot\Domain\ValueObject\IncomingMessage;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Log\LoggerInterface;

use function is_array;
use function is_int;
use function is_string;
use function mb_substr;

/**
 * MAX (бывший VK Teams для бизнеса) Bot API.
 *
 * Событие выглядит так:
 * `{"type": "message_created", "payload": {"message": {"chat": {"id": 1},
 * "sender": {"user_id": 42, "name": "…"}, "text": "5000 такси"}}}`.
 *
 * Бот работает в вебхуке-режиме (`bot:webhook:setup max` регистрирует URL в
 * MAX бизнес-кабинете). Разбор payload'а терпим к обоим вариантам вложенности
 * (`message` в корне или внутри `payload`) — API MAX отдаёт форму события
 * вместе с типом.
 */
final class MaxBotProvider extends AbstractBotProvider
{
    private const BASE_URL = 'https://botapi.max.ru';

    private const MAX_TEXT_LENGTH = 4096;

    public function __construct(
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        LoggerInterface $logger,
        BotSettingsServiceInterface $settings,
    ) {
        parent::__construct($httpClient, $requestFactory, $logger, $settings);
    }

    public function getCode(): string
    {
        return BotProvider::MAX->value;
    }

    public function getDisplayName(): string
    {
        return BotProvider::MAX->label();
    }

    public function parseUpdate(array $payload): ?IncomingMessage
    {
        $message = $this->extractMessage($payload);
        if ($message === null) {
            return null;
        }

        $text = $message['text'] ?? null;
        if (!is_string($text) || $text === '') {
            return null;
        }

        $chatId = $message['chat']['id'] ?? ($message['chat_id'] ?? null);
        $userId = $message['sender']['user_id'] ?? ($message['user_id'] ?? null);

        if ((!is_string($chatId) && !is_int($chatId)) || (!is_string($userId) && !is_int($userId))) {
            return null;
        }

        $updateId = $payload['event_id'] ?? ($payload['update_id'] ?? null);

        return new IncomingMessage(
            provider: BotProvider::MAX,
            chatId: (string) $chatId,
            externalUserId: (string) $userId,
            text: $text,
            updateId: $updateId === null ? null : (string) $updateId,
            rawPayload: $payload,
        );
    }

    public function sendReply(string $chatId, BotReply $reply): void
    {
        $this->post($this->url('messages'), [
            'chat_id' => $chatId,
            'text' => mb_substr($reply->text, 0, self::MAX_TEXT_LENGTH),
        ]);
    }

    public function setWebhook(string $webhookUrl, string $secret): void
    {
        // MAX принимает адрес webhook'а в настройках бота (бизнес-кабинет или
        // административный API). Здесь — попытка зарегистрировать через API;
        // при отсутствии поддержки администратор прописывает URL вручную.
        $this->post($this->url('webhook'), [
            'url' => $webhookUrl,
            'secret' => $secret,
            'events' => ['message.created'],
        ]);
    }

    public function deleteWebhook(): void
    {
        $this->post($this->url('webhook'), ['url' => '']);
    }

    public function getLinkInstructions(): string
    {
        return 'Создайте бота в MAX бизнес-кабинете, скопируйте токен и укажите его в настройках Finik '
            . '(`#/settings` → «Мессенджеры»), затем выполните `php yii bot:webhook:setup max`.';
    }

    protected function botProvider(): BotProvider
    {
        return BotProvider::MAX;
    }

    protected function secretHeader(): string
    {
        return BotProvider::MAX->secretHeader();
    }

    /**
     * Сообщение может лежать в корне события или внутри `payload`.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>|null
     */
    private function extractMessage(array $payload): ?array
    {
        $message = $payload['message'] ?? null;
        if (is_array($message)) {
            /** @var array<string, mixed> $message */
            return $message;
        }

        $nested = $payload['payload'] ?? null;
        if (is_array($nested)) {
            $inner = $nested['message'] ?? null;
            if (is_array($inner)) {
                /** @var array<string, mixed> $inner */
                return $inner;
            }
        }

        return null;
    }

    private function url(string $method): string
    {
        $token = $this->settings->getToken(BotProvider::MAX);

        return self::BASE_URL . ($token === null ? '' : '/' . $token) . '/' . $method;
    }
}