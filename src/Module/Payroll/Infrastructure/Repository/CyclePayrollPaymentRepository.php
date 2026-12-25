<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Payroll\Infrastructure\Repository;

use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollPeriodAggregate;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;
use function sprintf;

final class CyclePayrollPaymentRepository extends AbstractCycleRepository implements PayrollPaymentRepositoryInterface
{
    /** @var array<string, string> */
    private const SORT_COLUMNS = [
        'period' => 'period_start',
        'employee' => 'employee.full_name',
        'gross' => 'gross_amount',
        'ndfl' => 'ndfl',
        'contributions' => 'contributions',
        'net' => 'net_amount',
        'status' => 'status',
        'createdAt' => 'created_at',
    ];

    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly DatabaseInterface $database,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return PayrollPayment::class;
    }

    public function findById(int $id): ?PayrollPayment
    {
        $payment = $this->repository()->findByPK($id);

        return $payment instanceof PayrollPayment ? $payment : null;
    }

    public function findByIdForUpdate(int $id): ?PayrollPayment
    {
        /** @var PayrollPayment|null $payment */
        $payment = $this->repository()
            ->select()
            ->where('id', $id)
            ->forUpdate()
            ->fetchOne();

        return $payment;
    }

    public function findAll(
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array {
        $select = $this->criteriaSelect($employeeId, $status, $from, $to);
        $select->orderBy('id', 'ASC');

        /** @var list<PayrollPayment> $payments */
        $payments = iterator_to_array($select->fetchAll(), false);

        return $payments;
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?string $sort = null,
        string $order = 'asc',
    ): PaginatedResult {
        $select = $this->criteriaSelect($employeeId, $status, $from, $to);
        $column = $sort !== null ? (self::SORT_COLUMNS[$sort] ?? 'id') : 'id';

        if ($column === 'employee.full_name') {
            $select->with('employee');
        }

        $direction = strtoupper($order) === 'DESC' ? 'DESC' : 'ASC';
        $orderBy = $column === 'id' ? ['id' => $direction] : [$column => $direction, 'id' => 'ASC'];

        return $this->paginate($select, $orderBy, $params);
    }

    public function findOverlapping(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $select = $this->repository()
            ->select()
            ->where('period_end', '>=', $from)
            ->andWhere('period_start', '<=', $to)
            ->orderBy('period_start', 'ASC')
            ->orderBy('id', 'ASC');

        /** @var list<PayrollPayment> $payments */
        $payments = iterator_to_array($select->fetchAll(), false);

        return $payments;
    }

    public function existsForEmployeeAndPeriod(
        int $employeeId,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
    ): bool {
        $count = $this->repository()
            ->select()
            ->where('employee_id', $employeeId)
            ->andWhere('period_start', $periodStart)
            ->andWhere('period_end', $periodEnd)
            ->count();

        return $count > 0;
    }

    public function findYearForEmployee(int $employeeId, int $year, ?int $excludeId = null): array
    {
        $select = $this->repository()
            ->select()
            ->where('employee_id', $employeeId)
            ->andWhere('status', '!=', 'cancelled')
            ->andWhere('period_end', '>=', sprintf('%04d-01-01', $year))
            ->andWhere('period_end', '<=', sprintf('%04d-12-31', $year))
            ->orderBy('period_end', 'ASC')
            ->orderBy('id', 'ASC');

        if ($excludeId !== null) {
            $select->andWhere('id', '!=', $excludeId);
        }

        /** @var list<PayrollPayment> $payments */
        $payments = iterator_to_array($select->fetchAll(), false);

        return $payments;
    }

    public function hasPayments(int $employeeId): bool
    {
        return $this->repository()
                ->select()
                ->where('employee_id', $employeeId)
                ->count() > 0;
    }

    public function save(PayrollPayment $payment): void
    {
        $this->persist($payment);
    }

    public function delete(PayrollPayment $payment): void
    {
        $this->deleteEntity($payment);
    }

    /**
     * @return Select<PayrollPayment>
     */
    private function criteriaSelect(
        ?int $employeeId,
        ?string $status,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
    ): Select {
        /** @var Select<PayrollPayment> $select */
        $select = $this->repository()->select();

        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }

        if ($status !== null) {
            $select->andWhere('status', $status);
        }

        if ($from !== null) {
            $select->andWhere('period_end', '>=', $from);
        }

        if ($to !== null) {
            $select->andWhere('period_start', '<=', $to);
        }

        return $select;
    }

    public function deleteAll(): void
    {
        /** @var PayrollPayment $payment */
        foreach ($this->repository()->findAll() as $payment) {
            $this->deleteEntity($payment);
        }
    }

    /**
     * Агрегаты начислений, пересекающих период: по сотруднику/валюте/дате
     * окончания периода. cancelled исключены; расчёт в SQL (без ORM-сущностей).
     *
     * @return list<PayrollPeriodAggregate>
     */
    public function aggregateOverlapping(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array
    {
        $sql = <<<'SQL'
            SELECT p.employee_id AS employee_id,
                   e.full_name AS employee_name,
                   e.position AS position,
                   p.currency AS currency,
                   p.period_end AS period_end,
                   COUNT(*)::int AS count,
                   SUM(CASE WHEN p.status = 'paid' THEN 1 ELSE 0 END)::int AS paid_count,
                   SUM(CASE WHEN p.status <> 'paid' THEN 1 ELSE 0 END)::int AS calculated_count,
                   SUM(p.gross_amount)::bigint AS gross,
                   SUM(p.ndfl)::bigint AS ndfl,
                   SUM(p.contributions)::bigint AS contributions,
                   SUM(p.net_amount)::bigint AS net,
                   SUM(COALESCE(p.deduction_amount, 0))::bigint AS deduction,
                   SUM(COALESCE(p.payable_amount, GREATEST(p.net_amount - COALESCE(p.deduction_amount, 0), 0)))::bigint AS payable
            FROM payroll_payments p
            JOIN employees e ON e.id = p.employee_id
            WHERE p.status <> 'cancelled'
              AND p.period_end >= :from
              AND p.period_start <= :to
            SQL;

        $params = [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
        ];

        if ($legalEntityFilter === []) {
            $sql .= ' AND FALSE';
        } elseif ($legalEntityFilter !== null) {
            $placeholders = [];
            foreach (array_values($legalEntityFilter) as $index => $legalEntityId) {
                $key = 'legalEntity' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $legalEntityId;
            }

            $sql .= ' AND e.legal_entity_id IN (' . implode(', ', $placeholders) . ')';
        }

        if ($departmentId !== null) {
            $sql .= ' AND e.department_id = :departmentId';
            $params['departmentId'] = $departmentId;
        }

        $sql .= ' GROUP BY p.employee_id, e.full_name, e.position, p.currency, p.period_end';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new PayrollPeriodAggregate(
                (int) $row['employee_id'],
                (string) $row['employee_name'],
                (string) $row['position'],
                (string) $row['currency'],
                (string) $row['period_end'],
                (int) $row['count'],
                (int) $row['paid_count'],
                (int) $row['calculated_count'],
                (int) $row['gross'],
                (int) $row['ndfl'],
                (int) $row['contributions'],
                (int) $row['net'],
                (int) $row['deduction'],
                (int) $row['payable'],
            );
        }

        return $result;
    }

    /**
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<array{currency: string, total: int}>
     */
    public function aggregateUnpaidNet(DateTimeImmutable $from, DateTimeImmutable $to, ?array $legalEntityFilter = null): array
    {
        $sql = <<<'SQL'
            SELECT p.currency AS currency,
                   SUM(p.net_amount)::bigint AS total
            FROM payroll_payments p
            JOIN employees e ON e.id = p.employee_id
            WHERE p.status = 'calculated'
              AND p.period_end >= :from
              AND p.period_start <= :to
            SQL;

        $params = [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
        ];

        if ($legalEntityFilter === []) {
            $sql .= ' AND FALSE';
        } elseif ($legalEntityFilter !== null) {
            $placeholders = [];
            foreach ($legalEntityFilter as $index => $legalEntityId) {
                $key = 'legalEntity' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $legalEntityId;
            }

            $sql .= ' AND e.legal_entity_id IN (' . implode(', ', $placeholders) . ')';
        }

        $sql .= ' GROUP BY p.currency';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'currency' => (string) $row['currency'],
                'total' => (int) $row['total'],
            ];
        }

        return $result;
    }

    public function findByEmployeeForUpdate(int $employeeId): array
    {
        /** @var list<PayrollPayment> $items */
        $items = \iterator_to_array(
            $this->repository()
                ->select()
                ->where('employee_id', $employeeId)
                ->orderBy('id', 'ASC')
                ->forUpdate()
                ->fetchAll(),
            false,
        );

        return $items;
    }
}
