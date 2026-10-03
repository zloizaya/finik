<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Repository;

use App\Module\Tax\Domain\Entity\TaxProfile;

interface TaxProfileRepositoryInterface
{
    public function findById(int $id): ?TaxProfile;
    public function findAllActive(): array;
    public function findActive(): ?TaxProfile;
    public function save(TaxProfile $taxProfile): void;
    public function delete(TaxProfile $taxProfile): void;
}
