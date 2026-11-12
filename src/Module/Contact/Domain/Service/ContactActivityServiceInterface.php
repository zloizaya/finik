<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Domain\Service;

use App\Module\Contact\Domain\Entity\Contact;
use App\Module\Contact\Domain\Entity\ContactComment;

interface ContactActivityServiceInterface
{
    /**
     * Сводка активности: комментарии + счётчики связанных сущностей.
     *
     * @return array{comments: list<ContactComment>, counts: array{tasks: int, deals: int, documents: int, comments: int}}
     */
    public function getFeed(int $contactId): array;

    /** @return list<ContactComment> */
    public function getComments(int $contactId): array;

    public function addComment(int $contactId, string $content, ?int $authorId = null): ContactComment;

    public function updateComment(
        int $contactId,
        int $commentId,
        string $content,
        ?int $actorId,
        bool $isAdmin = false,
    ): ContactComment;

    public function deleteComment(int $contactId, int $commentId, ?int $actorId, bool $isAdmin = false): void;

    public function requireContact(int $contactId): Contact;
}
