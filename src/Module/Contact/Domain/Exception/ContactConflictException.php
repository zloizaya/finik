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

final class ContactConflictException extends RuntimeException
{
    public static function duplicate(string $field, string $value): self
    {
        return new self(sprintf('Контакт с таким %s уже существует: %s.', $field, $value));
    }

    public static function alreadyDeleted(int $id): self
    {
        return new self(sprintf('Контакт #%d уже удалён.', $id));
    }

    public static function commentNotOwned(): self
    {
        return new self('Изменить комментарий может только его автор.');
    }
}
