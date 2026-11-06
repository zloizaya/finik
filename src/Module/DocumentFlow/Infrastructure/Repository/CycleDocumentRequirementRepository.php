<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Infrastructure\Repository;

use App\Module\DocumentFlow\Domain\Entity\DocumentRequirement;
use App\Module\DocumentFlow\Domain\Repository\DocumentRequirementRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleDocumentRequirementRepository extends AbstractCycleRepository implements DocumentRequirementRepositoryInterface
{
    protected function entityClass(): string
    {
        return DocumentRequirement::class;
    }

    public function findByKind(string $kind): array
    {
        /** @var list<DocumentRequirement> $items */
        $items = iterator_to_array(
            $this->repository()->select()->where('kind', $kind)->orderBy('sortOrder', 'ASC')->orderBy('id', 'ASC')->fetchAll(),
            false,
        );

        return $items;
    }

    public function findAll(): array
    {
        /** @var list<DocumentRequirement> $items */
        $items = iterator_to_array($this->repository()->select()->orderBy('kind', 'ASC')->orderBy('sortOrder', 'ASC')->fetchAll(), false);

        return $items;
    }

    public function save(DocumentRequirement $requirement): void
    {
        $this->persist($requirement);
    }
}
