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

use App\Module\CrmAutomation\Domain\Entity\CrmAutomationActionType;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationActionTypeRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CycleCrmAutomationActionTypeRepository extends AbstractCycleRepository implements CrmAutomationActionTypeRepositoryInterface
{
    protected function entityClass(): string
    {
        return CrmAutomationActionType::class;
    }

    public function findByCode(string $code): ?CrmAutomationActionType
    {
        /** @var CrmAutomationActionType|null $actionType */
        $actionType = $this->repository()->select()->where('code', $code)->fetchOne();

        return $actionType;
    }

    public function findAll(?bool $isEnabled = null): array
    {
        /** @var Select<CrmAutomationActionType> $query */
        $query = $this->repository()->select();

        if ($isEnabled !== null) {
            $query = $query->where('isEnabled', $isEnabled);
        }

        /** @var list<CrmAutomationActionType> $items */
        $items = iterator_to_array($query->orderBy('code')->fetchAll(), false);

        return $items;
    }

    public function save(CrmAutomationActionType $actionType): void
    {
        $this->persist($actionType);
    }
}
