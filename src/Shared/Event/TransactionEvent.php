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

namespace App\Shared\Event;

/**
 * Имена бизнес-событий модуля Transaction.
 *
 * Модуль Transaction не зависит от Invoice: удаление операции публикует
 * событие, а модуль Invoice на него подписывается и отвязывает платёж по
 * счёту (см. `config/common/events/invoice.php`).
 */
final class TransactionEvent
{
    /**
     * Операция создана. Контекст: `transactionId` (int), `type` (string),
     * `amount` (int, копейки), `transfer` (bool — часть перевода).
     */
    public const CREATED = 'transaction.created';

    /**
     * Операция удалена. Контекст: `transactionId` (int), `type` (string),
     * `transfer` (bool — часть перевода).
     */
    public const DELETED = 'transaction.deleted';
}
