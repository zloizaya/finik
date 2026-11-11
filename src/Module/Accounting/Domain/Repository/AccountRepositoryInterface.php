<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Repository;

use App\Module\Accounting\Domain\Entity\Account;

interface AccountRepositoryInterface
{
    public function findById(int $id): ?Account;

    public function findByCode(string $code): ?Account;

    /**
     * @return list<Account>
     */
    public function findAll(bool $onlyActive = false): array;

    public function existsByCode(string $code, ?int $exceptId = null): bool;

    /**
     * Количество использований счёта в строках проводок и правилах.
     */
    public function countUsage(int $accountId): int;

    public function isInUse(int $accountId): bool;

    public function save(Account $account): void;

    public function delete(Account $account): void;
}
