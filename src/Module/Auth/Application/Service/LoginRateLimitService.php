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

namespace App\Module\Auth\Application\Service;

use App\Module\Auth\Domain\Entity\LoginAttempt;
use App\Module\Auth\Domain\Exception\TooManyLoginAttemptsException;
use App\Module\Auth\Domain\Repository\LoginAttemptRepositoryInterface;
use App\Module\Auth\Domain\Service\LoginRateLimitServiceInterface;
use DateTimeImmutable;
use DateTimeZone;

use function count;
use function hash;
use function strtolower;
use function trim;

/**
 * Rate limiting входа: не больше MAX_FAILURES неудач на пару email+ip
 * за WINDOW_SECONDS. E-mail в БД хранится хешем (PII не пишем).
 */
final class LoginRateLimitService implements LoginRateLimitServiceInterface
{
    /** Неудач за окно до блокировки. */
    public const MAX_FAILURES = 5;

    /** Окно подсчёта, секунды (15 минут). */
    public const WINDOW_SECONDS = 900;

    public function __construct(
        private readonly LoginAttemptRepositoryInterface $loginAttempts,
    ) {
    }

    public function assertAllowed(string $email, string $ip): void
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $since = $now->modify('-' . self::WINDOW_SECONDS . ' seconds');
        $failures = $this->loginAttempts->findFailuresSince(
            $this->emailHash($email),
            $ip,
            $since,
        );

        if (count($failures) < self::MAX_FAILURES) {
            return;
        }

        throw TooManyLoginAttemptsException::create(self::WINDOW_SECONDS);
    }

    public function recordFailure(string $email, string $ip): void
    {
        $this->loginAttempts->save(new LoginAttempt(
            $this->emailHash($email),
            $ip,
            new DateTimeImmutable('now', new DateTimeZone('UTC')),
            false,
        ));
    }

    public function recordSuccess(string $email, string $ip): void
    {
        $this->loginAttempts->deleteForPair($this->emailHash($email), $ip);
    }

    public function purgeOlderThan(DateTimeImmutable $before): int
    {
        return $this->loginAttempts->deleteOlderThan($before);
    }

    /** @return non-empty-string */
    private function emailHash(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }
}
