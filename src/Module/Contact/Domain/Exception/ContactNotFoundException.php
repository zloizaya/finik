<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Domain\Exception;

use RuntimeException;

use function sprintf;

final class ContactNotFoundException extends RuntimeException
{
    public static function forId(int $id): self
    {
        return new self(sprintf('Контакт #%d не найден.', $id));
    }

    public static function forComment(int $contactId, int $commentId): self
    {
        return new self(sprintf('Комментарий #%d контакта #%d не найден.', $commentId, $contactId));
    }
}
