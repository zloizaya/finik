<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Contact\Domain\Entity\Contact;
use App\Module\Contact\Domain\Entity\ContactComment;
use App\Module\Contact\Domain\Exception\ContactConflictException;
use App\Module\Contact\Domain\Exception\ContactNotFoundException;
use App\Module\Contact\Domain\Repository\ContactCommentRepositoryInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contact\Domain\Service\ContactActivityServiceInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentServiceInterface;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;

use function count;

final class ContactActivityService implements ContactActivityServiceInterface
{
    private const COMMENT_ENTITY_TYPE = 'contact_comment';

    public function __construct(
        private readonly ContactRepositoryInterface $contacts,
        private readonly ContactCommentRepositoryInterface $comments,
        private readonly TaskRepositoryInterface $tasks,
        private readonly DealRepositoryInterface $deals,
        private readonly DocumentServiceInterface $documents,
        private readonly AuditServiceInterface $auditService,
    ) {
    }

    public function getFeed(int $contactId): array
    {
        $this->requireContact($contactId);

        $comments = $this->comments->findByContact($contactId);
        $tasksCount = count($this->tasks->findByEntity('contact', $contactId));
        $dealsCount = count($this->deals->findByContactId($contactId));
        $documentsCount = count($this->documents->findBySource('contact', $contactId));

        return [
            'comments' => $comments,
            'counts' => [
                'tasks' => $tasksCount,
                'deals' => $dealsCount,
                'documents' => $documentsCount,
                'comments' => count($comments),
            ],
        ];
    }

    public function getComments(int $contactId): array
    {
        $this->requireContact($contactId);

        return $this->comments->findByContact($contactId);
    }

    public function addComment(int $contactId, string $content, ?int $authorId = null): ContactComment
    {
        $this->requireContact($contactId);

        $comment = new ContactComment($contactId, $content, $authorId);
        $this->comments->save($comment);

        $this->auditService->log(
            self::COMMENT_ENTITY_TYPE,
            (string) $comment->getId(),
            AuditAction::Create,
            $authorId,
            ['contactId' => $contactId],
        );

        return $comment;
    }

    public function updateComment(
        int $contactId,
        int $commentId,
        string $content,
        ?int $actorId,
        bool $isAdmin = false,
    ): ContactComment {
        $comment = $this->requireComment($contactId, $commentId);
        $this->assertCommentOwner($comment, $actorId, $isAdmin);

        $comment->changeContent($content);
        $this->comments->save($comment);

        $this->auditService->log(
            self::COMMENT_ENTITY_TYPE,
            (string) $commentId,
            AuditAction::Update,
            $actorId,
            ['contactId' => $contactId],
        );

        return $comment;
    }

    public function deleteComment(int $contactId, int $commentId, ?int $actorId, bool $isAdmin = false): void
    {
        $comment = $this->requireComment($contactId, $commentId);
        $this->assertCommentOwner($comment, $actorId, $isAdmin);

        $this->comments->delete($comment);

        $this->auditService->log(
            self::COMMENT_ENTITY_TYPE,
            (string) $commentId,
            AuditAction::Delete,
            $actorId,
            ['contactId' => $contactId],
        );
    }

    public function requireContact(int $contactId): Contact
    {
        $contact = $this->contacts->findById($contactId);

        if ($contact === null) {
            throw ContactNotFoundException::forId($contactId);
        }

        return $contact;
    }

    private function requireComment(int $contactId, int $commentId): ContactComment
    {
        $this->requireContact($contactId);

        $comment = $this->comments->findById($commentId);

        if ($comment === null || $comment->getContactId() !== $contactId) {
            throw ContactNotFoundException::forComment($contactId, $commentId);
        }

        return $comment;
    }

    private function assertCommentOwner(ContactComment $comment, ?int $actorId, bool $isAdmin): void
    {
        if ($isAdmin) {
            return;
        }

        $authorId = $comment->getAuthorId();

        if ($authorId === null || $actorId === null || $authorId === $actorId) {
            return;
        }

        throw ContactConflictException::commentNotOwned();
    }
}
