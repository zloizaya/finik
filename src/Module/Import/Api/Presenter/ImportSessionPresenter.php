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

namespace App\Module\Import\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Import\Domain\Entity\ImportSession;

/**
 * @implements PresenterInterface<ImportSession>
 */
final readonly class ImportSessionPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof ImportSession) {
            return [];
        }

        $session = $value;
        $committedAt = $session->getCommittedAt();

        return [
            'id' => (string) ($session->getId() ?? 0),
            'fileName' => $session->getFileName(),
            'size' => $session->getSize(),
            'status' => $session->getStatusValue(),
            'statusLabel' => $session->getStatus()->label(),
            'columns' => $session->getColumns(),
            'suggestedMapping' => $session->getSuggestedMapping(),
            'importedCount' => $session->getImportedCount(),
            'skippedCount' => $session->getSkippedCount(),
            'skippedDuplicatesCount' => $session->getSkippedDuplicatesCount(),
            'errors' => $session->getErrors(),
            'createdBy' => $session->getCreatedBy(),
            'createdAt' => $session->getCreatedAt()->format(DATE_ATOM),
            'committedAt' => $committedAt?->format(DATE_ATOM),
        ];
    }
}
