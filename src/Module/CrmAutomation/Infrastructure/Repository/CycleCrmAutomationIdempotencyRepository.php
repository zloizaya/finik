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

namespace App\Module\CrmAutomation\Infrastructure\Repository;

use App\Module\CrmAutomation\Domain\Entity\CrmAutomationIdempotency;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationIdempotencyRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;
use Throwable;

use function iterator_to_array;

final class CycleCrmAutomationIdempotencyRepository extends AbstractCycleRepository implements CrmAutomationIdempotencyRepositoryInterface
{
    protected function entityClass(): string
    {
        return CrmAutomationIdempotency::class;
    }

    public function claim(string $key): bool
    {
        if ($this->exists($key)) {
            return false;
        }

        try {
            $this->persist(new CrmAutomationIdempotency($key));
        } catch (Throwable) {
            // Unique-индекс — единственный надёжный арбитр в гонке двух job.
            return !$this->exists($key);
        }

        return true;
    }

    public function release(string $key): void
    {
        /** @var CrmAutomationIdempotency|null $entity */
        $entity = $this->repository()->select()->where('idempotencyKey', $key)->fetchOne();
        if ($entity instanceof CrmAutomationIdempotency) {
            $this->deleteEntity($entity);
        }
    }

    /** @phpstan-impure */
    public function exists(string $key): bool
    {
        return $this->repository()->select()->where('idempotencyKey', $key)->count() > 0;
    }

    public function deleteOlderThan(DateTimeImmutable $moment): int
    {
        /** @var list<CrmAutomationIdempotency> $items */
        $items = iterator_to_array(
            $this->repository()->select()->where('createdAt', '<', $moment)->fetchAll(),
            false,
        );

        foreach ($items as $item) {
            $this->deleteEntity($item);
        }

        return count($items);
    }
}
