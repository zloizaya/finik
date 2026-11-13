<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Shared\Event;

/** Имена бизнес-событий модуля Contact. */
final class ContactEvent
{
    /** Контакт удалён. Контекст: `contactId` (int). */
    public const DELETED = 'contact.deleted';
}
