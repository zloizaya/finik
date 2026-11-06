<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Repository;

use App\Module\DocumentFlow\Domain\Entity\DocumentRequirement;

interface DocumentRequirementRepositoryInterface
{
    /** @return list<DocumentRequirement> */
    public function findByKind(string $kind): array;

    /** @return list<DocumentRequirement> */
    public function findAll(): array;

    public function save(DocumentRequirement $requirement): void;
}
