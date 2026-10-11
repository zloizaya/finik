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
use App\Shared\Domain\Json\JsonCodec;
use App\Shared\Domain\Network\UrlGuard;
use InvalidArgumentException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Webhook-канал: POST JSON во внешнюю систему. Адрес — получатель правила,
 * при пустом получателе используется `NOTIFICATION_WEBHOOK_URL`.
 */
final class WebhookChannel implements NotificationChannelInterface
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly string $defaultUrl,
    ) {
    }

    public function getCode(): string
    {
        return NotificationChannel::WEBHOOK->value;
    }

    public function send(Notification $notification): void
    {
        $url = $notification->getRecipient() ?? $this->defaultUrl;

        if ($url === '') {
            throw new ChannelDeliveryException('Webhook URL is not configured (NOTIFICATION_WEBHOOK_URL).');
        }

        // Вторичная проверка: правило могло быть создано до введения UrlGuard.
        try {
            UrlGuard::assertSafeExternalUrl($url);
        } catch (InvalidArgumentException $e) {
            throw new ChannelDeliveryException('Unsafe webhook URL: ' . $e->getMessage(), 0, $e);
        }

        $payload = JsonCodec::encode([
            'event' => $notification->getEvent(),
            'channel' => $this->getCode(),
            'subject' => $notification->getSubject(),
            'body' => $notification->getBody(),
            'userId' => $notification->getUserId(),
            'payload' => $notification->getPayload(),
            'createdAt' => $notification->getCreatedAt()->format(DATE_ATOM),
        ]);

        $request = $this->requestFactory
            ->createRequest('POST', $url)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streamFactory->createStream($payload));

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            throw new ChannelDeliveryException($exception->getMessage(), 0, $exception);
        }

        $statusCode = $response->getStatusCode();
        if ($statusCode < 200 || $statusCode >= 300) {
            throw new ChannelDeliveryException("Webhook {$url} returned HTTP {$statusCode}.");
        }

        $notification->markSent();
    }
}
