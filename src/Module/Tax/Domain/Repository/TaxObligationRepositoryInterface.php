<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Repository;

use App\Module\Tax\Domain\Entity\TaxObligation;
use App\Module\Tax\Domain\Enum\TaxObligationKind;
use App\Module\Tax\Domain\Enum\TaxObligationStatus;
use DateTimeImmutable;

interface TaxObligationRepositoryInterface
{
    public function findById(int $id): ?TaxObligation;
    public function findExisting(?int $profileId, TaxObligationKind $kind, DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $due): ?TaxObligation;
    public function existsByProfileId(int $profileId): bool;
    public function save(TaxObligation $obligation): void;
    public function delete(TaxObligation $obligation): void;
    /** @return list<TaxObligation> */
    public function findForYear(int $year, ?TaxObligationStatus $status = null): array;
    /** @return list<TaxObligation> */
    public function findUpcoming(DateTimeImmutable $asOf, int $days): array;
    /** @return list<TaxObligation> */
    public function findPlannedOverdue(DateTimeImmutable $asOf): array;
}
