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

namespace App\Module\Bizon365\Infrastructure\Repository;

use App\Module\Bizon365\Domain\Entity\Bizon365Webinar;
use App\Module\Bizon365\Domain\Repository\Bizon365WebinarRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleBizon365WebinarRepository extends AbstractCycleRepository implements Bizon365WebinarRepositoryInterface
{
    protected function entityClass(): string
    {
        return Bizon365Webinar::class;
    }

    public function findById(int $id): ?Bizon365Webinar
    {
        $webinar = $this->repository()->findByPK($id);

        return $webinar instanceof Bizon365Webinar ? $webinar : null;
    }

    public function findByExternalId(string $externalId): ?Bizon365Webinar
    {
        $webinar = $this->repository()
            ->select()
            ->where('external_id', $externalId)
            ->fetchOne();

        return $webinar instanceof Bizon365Webinar ? $webinar : null;
    }

    public function page(
        ?string $type,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        PaginationParams $params,
    ): PaginatedResult {
        $select = $this->repository()->select();
        if ($type !== null && $type !== '') {
            $select->where('type', $type);
        }
        if ($from !== null) {
            $select->where('started_at', '>=', $from);
        }
        if ($to !== null) {
            $select->where('started_at', '<=', $to);
        }

        /** @var PaginatedResult<Bizon365Webinar> $result */
        $result = $this->paginate($select, ['started_at' => 'DESC', 'id' => 'DESC'], $params);

        return $result;
    }

    public function findAll(): array
    {
        /** @var list<Bizon365Webinar> $webinars */
        $webinars = iterator_to_array(
            $this->repository()->select()->orderBy('id', 'ASC')->fetchAll(),
            false,
        );

        return $webinars;
    }

    public function save(Bizon365Webinar $webinar): void
    {
        $this->persist($webinar);
    }

    public function count(): int
    {
        return $this->repository()->select()->count();
    }
}
