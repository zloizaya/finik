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

namespace App\Module\Module\Infrastructure\Repository;

use App\Module\Module\Domain\Entity\ModuleInstallation;
use App\Module\Module\Domain\Repository\ModuleInstallationRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleModuleInstallationRepository extends AbstractCycleRepository implements ModuleInstallationRepositoryInterface
{
    protected function entityClass(): string
    {
        return ModuleInstallation::class;
    }

    /**
     * @return array<string, ModuleInstallation>
     */
    public function findAll(): array
    {
        /** @var list<ModuleInstallation> $installations */
        $installations = iterator_to_array($this->repository()->findAll(), false);

        $result = [];
        foreach ($installations as $installation) {
            $result[$installation->getModuleKey()] = $installation;
        }
        ksort($result);

        return $result;
    }

    public function findByKey(string $key): ?ModuleInstallation
    {
        /** @var ModuleInstallation|null $installation */
        $installation = $this->repository()->findOne(['moduleKey' => $key]);

        return $installation;
    }

    public function save(ModuleInstallation $installation): void
    {
        $this->persist($installation);
    }

    public function delete(ModuleInstallation $installation): void
    {
        $this->deleteEntity($installation);
    }
}
