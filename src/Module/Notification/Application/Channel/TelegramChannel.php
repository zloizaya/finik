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

namespace App\Module\Notification\Application\Channel;

use App\Module\Notification\Domain\Entity\Notification;
use App\Module\Notification\Domain\Enum\NotificationChannel;
use App\Module\Notification\Domain\Exception\ChannelDeliveryException;
use App\Module\Notification\Domain\Service\NotificationChannelInterface;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use App\Shared\Domain\Json\JsonCodec;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Telegram-канал: HTTP API бота. Токен — `TELEGRAM_BOT_TOKEN`, чат —
 * получатель правила (`chat_id`). Без токена доставка невозможна.
 */
final class TelegramChannel implements NotificationChannelInterface
{
    private const BASE_URL = 'https://api.telegram.org/bot';

    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly string $botToken,
    ) {
    }

    public function getCode(): string
    {
        return NotificationChannel::TELEGRAM->value;
    }

    public function send(Notification $notification): void
    {
        $chatId = $notification->getRecipient();

        if ($chatId === null || $chatId === '') {
            throw new ChannelDeliveryException('Telegram channel requires chat id as recipient.');
        }

        if ($this->botToken === '') {
            throw new ChannelDeliveryException('TELEGRAM_BOT_TOKEN is not configured.');
        }

        $text = $notification->getSubject() . "\n" . $notification->getBody();
        $payload = JsonCodec::encode([
            'chat_id' => $chatId,
            'text' => $text,
            'disable_web_page_preview' => true,
        ]);

        $request = $this->requestFactory
            ->createRequest('POST', self::BASE_URL . $this->botToken . '/sendMessage')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streamFactory->createStream($payload));

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            throw new ChannelDeliveryException($exception->getMessage(), 0, $exception);
        }

        $statusCode = $response->getStatusCode();
        if ($statusCode < 200 || $statusCode >= 300) {
            throw new ChannelDeliveryException("Telegram API returned HTTP {$statusCode}.");
        }

        $notification->markSent();
    }
}
