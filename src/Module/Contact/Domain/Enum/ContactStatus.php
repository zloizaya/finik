<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Domain\Enum;

/** Статус контакта. */
enum ContactStatus: string
{
    case Active = 'active';
    case Archived = 'archived';

    public static function fromNullable(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Active;
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Активный',
            self::Archived => 'В архиве',
        };
    }
}
