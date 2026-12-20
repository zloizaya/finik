<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Repository;

use App\Module\Payroll\Domain\Entity\PayrollIncomeEntry;

interface PayrollIncomeEntryRepositoryInterface
{
    /**
     * @return list<PayrollIncomeEntry>
     */
    public function findBySource(string $sourceType, int $sourceId): array;

    public function findBySourceCode(string $sourceType, int $sourceId, string $incomeCode): ?PayrollIncomeEntry;

    /**
     * Все записи налогового регистра за календарный год по дате дохода.
     *
     * @return list<PayrollIncomeEntry>
     */
    public function findByYear(int $year): array;

    /**
     * @return list<PayrollIncomeEntry>
     */
    public function findAll(): array;

    public function save(PayrollIncomeEntry $entry): void;

    public function delete(PayrollIncomeEntry $entry): void;

    public function deleteBySource(string $sourceType, int $sourceId): void;
}
