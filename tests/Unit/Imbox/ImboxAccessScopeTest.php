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

namespace Tests\Unit\Imbox;

use App\Module\Imbox\Domain\Entity\ImboxConversation;
use App\Module\Imbox\Domain\Enum\ConversationStatus;
use App\Module\Imbox\Domain\Enum\ImboxChannel;
use App\Module\Imbox\Domain\Enum\ImboxProvider;
use App\Module\Imbox\Domain\Enum\MessageDirection;
use App\Module\Imbox\Domain\ValueObject\ImboxAccessScope;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class ImboxAccessScopeTest extends Unit
{
    public function testDealLinkHasPriorityOverContactAndCounterparty(): void
    {
        $conversation = $this->conversation(dealId: 10, contactId: 20, counterpartyId: 30);

        self::assertTrue((new ImboxAccessScope(true, false, false))->allows($conversation));
        self::assertFalse((new ImboxAccessScope(false, true, true))->allows($conversation));
    }

    public function testContactLinkHasPriorityOverCounterparty(): void
    {
        $conversation = $this->conversation(contactId: 20, counterpartyId: 30);

        self::assertTrue((new ImboxAccessScope(false, true, false))->allows($conversation));
        self::assertFalse((new ImboxAccessScope(false, false, true))->allows($conversation));
    }

    public function testCounterpartyLinkRequiresCounterpartyAccess(): void
    {
        $conversation = $this->conversation(counterpartyId: 30);

        self::assertTrue((new ImboxAccessScope(false, false, true))->allows($conversation));
        self::assertFalse((new ImboxAccessScope(false, false, false))->allows($conversation));
    }

    public function testUnlinkedConversationIsVisibleAndFiltersCarryScope(): void
    {
        $scope = new ImboxAccessScope(false, false, false);

        self::assertTrue($scope->allows($this->conversation()));
        self::assertSame(
            [
                'status' => 'open',
                'canViewDeal' => false,
                'canViewContact' => false,
                'canViewCounterparty' => false,
            ],
            $scope->applyTo(['status' => 'open']),
        );
    }

    public function testIncomingAndOutgoingMessagesUpdatePreviewAndStatus(): void
    {
        $conversation = $this->conversation();

        $conversation->applyMessage(
            MessageDirection::INCOMING,
            'Здравствуйте!',
            new DateTimeImmutable('2026-01-01 10:00:00'),
        );
        self::assertSame(1, $conversation->getUnreadCount());
        self::assertSame(ConversationStatus::NEEDS_REPLY, $conversation->getStatus());
        self::assertSame('Здравствуйте!', $conversation->getLastMessagePreview());

        $conversation->applyMessage(
            MessageDirection::OUTGOING,
            'Добрый день!',
            new DateTimeImmutable('2026-01-01 10:05:00'),
        );
        self::assertSame(0, $conversation->getUnreadCount());
        self::assertSame(ConversationStatus::NO_REPLY_NEEDED, $conversation->getStatus());
        self::assertSame('Добрый день!', $conversation->getLastMessagePreview());
    }

    private function conversation(
        ?int $dealId = null,
        ?int $contactId = null,
        ?int $counterpartyId = null,
    ): ImboxConversation {
        return new ImboxConversation(
            provider: ImboxProvider::AMOCRM->value,
            channel: ImboxChannel::TELEGRAM->value,
            externalConversationId: 'talk-test',
            dealId: $dealId,
            contactId: $contactId,
            counterpartyId: $counterpartyId,
        );
    }
}
