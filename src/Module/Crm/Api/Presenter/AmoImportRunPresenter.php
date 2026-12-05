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

namespace App\Module\Crm\Api\Presenter;

use App\Module\Crm\Domain\Entity\AmoImportRun;

final readonly class AmoImportRunPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(AmoImportRun $run): array
    {
        return [
            'id' => $run->getId(),
            'phase' => $run->getPhase()->value,
            'entityType' => $run->getEntityType(),
            'status' => $run->getStatus()->value,
            'cursor' => $run->getCursor(),
            'extractedCount' => $run->getExtractedCount(),
            'loadedCount' => $run->getLoadedCount(),
            'skippedCount' => $run->getSkippedCount(),
            'failedCount' => $run->getFailedCount(),
            'lastError' => $run->getLastError(),
            'startedAt' => $run->getStartedAt()?->format(DATE_ATOM),
            'finishedAt' => $run->getFinishedAt()?->format(DATE_ATOM),
            'createdAt' => $run->getCreatedAt()->format(DATE_ATOM),
        ];
    }

    /**
     * @param list<AmoImportRun> $runs
     * @return list<array<string, mixed>>
     */
    public function presentCollection(array $runs): array
    {
        return array_map(fn(AmoImportRun $run): array => $this->present($run), $runs);
    }
}
