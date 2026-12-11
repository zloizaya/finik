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

namespace App\Module\Salebot\Domain\Repository;

use App\Module\Salebot\Domain\Entity\SalebotStageMapping;

interface SalebotStageMappingRepositoryInterface
{
    public function findById(int $id): ?SalebotStageMapping;

    /**
     * @return list<SalebotStageMapping>
     */
    public function findAll(): array;

    public function find(string $funnelId, string $stageId): ?SalebotStageMapping;

    public function findByName(string $funnelId, string $stageName): ?SalebotStageMapping;

    public function save(SalebotStageMapping $mapping): void;

    public function delete(SalebotStageMapping $mapping): void;
}
