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
use App\Module\Bot\Infrastructure\Provider\MaxBotProvider;
use App\Tests\Support\Stub\BotSettingsStub;
use Codeception\Test\Unit;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Log\NullLogger;

/**
 * Приведение события MAX к {@see IncomingMessage}.
 */
final class MaxUpdateParserTest extends Unit
{
    public function testParsesMessageCreatedEvent(): void
    {
        $message = $this->provider()->parseUpdate([
            'event_id' => 'evt-1',
            'type' => 'message.created',
            'payload' => [
                'message' => [
                    'chat' => ['id' => 700],
                    'sender' => ['user_id' => 800, 'name' => 'Пётр'],
                    'text' => '-1500 такси',
                ],
            ],
        ]);

        self::assertInstanceOf(IncomingMessage::class, $message);
        self::assertSame(BotProvider::MAX, $message->provider);
        self::assertSame('700', $message->chatId);
        self::assertSame('800', $message->externalUserId);
        self::assertSame('-1500 такси', $message->text);
        self::assertSame('evt-1', $message->updateId);
    }

    public function testParsesFlatMessagePayload(): void
    {
        $message = $this->provider()->parseUpdate([
            'message' => [
                'chat_id' => 1,
                'user_id' => 2,
                'text' => '/start',
            ],
        ]);

        self::assertInstanceOf(IncomingMessage::class, $message);
        self::assertSame('1', $message->chatId);
        self::assertSame('2', $message->externalUserId);
        self::assertSame('/start', $message->text);
    }

    public function testUsesUpdateIdWhenEventIdIsAbsent(): void
    {
        $message = $this->provider()->parseUpdate([
            'update_id' => 12,
            'message' => [
                'chat' => ['id' => 1],
                'sender' => ['user_id' => 2],
                'text' => '5000',
            ],
        ]);

        self::assertInstanceOf(IncomingMessage::class, $message);
        self::assertSame('12', $message->updateId);
    }

    public function testReturnsNullForNonMessageEvent(): void
    {
        self::assertNull($this->provider()->parseUpdate(['type' => 'chat.created']));
    }

    public function testReturnsNullForMessageWithoutSender(): void
    {
        self::assertNull($this->provider()->parseUpdate([
            'message' => [
                'chat' => ['id' => 1],
                'text' => '5000 такси',
            ],
        ]));
    }

    public function testReturnsNullForEmptyText(): void
    {
        self::assertNull($this->provider()->parseUpdate([
            'message' => [
                'chat' => ['id' => 1],
                'sender' => ['user_id' => 2],
                'text' => '',
            ],
        ]));
    }

    public function testProviderMetadata(): void
    {
        $provider = $this->provider();

        self::assertSame('max', $provider->getCode());
        self::assertSame('MAX', $provider->getDisplayName());
        self::assertStringContainsString('MAX', $provider->getLinkInstructions());
    }

    private function provider(): MaxBotProvider
    {
        return new MaxBotProvider(
            $this->createStub(ClientInterface::class),
            $this->createStub(RequestFactoryInterface::class),
            new NullLogger(),
            new BotSettingsStub(),
        );
    }
}