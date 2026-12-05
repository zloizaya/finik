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

namespace App\Module\Imbox\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Imbox\Domain\Entity\ImboxConversation;
use App\Module\Imbox\Domain\Enum\ConversationStatus;
use App\Module\Imbox\Domain\Enum\ImboxChannel;
use App\Module\Imbox\Domain\Enum\ImboxProvider;

/**
 * @implements PresenterInterface<ImboxConversation>
 */
final class ImboxConversationPresenter implements PresenterInterface
{
    /** @var array<int, string|null> */
    private array $dealTitles = [];

    /** @var array<int, string|null> */
    private array $contactNames = [];

    /** @var array<int, string|null> */
    private array $counterpartyNames = [];

    public function __construct(
        private readonly DealRepositoryInterface $deals,
        private readonly ContactRepositoryInterface $contacts,
        private readonly CounterpartyRepositoryInterface $counterparties,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof ImboxConversation) {
            return [];
        }

        $provider = $value->getProvider();
        $channel = $value->getChannel();
        $status = $value->getStatus();
        $counterpartyId = $value->getCounterpartyId();
        $contactId = $value->getContactId();
        $dealId = $value->getDealId();

        return [
            'id' => $value->getId(),
            'provider' => $provider->value,
            'providerLabel' => $provider->label(),
            'channel' => $channel->value,
            'channelLabel' => $channel->label(),
            'externalConversationId' => $value->getExternalConversationId(),
            'status' => $status->value,
            'statusLabel' => $status->label(),
            'subject' => $value->getSubject(),
            'lastMessageAt' => $value->getLastMessageAt()?->format(DATE_ATOM),
            'lastMessagePreview' => $value->getLastMessagePreview(),
            'unreadCount' => $value->getUnreadCount(),
            'isFavorite' => $value->isFavorite(),
            'counterpartyId' => $counterpartyId,
            'counterpartyName' => $counterpartyId === null ? null : $this->counterpartyName($counterpartyId),
            'contactId' => $contactId,
            'contactName' => $contactId === null ? null : $this->contactName($contactId),
            'dealId' => $dealId,
            'dealTitle' => $dealId === null ? null : $this->dealTitle($dealId),
            'responsibleUserId' => $value->getResponsibleUserId(),
            'canReply' => false,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    private function dealTitle(int $id): ?string
    {
        if (!array_key_exists($id, $this->dealTitles)) {
            $this->dealTitles[$id] = $this->deals->findById($id)?->getTitle();
        }

        return $this->dealTitles[$id];
    }

    private function contactName(int $id): ?string
    {
        if (!array_key_exists($id, $this->contactNames)) {
            $this->contactNames[$id] = $this->contacts->findById($id)?->getFullName();
        }

        return $this->contactNames[$id];
    }

    private function counterpartyName(int $id): ?string
    {
        if (!array_key_exists($id, $this->counterpartyNames)) {
            $this->counterpartyNames[$id] = $this->counterparties->findById($id)?->getName();
        }

        return $this->counterpartyNames[$id];
    }
}
