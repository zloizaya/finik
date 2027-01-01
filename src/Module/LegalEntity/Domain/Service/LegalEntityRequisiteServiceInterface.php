<?php

declare(strict_types=1);

namespace App\Module\LegalEntity\Domain\Service;

use App\Module\LegalEntity\Domain\Entity\LegalEntityRequisite;

interface LegalEntityRequisiteServiceInterface
{
    /**
     * @return list<LegalEntityRequisite>
     */
    public function findAll(?int $legalEntityId = null): array;

    /**
     * @return list<LegalEntityRequisite>
     */
    public function listByLegalEntity(int $legalEntityId): array;

    public function findById(int $id): ?LegalEntityRequisite;

    public function findDefault(int $legalEntityId): ?LegalEntityRequisite;

    /**
     * Явно выбранные реквизиты юрлица, иначе реквизиты по умолчанию.
     */
    public function resolve(?int $legalEntityId, ?int $requisiteId = null): ?LegalEntityRequisite;

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $legalEntityId, array $data): LegalEntityRequisite;

    /**
     * @param array<string, mixed> $changes
     */
    public function update(int $legalEntityId, int $id, array $changes): LegalEntityRequisite;

    public function delete(int $legalEntityId, int $id): void;
}
