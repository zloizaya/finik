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

use App\Module\CrmAutomation\Domain\Entity\CrmAutomationDraft;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationDraftRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleCrmAutomationDraftRepository extends AbstractCycleRepository implements CrmAutomationDraftRepositoryInterface
{
    protected function entityClass(): string
    {
        return CrmAutomationDraft::class;
    }

    public function findByUserId(int $userId): ?CrmAutomationDraft
    {
        /** @var CrmAutomationDraft|null $draft */
        $draft = $this->repository()->select()->where('userId', $userId)->fetchOne();

        return $draft;
    }

    public function save(CrmAutomationDraft $draft): void
    {
        $this->persist($draft);
    }

    public function delete(CrmAutomationDraft $draft): void
    {
        $this->deleteEntity($draft);
    }

    public function deleteOlderThan(\DateTimeImmutable $moment): int
    {
        /** @var list<CrmAutomationDraft> $drafts */
        $drafts = iterator_to_array(
            $this->repository()->select()->where('updatedAt', '<', $moment)->fetchAll(),
            false,
        );

        foreach ($drafts as $draft) {
            $this->deleteEntity($draft);
        }

        return count($drafts);
    }
}
