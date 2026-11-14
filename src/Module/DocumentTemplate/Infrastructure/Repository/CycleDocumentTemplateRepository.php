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

namespace App\Module\DocumentTemplate\Infrastructure\Repository;

use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Repository\DocumentTemplateRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CycleDocumentTemplateRepository extends AbstractCycleRepository implements DocumentTemplateRepositoryInterface
{
    protected function entityClass(): string
    {
        return DocumentTemplate::class;
    }

    public function findById(int $id): ?DocumentTemplate
    {
        $template = $this->repository()
            ->select()
            ->where('id', $id)
            ->fetchOne();

        return $template instanceof DocumentTemplate ? $template : null;
    }

    public function findActiveByType(string $documentType): ?DocumentTemplate
    {
        $template = $this->repository()
            ->select()
            ->where('document_type', $documentType)
            ->where('is_active', true)
            ->orderBy('id', 'DESC')
            ->fetchOne();

        return $template instanceof DocumentTemplate ? $template : null;
    }

    public function findByType(string $documentType): array
    {
        /** @var Select<DocumentTemplate> $select */
        $select = $this->repository()
            ->select()
            ->where('document_type', $documentType)
            ->orderBy('id', 'ASC');

        /** @var list<DocumentTemplate> $templates */
        $templates = iterator_to_array($select->fetchAll(), false);

        return $templates;
    }

    public function findPage(
        PaginationParams $params,
        ?string $documentType = null,
        ?bool $isActive = null,
    ): PaginatedResult {
        /** @var Select<DocumentTemplate> $select */
        $select = $this->repository()->select();

        if ($documentType !== null) {
            $select->where('document_type', $documentType);
        }
        if ($isActive !== null) {
            $select->where('is_active', $isActive);
        }

        return $this->paginate($select, ['created_at' => 'DESC', 'id' => 'DESC'], $params);
    }

    public function findAll(): array
    {
        /** @var Select<DocumentTemplate> $select */
        $select = $this->repository()->select()->orderBy('id', 'ASC');

        /** @var list<DocumentTemplate> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function deactivateOthers(string $documentType, ?int $exceptId = null): array
    {
        /** @var Select<DocumentTemplate> $select */
        $select = $this->repository()->select()
            ->where('document_type', $documentType)
            ->where('is_active', true);

        if ($exceptId !== null) {
            $select->where('id', '!=', $exceptId);
        }

        /** @var list<DocumentTemplate> $templates */
        $templates = iterator_to_array($select->fetchAll(), false);

        foreach ($templates as $template) {
            $template->deactivate();
        }

        return $templates;
    }

    public function save(DocumentTemplate $template): void
    {
        $this->persist($template);
    }

    public function delete(DocumentTemplate $template): void
    {
        $this->deleteEntity($template);
    }
}