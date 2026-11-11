<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Repository;

use App\Module\Accounting\Domain\Entity\AccountingPeriod;

interface AccountingPeriodRepositoryInterface
{
    public function findById(int $id): ?AccountingPeriod;

    public function findByPeriod(string $period): ?AccountingPeriod;

    /**
     * @return list<AccountingPeriod>
     */
    public function findAll(): array;

    public function existsByPeriod(string $period): bool;

    public function save(AccountingPeriod $period): void;
}
