<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

use DateTimeImmutable;

interface PayrollDebtServiceInterface
{
    /**
     * @return array{
     *     items: list<array<string, mixed>>,
     *     totalsByCurrency: list<array{currency: string, accrued: int, paid: int, remaining: int}>,
     *     total: int
     * }
     */
    public function report(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $employeeId = null,
        ?int $departmentId = null,
        ?string $currency = null,
        string $display = 'net',
    ): array;
    /**
     * Агрегированный отчёт по задолженности в разрезе сотрудников.
     *
     * @return array{
     *     items: list<array<string, mixed>>,
     *     totalsByCurrency: list<array{currency: string, accrued: int, paid: int, remaining: int, employeesCount: int, documentsCount: int}>,
     *     total: int,
     *     documentsTotal: int,
     *     page: int,
     *     perPage: int,
     *     pages: int
     * }
     */
    public function employeesReport(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $employeeId = null,
        ?int $departmentId = null,
        ?string $currency = null,
        ?string $status = null,
        ?string $search = null,
        string $sort = 'employeeName',
        string $order = 'asc',
        int $page = 1,
        int $perPage = 50,
        string $display = 'net',
    ): array;

    /**
     * Детализация задолженности сотрудника: документы и история выплат.
     *
     * @return array<string, mixed>
     */
    public function employeeDetail(
        int $employeeId,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?string $currency = null,
        ?string $status = null,
        string $display = 'net',
    ): array;

}
