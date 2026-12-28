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

namespace App\Module\Imbox\Application\Service;

use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Imbox\Domain\Entity\ImboxConversation;
use App\Module\Imbox\Domain\Enum\ConversationStatus;
use App\Module\Imbox\Domain\Enum\ImboxAttachmentStatus;
use App\Module\Imbox\Domain\Enum\ImboxLinkEntityType;
use App\Module\Imbox\Domain\Exception\ImboxException;
use App\Module\Imbox\Domain\Repository\ImboxAttachmentRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxConversationRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxMessageRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxParticipantRepositoryInterface;
use App\Module\Imbox\Domain\Service\ImboxAttachmentStorageInterface;
use App\Module\Imbox\Domain\ValueObject\ImboxAccessScope;
use App\Module\Imbox\Domain\ValueObject\ImboxAttachmentFile;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

use function in_array;

final readonly class ImboxService implements ImboxServiceInterface
{
    public function __construct(
        private ImboxConversationRepositoryInterface $conversations,
        private ImboxMessageRepositoryInterface $messages,
        private ImboxParticipantRepositoryInterface $participants,
        private DealRepositoryInterface $deals,
        private ContactRepositoryInterface $contacts,
        private CounterpartyRepositoryInterface $counterparties,
        private ImboxAttachmentRepositoryInterface $attachments,
        private ImboxAttachmentStorageInterface $attachmentStorage,
        private UserRepositoryInterface $users,
    ) {
    }

    public function getConversations(
        array $filters,
        PaginationParams $params,
        ImboxAccessScope $scope,
    ): PaginatedResult {
        return $this->conversations->page($scope->applyTo($filters), $params);
    }

    public function poll(DateTimeImmutable $since, ImboxAccessScope $scope, int $limit = 100): array
    {
        $changed = [];
        foreach ($this->conversations->findChangedSince($since, max(1, min(500, $limit * 3))) as $conversation) {
            if (!$scope->allows($conversation)) {
                continue;
            }

            $changed[] = $conversation;
            if (count($changed) >= $limit) {
                break;
            }
        }

        return $changed;
    }

    public function getConversation(int $id, ImboxAccessScope $scope): ImboxConversation
    {
        return $this->requireVisible($id, $scope);
    }

    public function getMessages(int $conversationId, ?int $beforeId, int $limit, ImboxAccessScope $scope): array
    {
        $this->requireVisible($conversationId, $scope);

        return $this->messages->findByConversation($conversationId, $beforeId, max(1, min(200, $limit)));
    }

    public function getMessageAttachments(array $messageIds): array
    {
        if ($messageIds === []) {
            return [];
        }

        return $this->attachments->findByMessageIds($messageIds);
    }

    public function getAttachmentFile(int $attachmentId, ImboxAccessScope $scope): ImboxAttachmentFile
    {
        $attachment = $this->attachments->findById($attachmentId)
            ?? throw ImboxException::attachmentNotFound($attachmentId);
        $message = $this->messages->findById($attachment->getMessageId())
            ?? throw ImboxException::attachmentNotFound($attachmentId);

        $this->requireVisible($message->getConversationId(), $scope);

        $storagePath = $attachment->getStoragePath();
        if ($attachment->getStatus() !== ImboxAttachmentStatus::DOWNLOADED || $storagePath === null) {
            throw ImboxException::attachmentNotFound($attachmentId);
        }
        if (!$this->attachmentStorage->exists($storagePath)) {
            throw ImboxException::attachmentNotFound($attachmentId);
        }

        try {
            $contents = $this->attachmentStorage->read($storagePath);
        } catch (\RuntimeException) {
            throw ImboxException::attachmentNotFound($attachmentId);
        }

        return new ImboxAttachmentFile($attachment, $contents);
    }

    public function getParticipants(int $conversationId, ImboxAccessScope $scope): array
    {
        $this->requireVisible($conversationId, $scope);

        return $this->participants->findByConversation($conversationId);
    }

    public function updateStatus(
        int $id,
        ConversationStatus $status,
        ImboxAccessScope $scope,
        ?int $actorId = null,
    ): ImboxConversation {
        $conversation = $this->requireVisible($id, $scope);
        $conversation->changeStatus($status);
        $this->conversations->save($conversation);

        return $conversation;
    }

    public function bulkUpdateStatus(
        array $ids,
        ConversationStatus $status,
        ImboxAccessScope $scope,
        ?int $actorId = null,
    ): int {
        $updated = 0;
        $seen = [];
        foreach ($ids as $id) {
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $conversation = $this->conversations->findById($id);
            if ($conversation === null || !$scope->allows($conversation)) {
                continue;
            }
            $conversation->changeStatus($status);
            $this->conversations->save($conversation);
            ++$updated;
        }

        return $updated;
    }

    public function markFavorite(
        int $id,
        bool $isFavorite,
        ImboxAccessScope $scope,
        ?int $actorId = null,
    ): ImboxConversation {
        $conversation = $this->requireVisible($id, $scope);
        $conversation->markFavorite($isFavorite);
        $this->conversations->save($conversation);

        return $conversation;
    }

    public function markRead(int $id, ImboxAccessScope $scope, ?int $actorId = null): ImboxConversation
    {
        $conversation = $this->requireVisible($id, $scope);
        $conversation->markRead();
        $this->conversations->save($conversation);

        $unread = $this->messages->findUnreadByConversation($id);
        foreach ($unread as $message) {
            $message->markRead();
        }
        if ($unread !== []) {
            $this->messages->saveMany($unread);
        }

        return $conversation;
    }

    public function updateResponsible(
        int $id,
        ?int $userId,
        ImboxAccessScope $scope,
        ?int $actorId = null,
    ): ImboxConversation {
        $conversation = $this->requireVisible($id, $scope);
        if ($userId !== null && $this->users->findById($userId) === null) {
            throw ImboxException::assigneeNotFound($userId);
        }

        $conversation->changeResponsibleUser($userId);
        $this->conversations->save($conversation);

        return $conversation;
    }

    public function link(
        int $id,
        ImboxLinkEntityType $type,
        int $entityId,
        ImboxAccessScope $scope,
    ): ImboxConversation {
        $conversation = $this->requireVisible($id, $scope);

        $allowed = match ($type) {
            ImboxLinkEntityType::DEAL => $scope->canViewDeal,
            ImboxLinkEntityType::CONTACT => $scope->canViewContact,
            ImboxLinkEntityType::COUNTERPARTY => $scope->canViewCounterparty,
        };
        if (!$allowed) {
            throw ImboxException::accessDenied($id);
        }

        match ($type) {
            ImboxLinkEntityType::DEAL => $this->linkDeal($conversation, $entityId),
            ImboxLinkEntityType::CONTACT => $this->linkContact($conversation, $entityId),
            ImboxLinkEntityType::COUNTERPARTY => $this->linkCounterparty($conversation, $entityId),
        };

        $this->conversations->save($conversation);

        return $conversation;
    }

    public function unlink(int $id, ImboxLinkEntityType $type, ImboxAccessScope $scope): ImboxConversation
    {
        $conversation = $this->requireVisible($id, $scope);
        $conversation->unlink($type);
        $this->conversations->save($conversation);

        return $conversation;
    }

    private function requireVisible(int $id, ImboxAccessScope $scope): ImboxConversation
    {
        $conversation = $this->conversations->findById($id)
            ?? throw ImboxException::conversationNotFound($id);

        if (!$scope->allows($conversation)) {
            throw ImboxException::accessDenied($id);
        }

        return $conversation;
    }

    private function linkDeal(ImboxConversation $conversation, int $dealId): void
    {
        $deal = $this->deals->findById($dealId)
            ?? throw ImboxException::linkedEntityNotFound('deal', $dealId);

        $conversation->linkDeal($dealId);

        $counterpartyId = $deal->getCounterpartyId();
        if ($conversation->getCounterpartyId() === null && $counterpartyId !== null) {
            $conversation->linkCounterparty($counterpartyId);
        }

        $contactId = $deal->getContactId();
        if ($conversation->getContactId() === null && $contactId !== null) {
            $conversation->linkContact($contactId);
        }
    }

    private function linkContact(ImboxConversation $conversation, int $contactId): void
    {
        $contact = $this->contacts->findById($contactId)
            ?? throw ImboxException::linkedEntityNotFound('contact', $contactId);

        $conversation->linkContact($contactId);

        $counterpartyId = $contact->getCounterpartyId();
        if ($conversation->getCounterpartyId() === null && $counterpartyId !== null) {
            $conversation->linkCounterparty($counterpartyId);
        }
    }

    private function linkCounterparty(ImboxConversation $conversation, int $counterpartyId): void
    {
        if ($this->counterparties->findById($counterpartyId) === null) {
            throw ImboxException::linkedEntityNotFound('counterparty', $counterpartyId);
        }

        $conversation->linkCounterparty($counterpartyId);
    }
}
