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

use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRunOnce;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationRunOnceRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

final class CycleCrmAutomationRunOnceRepository extends AbstractCycleRepository implements CrmAutomationRunOnceRepositoryInterface
{
    protected function entityClass(): string
    {
        return CrmAutomationRunOnce::class;
    }

    public function exists(int $ruleId, CrmAutomationEntity $entity, int $entityId): bool
    {
        /** @var Select<CrmAutomationRunOnce> $query */
        $query = $this->repository()
            ->select()
            ->where('ruleId', $ruleId)
            ->where('entity', $entity->value)
            ->where('entityId', $entityId);

        return $query->count() > 0;
    }

    public function save(CrmAutomationRunOnce $runOnce): void
    {
        $this->persist($runOnce);
    }
}
