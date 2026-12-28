<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wazzup;

use App\Module\Imbox\Domain\Enum\ImboxChannel;
use App\Module\Wazzup\Application\Service\WazzupMapper;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class WazzupMapperTest extends Unit
{
    public function testMapsWazzupChatTypesAndMedia(): void
    {
        $this->assertSame(ImboxChannel::WHATSAPP, WazzupMapper::channelFromChatType('whatsgroup'));
        $this->assertSame(ImboxChannel::TELEGRAM, WazzupMapper::channelFromChatType('telegroup'));
        $this->assertSame(ImboxChannel::MAX, WazzupMapper::channelFromChatType('maxgroup'));
        $this->assertSame(ImboxChannel::VIBER, WazzupMapper::channelFromChatType('viber'));
        $this->assertSame('image', WazzupMapper::mediaType('image'));
        $this->assertSame('file', WazzupMapper::mediaType('document'));
        $this->assertSame('error', WazzupMapper::deliveryStatus('error'));
        $this->assertSame('read', WazzupMapper::deliveryStatus('read'));
        $this->assertSame('ch:chat', WazzupMapper::conversationExternalId('ch', 'chat'));
        $this->assertInstanceOf(DateTimeImmutable::class, WazzupMapper::parseDateTime('1700000000000'));
    }
}
