<?php

declare(strict_types=1);

namespace App\Module\LegalEntity\Domain\Repository;

use App\Module\LegalEntity\Domain\Entity\LegalEntityRequisite;

interface LegalEntityRequisiteRepositoryInterface
{
    public function findById(int $id): ?LegalEntityRequisite;

    /**
     * @return list<LegalEntityRequisite>
     */
    public function findAll(?int $legalEntityId = null): array;

    /**
     * @return list<LegalEntityRequisite>
     */
    public function findByLegalEntityId(int $legalEntityId): array;

    public function findDefaultByLegalEntityId(int $legalEntityId): ?LegalEntityRequisite;

    public function save(LegalEntityRequisite $requisite): void;

    public function delete(LegalEntityRequisite $requisite): void;
}
