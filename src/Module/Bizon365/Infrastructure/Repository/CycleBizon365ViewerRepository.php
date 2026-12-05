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

use App\Module\Bizon365\Domain\Entity\Bizon365Viewer;
use App\Module\Bizon365\Domain\Repository\Bizon365ViewerRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleBizon365ViewerRepository extends AbstractCycleRepository implements Bizon365ViewerRepositoryInterface
{
    protected function entityClass(): string
    {
        return Bizon365Viewer::class;
    }

    public function findByWebinarAndExternalId(int $webinarId, string $externalViewerId): ?Bizon365Viewer
    {
        $viewer = $this->repository()
            ->select()
            ->where('webinar_id', $webinarId)
            ->where('external_viewer_id', $externalViewerId)
            ->fetchOne();

        return $viewer instanceof Bizon365Viewer ? $viewer : null;
    }

    public function findByWebinar(int $webinarId): array
    {
        /** @var list<Bizon365Viewer> $viewers */
        $viewers = iterator_to_array(
            $this->repository()
                ->select()
                ->where('webinar_id', $webinarId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $viewers;
    }

    public function pageByWebinar(int $webinarId, PaginationParams $params): PaginatedResult
    {
        $select = $this->repository()->select()->where('webinar_id', $webinarId);

        /** @var PaginatedResult<Bizon365Viewer> $result */
        $result = $this->paginate($select, ['id' => 'ASC'], $params);

        return $result;
    }

    public function findUnmatched(int $limit = 500): array
    {
        /** @var list<Bizon365Viewer> $viewers */
        $viewers = iterator_to_array(
            $this->repository()
                ->select()
                ->where('counterparty_id', null)
                ->orderBy('id', 'ASC')
                ->limit($limit)
                ->fetchAll(),
            false,
        );

        return $viewers;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        /** @var list<Bizon365Viewer> $viewers */
        $viewers = iterator_to_array(
            $this->repository()
                ->select()
                ->where('counterparty_id', $counterpartyId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $viewers;
    }

    public function save(Bizon365Viewer $viewer): void
    {
        $this->persist($viewer);
    }

    public function saveMany(iterable $viewers): void
    {
        $this->persistAll($viewers);
    }

    public function count(): int
    {
        return $this->repository()->select()->count();
    }

    public function countUnmatched(): int
    {
        return $this->repository()
            ->select()
            ->where('counterparty_id', null)
            ->count();
    }
}
