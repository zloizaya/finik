<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Repository;

use App\Module\Tax\Domain\Entity\TaxCalendarRule;
use App\Shared\Domain\Tax\TaxRegime;

interface TaxCalendarRuleRepositoryInterface
{
    public function findById(int $id): ?TaxCalendarRule;
    /** @return list<TaxCalendarRule> */
    public function findByRegime(TaxRegime $regime): array;
    /** @return list<TaxCalendarRule> */
    public function findAll(): array;
    public function save(TaxCalendarRule $rule): void;
    public function existsByProfileId(int $profileId): bool;
}
