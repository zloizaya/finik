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

namespace App\Module\Auth\Domain\Service;

use App\Module\Auth\Domain\Exception\TooManyLoginAttemptsException;
use DateTimeImmutable;

interface LoginRateLimitServiceInterface
{
    /**
     * Бросает TooManyLoginAttemptsException, если пара email+ip исчерпала
     * лимит неудач за окно. $retryAfter — секунды до снятия блокировки.
     *
     * @throws TooManyLoginAttemptsException
     */
    public function assertAllowed(string $email, string $ip): void;

    public function recordFailure(string $email, string $ip): void;

    /** Успешный вход сбрасывает счётчик неудач пары email+ip. */
    public function recordSuccess(string $email, string $ip): void;

    /** Удаляет попытки старше $before. Возвращает число удалённых. */
    public function purgeOlderThan(DateTimeImmutable $before): int;
}
