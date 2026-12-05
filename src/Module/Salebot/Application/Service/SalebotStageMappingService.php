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

namespace App\Module\Salebot\Application\Service;

use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Salebot\Domain\Entity\SalebotStageMapping;
use App\Module\Salebot\Domain\Repository\SalebotStageMappingRepositoryInterface;
use App\Module\Salebot\Domain\Service\SalebotStageMappingServiceInterface;
use InvalidArgumentException;

use function trim;

final readonly class SalebotStageMappingService implements SalebotStageMappingServiceInterface
{
    public function __construct(
        private SalebotStageMappingRepositoryInterface $mappings,
        private DealPipelineRepositoryInterface $pipelines,
        private DealStageRepositoryInterface $stages,
    ) {
    }

    public function list(): array
    {
        return $this->mappings->findAll();
    }

    public function resolve(string $funnelId, string $stageId, ?string $stageName): SalebotStageMapping
    {
        $mapping = $this->mappings->find($funnelId, $stageId);
        if ($mapping === null && $stageName !== null && trim($stageName) !== '') {
            $mapping = $this->mappings->findByName($funnelId, $stageName);
        }

        if ($mapping === null) {
            $mapping = new SalebotStageMapping($funnelId, $stageId, $stageName);
            $this->mappings->save($mapping);

            return $mapping;
        }

        if ($stageName !== null && trim($stageName) !== '' && $mapping->getSalebotStageName() !== trim($stageName)) {
            $mapping->changeName($stageName);
            $this->mappings->save($mapping);
        }

        return $mapping;
    }

    public function link(int $id, int $pipelineId, int $stageId): SalebotStageMapping
    {
        $mapping = $this->mappings->findById($id)
            ?? throw new InvalidArgumentException('Маппинг этапа Salebot не найден.');

        $pipeline = $this->pipelines->findById($pipelineId)
            ?? throw new InvalidArgumentException('Воронка Finik не найдена.');
        $stage = $this->stages->findById($stageId)
            ?? throw new InvalidArgumentException('Этап Finik не найден.');
        if ($stage->getPipelineId() !== $pipeline->getId()) {
            throw new InvalidArgumentException('Этап принадлежит другой воронке Finik.');
        }

        $mapping->linkFinik($pipelineId, $stageId);
        $this->mappings->save($mapping);

        return $mapping;
    }

    public function delete(int $id): void
    {
        $mapping = $this->mappings->findById($id)
            ?? throw new InvalidArgumentException('Маппинг этапа Salebot не найден.');
        $this->mappings->delete($mapping);
    }
}
