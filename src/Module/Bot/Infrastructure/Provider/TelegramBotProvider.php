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
 * Telegram Bot API (https://api.telegram.org/bot<token>/…).
 *
 * Update выглядит так:
 * `{"update_id": 42, "message": {"message_id": 7, "chat": {"id": 123},
 * "from": {"id": 123, "first_name": "…"}, "text": "5000 такси"}}`.
 *
 * Обрабатываются только текстовые сообщения (`message.text`); подписки,
 * реакции и callback-запросы возвращают null — отвечать на них не нужно.
 */
final class TelegramBotProvider extends AbstractBotProvider
{
    private const BASE_URL = 'https://api.telegram.org';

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
        return BotProvider::TELEGRAM->value;
    }

    public function getDisplayName(): string
    {
        return BotProvider::TELEGRAM->label();
    }

    public function parseUpdate(array $payload): ?IncomingMessage
    {
        $message = $payload['message'] ?? null;
        if (!is_array($message)) {
            return null;
        }

        $text = $message['text'] ?? null;
        if (!is_string($text) || $text === '') {
            return null;
        }

        $chatId = $message['chat']['id'] ?? null;
        $userId = $message['from']['id'] ?? null;
        if (!is_string($chatId) && !is_int($chatId)) {
            return null;
        }
        if (!is_string($userId) && !is_int($userId)) {
            return null;
        }

        $updateId = $payload['update_id'] ?? null;

        return new IncomingMessage(
            provider: BotProvider::TELEGRAM,
            chatId: (string) $chatId,
            externalUserId: (string) $userId,
            text: $text,
            updateId: $updateId === null ? null : (string) $updateId,
            rawPayload: $payload,
        );
    }

    public function sendReply(string $chatId, BotReply $reply): void
    {
        $token = $this->token();
        if ($token === null) {
            return;
        }

        $payload = [
            'chat_id' => $chatId,
            'text' => mb_substr($reply->text, 0, self::MAX_TEXT_LENGTH),
            'disable_web_page_preview' => true,
        ];

        if ($reply->markup !== []) {
            $payload['reply_markup'] = ['inline_keyboard' => $this->keyboard($reply)];
        }

        $this->post($this->url('sendMessage'), $payload);
    }

    public function setWebhook(string $webhookUrl, string $secret): void
    {
        $token = $this->token();
        if ($token === null) {
            return;
        }

        $this->post($this->url('setWebhook'), [
            'url' => $webhookUrl,
            'secret_token' => $secret,
            'allowed_updates' => ['message'],
        ]);
    }

    public function deleteWebhook(): void
    {
        $token = $this->token();
        if ($token === null) {
            return;
        }

        $this->post($this->url('deleteWebhook'), ['drop_pending_updates' => true]);
    }

    public function getLinkInstructions(): string
    {
        return 'Откройте @BotFather → /newbot → скопируйте токен и укажите его в настройках Finik '
            . '(`#/settings` → «Мессенджеры»). Затем выполните `php yii bot:webhook:setup telegram`.';
    }

    protected function botProvider(): BotProvider
    {
        return BotProvider::TELEGRAM;
    }

    protected function secretHeader(): string
    {
        return BotProvider::TELEGRAM->secretHeader();
    }

    private function url(string $method): string
    {
        $token = $this->token();
        if ($token === null) {
            return self::BASE_URL . '/bot';
        }

        return self::BASE_URL . '/bot' . $token . '/' . $method;
    }

    private function token(): ?string
    {
        return $this->settings->getToken(BotProvider::TELEGRAM);
    }

    /**
     * @return list<list<array{text: string}>>
     */
    private function keyboard(BotReply $reply): array
    {
        $rows = [];
        foreach ($reply->markup as $button) {
            $text = $button['text'] ?? null;
            if (is_string($text)) {
                $rows[] = [['text' => $text]];
            }
        }

        return $rows;
    }
}