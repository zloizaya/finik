<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Contact\Domain\Entity\ContactComment;

/**
 * @implements PresenterInterface<ContactComment>
 */
final readonly class ContactCommentPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof ContactComment) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'contactId' => $value->getContactId(),
            'content' => $value->getContent(),
            'authorId' => $value->getAuthorId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
