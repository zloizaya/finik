<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Repository;

use App\Module\Employee\Domain\Entity\EmploymentContractAmendment;

interface EmploymentContractAmendmentRepositoryInterface
{
    public function findById(int $id): ?EmploymentContractAmendment;
    public function findForContract(int $contractId): array;
    public function findForContractAndId(int $contractId, int $id): ?EmploymentContractAmendment;
    public function save(EmploymentContractAmendment $amendment): void;
    public function delete(EmploymentContractAmendment $amendment): void;
}
