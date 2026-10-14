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

namespace Tests\Unit\Bot;

use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Bot\Domain\ValueObject\IncomingMessage;
use App\Module\Bot\Infrastructure\Provider\TelegramBotProvider;
use App\Tests\Support\Stub\BotSettingsStub;
use Codeception\Test\Unit;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Log\NullLogger;

/**
 * Приведение Telegram Update к {@see IncomingMessage}.
 */
final class TelegramUpdateParserTest extends Unit
{
    public function testParsesTextMessage(): void
    {
        $message = $this->provider()->parseUpdate([
            'update_id' => 42,
            'message' => [
                'message_id' => 7,
                'chat' => ['id' => 555],
                'from' => ['id' => 777, 'first_name' => 'Иван'],
                'text' => '5000 такси',
            ],
        ]);

        self::assertInstanceOf(IncomingMessage::class, $message);
        self::assertSame(BotProvider::TELEGRAM, $message->provider);
        self::assertSame('555', $message->chatId);
        self::assertSame('777', $message->externalUserId);
        self::assertSame('5000 такси', $message->text);
        self::assertSame('42', $message->updateId);
    }

    public function testKeepsCommandTextWithBotMention(): void
    {
        $message = $this->provider()->parseUpdate([
            'update_id' => 1,
            'message' => [
                'chat' => ['id' => 1],
                'from' => ['id' => 2],
                'text' => '/link@finik_bot 123456',
            ],
        ]);

        self::assertInstanceOf(IncomingMessage::class, $message);
        self::assertSame('/link@finik_bot 123456', $message->text);
    }

    public function testNegativeChatAndUserIdsAreSupported(): void
    {
        $message = $this->provider()->parseUpdate([
            'message' => [
                'chat' => ['id' => -1001234567890],
                'from' => ['id' => -100999],
                'text' => '-500 обед',
            ],
        ]);

        self::assertInstanceOf(IncomingMessage::class, $message);
        self::assertSame('-1001234567890', $message->chatId);
        self::assertSame('-100999', $message->externalUserId);
        self::assertNull($message->updateId);
    }

    public function testReturnsNullForNonTextMessage(): void
    {
        $result = $this->provider()->parseUpdate([
            'update_id' => 3,
            'message' => [
                'chat' => ['id' => 1],
                'from' => ['id' => 2],
                'photo' => [['file_id' => 'abc']],
            ],
        ]);

        self::assertNull($result);
    }

    public function testReturnsNullForCallbackQuery(): void
    {
        $result = $this->provider()->parseUpdate([
            'update_id' => 4,
            'callback_query' => ['data' => 'finik;approve|abc'],
        ]);

        self::assertNull($result);
    }

    public function testReturnsNullForMessageWithoutUser(): void
    {
        $result = $this->provider()->parseUpdate([
            'message' => [
                'chat' => ['id' => 1],
                'text' => '5000 такси',
            ],
        ]);

        self::assertNull($result);
    }

    public function testReturnsNullForEmptyPayload(): void
    {
        self::assertNull($this->provider()->parseUpdate([]));
    }

    public function testProviderMetadata(): void
    {
        $provider = $this->provider();

        self::assertSame('telegram', $provider->getCode());
        self::assertSame('Telegram', $provider->getDisplayName());
    }

    private function provider(): TelegramBotProvider
    {
        return new TelegramBotProvider(
            $this->createStub(ClientInterface::class),
            $this->createStub(RequestFactoryInterface::class),
            new NullLogger(),
            new BotSettingsStub(),
        );
    }
}