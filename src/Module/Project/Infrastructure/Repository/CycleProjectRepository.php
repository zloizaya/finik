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

namespace App\Module\Project\Infrastructure\Repository;

use App\Module\Project\Domain\Entity\Project;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;

final class CycleProjectRepository extends AbstractCycleRepository implements ProjectRepositoryInterface
{
    protected function entityClass(): string
    {
        return Project::class;
    }

    public function findById(int $id): ?Project
    {
        $project = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $project instanceof Project ? $project : null;
    }

    public function findWithDeleted(int $id): ?Project
    {
        $project = $this->repository()->findByPK($id);

        return $project instanceof Project ? $project : null;
    }

    public function findByName(string $name): ?Project
    {
        $project = $this->repository()
            ->select()
            ->where('name', $name)
            ->fetchOne();

        return $project instanceof Project ? $project : null;
    }

    public function findByCode(string $code): ?Project
    {
        $project = $this->repository()
            ->select()
            ->where('code', $code)
            ->fetchOne();

        return $project instanceof Project ? $project : null;
    }

    public function findAll(): array
    {
        /** @var list<Project> $projects */
        $projects = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $projects;
    }

    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<Project> $projects */
        $projects = iterator_to_array(
            $this->repository()
                ->select()
                ->where('id', 'IN', $ids)
                ->andWhere('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $projects;
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?array $allowedIds = null,
        ?string $search = null,
    ): PaginatedResult {
        if ($allowedIds !== null && $allowedIds === []) {
            /** @var PaginatedResult<Project> $empty */
            $empty = PaginatedResult::empty($params->page, $params->perPage);

            return $empty;
        }

        /** @var Select<Project> $select */
        $select = $this->repository()->select()->where('deleted_at', null);

        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($allowedIds !== null) {
            $select->andWhere('id', 'IN', $allowedIds);
        }
        if ($search !== null && $search !== '') {
            $select->andWhere(
                static function (QueryBuilder $q) use ($search): void {
                    $q->where('name', 'ILIKE', '%' . $search . '%')
                        ->orWhere('code', 'ILIKE', '%' . $search . '%');
                },
            );
        }

        return $this->paginate($select, ['id' => 'DESC'], $params);
    }

    public function save(Project $project): void
    {
        $this->persist($project);
    }

    public function delete(Project $project): void
    {
        $project->markDeleted();
        $this->persist($project);
    }
}
