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
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

final class CyclePayrollPaymentRepository extends AbstractCycleRepository implements PayrollPaymentRepositoryInterface
{
    protected function entityClass(): string
    {
        return PayrollPayment::class;
    }

    public function findById(int $id): ?PayrollPayment
    {
        $payment = $this->repository()->findByPK($id);

        return $payment instanceof PayrollPayment ? $payment : null;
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
    ): PaginatedResult {
        return $this->paginate(
            $this->criteriaSelect($employeeId, $status, $from, $to),
            ['id' => 'ASC'],
            $params,
        );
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
}
