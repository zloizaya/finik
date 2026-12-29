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

namespace App\Module\DocumentTemplate\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;

/**
 * @implements PresenterInterface<DocumentTemplate>
 */
final readonly class DocumentTemplatePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof DocumentTemplate) {
            return [];
        }

        $template = $value;
        $id = (string) ($template->getId() ?? 0);
        $documentType = $template->getDocumentType();
        $storagePath = $template->getStoragePath();
        $isBuiltin = str_starts_with($storagePath, 'builtin://');

        return [
            'id' => $id,
            'name' => $template->getName(),
            'documentType' => $documentType->value,
            'documentTypeLabel' => $documentType->label(),
            'fileName' => $template->getFileName(),
            'originalName' => $isBuiltin ? substr($storagePath, strlen('builtin://')) : null,
            'isBuiltin' => $isBuiltin,
            'mimeType' => $template->getMimeType(),
            'size' => $template->getSize(),
            'isActive' => $template->isActive(),
            'uploadedBy' => $template->getUploadedBy(),
            'createdAt' => $template->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $template->getUpdatedAt()?->format(DATE_ATOM),
            'downloadUrl' => '/document-templates/' . $id . '/download',
        ];
    }
}