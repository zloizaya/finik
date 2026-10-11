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

namespace App\Module\Auth\Infrastructure\Repository;

use App\Module\Auth\Domain\Entity\LoginAttempt;
use App\Module\Auth\Domain\Repository\LoginAttemptRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

use function count;
use function iterator_to_array;

/** Репозиторий попыток входа на Cycle ORM. */
final class CycleLoginAttemptRepository extends AbstractCycleRepository implements LoginAttemptRepositoryInterface
{
    protected function entityClass(): string
    {
        return LoginAttempt::class;
    }

    public function findFailuresSince(string $emailHash, string $ip, DateTimeImmutable $since): array
    {
        /** @var list<LoginAttempt> $attempts */
        $attempts = iterator_to_array(
            $this->repository()
                ->select()
                ->where('emailHash', $emailHash)
                ->where('ip', $ip)
                ->where('success', false)
                ->where('attemptedAt', '>=', $since)
                ->fetchAll(),
            false,
        );

        return $attempts;
    }

    public function save(LoginAttempt $attempt): void
    {
        $this->persist($attempt);
    }

    public function deleteForPair(string $emailHash, string $ip): void
    {
        /** @var list<LoginAttempt> $attempts */
        $attempts = iterator_to_array(
            $this->repository()
                ->select()
                ->where('emailHash', $emailHash)
                ->where('ip', $ip)
                ->fetchAll(),
            false,
        );

        foreach ($attempts as $attempt) {
            $this->deleteEntity($attempt);
        }
    }

    public function deleteForEmailHash(string $emailHash): int
    {
        /** @var list<LoginAttempt> $attempts */
        $attempts = iterator_to_array(
            $this->repository()
                ->select()
                ->where('emailHash', $emailHash)
                ->fetchAll(),
            false,
        );

        foreach ($attempts as $attempt) {
            $this->deleteEntity($attempt);
        }

        return count($attempts);
    }

    public function deleteOlderThan(DateTimeImmutable $before): int
    {
        /** @var list<LoginAttempt> $attempts */
        $attempts = iterator_to_array(
            $this->repository()
                ->select()
                ->where('attemptedAt', '<', $before)
                ->fetchAll(),
            false,
        );

        foreach ($attempts as $attempt) {
            $this->deleteEntity($attempt);
        }

        return count($attempts);
    }
}
