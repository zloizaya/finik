<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Domain\Repository;

use App\Module\Contact\Domain\Entity\ContactComment;

interface ContactCommentRepositoryInterface
{
    public function findById(int $id): ?ContactComment;

    /**
     * Комментарии контакта в порядке `created_at, id`.
     *
     * @return list<ContactComment>
     */
    public function findByContact(int $contactId): array;

    public function countByContact(int $contactId): int;

    public function save(ContactComment $comment): void;

    public function delete(ContactComment $comment): void;
}
