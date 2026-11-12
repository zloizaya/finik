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
 * Лента контакта: комментарии + счётчики связанных сущностей.
 *
 * @implements PresenterInterface<array<array-key, mixed>>
 */
final readonly class ContactFeedPresenter implements PresenterInterface
{
    public function __construct(
        private ContactCommentPresenter $comments,
    ) {
    }

    public function present(mixed $value): array
    {
        /** @var list<ContactComment> $comments */
        $comments = is_array($value['comments'] ?? null) ? $value['comments'] : [];
        /** @var array<string, int> $counts */
        $counts = is_array($value['counts'] ?? null) ? $value['counts'] : [];

        return [
            'comments' => array_map(
                fn (ContactComment $comment): array => $this->comments->present($comment),
                $comments,
            ),
            'counts' => $counts,
        ];
    }
}
