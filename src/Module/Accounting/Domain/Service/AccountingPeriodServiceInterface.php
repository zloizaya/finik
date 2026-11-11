<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Service;

use App\Module\Accounting\Domain\Entity\AccountingPeriod;
use DateTimeImmutable;

interface AccountingPeriodServiceInterface
{
    /**
     * @return list<AccountingPeriod>
     */
    public function findAll(): array;

    public function findById(int $id): AccountingPeriod;

    public function findByPeriod(string $period): AccountingPeriod;

    public function close(int $id, ?int $actorId = null): AccountingPeriod;

    public function reopen(int $id, ?int $actorId = null): AccountingPeriod;

    /**
     * @throws \App\Module\Accounting\Domain\Exception\AccountingConflictException
     */
    public function assertOpen(DateTimeImmutable $date): void;
}
