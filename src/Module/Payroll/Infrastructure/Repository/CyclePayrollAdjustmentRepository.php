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

use App\Module\Payroll\Domain\Entity\PayrollAdjustment;
use App\Module\Payroll\Domain\Repository\PayrollAdjustmentRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

final class CyclePayrollAdjustmentRepository extends AbstractCycleRepository implements PayrollAdjustmentRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return PayrollAdjustment::class;
    }

    public function findById(int $id): ?PayrollAdjustment
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof PayrollAdjustment ? $entity : null;
    }

    public function findForEmployeeAndPeriod(int $employeeId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<PayrollAdjustment> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('employee_id', $employeeId)
                ->andWhere('period', '>=', $from->format('Y-m-d'))
                ->andWhere('period', '<=', $to->format('Y-m-d'))
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $kind = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        $select = $this->criteriaSelect($employeeId, $kind, $from, $to);

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    /**
     * @return Select<PayrollAdjustment>
     */
    private function criteriaSelect(
        ?int $employeeId,
        ?string $kind,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
    ): Select {
        /** @var Select<PayrollAdjustment> $select */
        $select = $this->repository()->select();

        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }
        if ($kind !== null) {
            $select->andWhere('kind', $kind);
        }
        if ($from !== null) {
            $select->andWhere('period', '>=', $from->format('Y-m-d'));
        }
        if ($to !== null) {
            $select->andWhere('period', '<=', $to->format('Y-m-d'));
        }

        return $select;
    }

    public function save(PayrollAdjustment $adjustment): void
    {
        $this->persist($adjustment);
    }

    public function delete(PayrollAdjustment $adjustment): void
    {
        $this->deleteEntity($adjustment);
    }
}
