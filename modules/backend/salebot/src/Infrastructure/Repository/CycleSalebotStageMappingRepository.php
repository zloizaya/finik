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

namespace App\Module\Salebot\Infrastructure\Repository;

use App\Module\Salebot\Domain\Entity\SalebotStageMapping;
use App\Module\Salebot\Domain\Repository\SalebotStageMappingRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;
use function trim;

final class CycleSalebotStageMappingRepository extends AbstractCycleRepository implements SalebotStageMappingRepositoryInterface
{
    protected function entityClass(): string
    {
        return SalebotStageMapping::class;
    }

    public function findById(int $id): ?SalebotStageMapping
    {
        $mapping = $this->repository()->findByPK($id);

        return $mapping instanceof SalebotStageMapping ? $mapping : null;
    }

    public function findAll(): array
    {
        /** @var list<SalebotStageMapping> $mappings */
        $mappings = iterator_to_array(
            $this->repository()->select()->orderBy('id', 'ASC')->fetchAll(),
            false,
        );

        return $mappings;
    }

    public function find(string $funnelId, string $stageId): ?SalebotStageMapping
    {
        $mapping = $this->repository()
            ->select()
            ->where('salebot_funnel_id', trim($funnelId))
            ->where('salebot_stage_id', trim($stageId))
            ->fetchOne();

        return $mapping instanceof SalebotStageMapping ? $mapping : null;
    }

    public function findByName(string $funnelId, string $stageName): ?SalebotStageMapping
    {
        $mapping = $this->repository()
            ->select()
            ->where('salebot_funnel_id', trim($funnelId))
            ->where('salebot_stage_name', trim($stageName))
            ->orderBy('id', 'ASC')
            ->fetchOne();

        return $mapping instanceof SalebotStageMapping ? $mapping : null;
    }

    public function save(SalebotStageMapping $mapping): void
    {
        $this->persist($mapping);
    }

    public function delete(SalebotStageMapping $mapping): void
    {
        $this->deleteEntity($mapping);
    }
}
