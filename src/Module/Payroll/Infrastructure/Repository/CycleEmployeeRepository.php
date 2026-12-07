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

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select\QueryBuilder;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;
use function strpos;
use function strtolower;

final class CycleEmployeeRepository extends AbstractCycleRepository implements EmployeeRepositoryInterface
{
    /** @var array<string, string> */
    private const SORT_COLUMNS = [
        'fullName' => 'full_name',
        'hireDate' => 'hire_date',
        'salary' => 'salary',
        'paymentDay' => 'payment_day',
        'status' => 'status',
        'createdAt' => 'created_at',
    ];

    protected function entityClass(): string
    {
        return Employee::class;
    }

    public function findById(int $id): ?Employee
    {
        $employee = $this->repository()->findByPK($id);

        return $employee instanceof Employee ? $employee : null;
    }

    public function findByUserId(int $userId): ?Employee
    {
        $employee = $this->repository()->findOne(['userId' => $userId]);

        return $employee instanceof Employee ? $employee : null;
    }

    public function findAll(?string $status = null, ?string $search = null, ?int $departmentId = null): array
    {
        $select = $this->criteriaSelect($status, $search, null, $departmentId);
        $select->orderBy('id', 'ASC');

        /** @var list<Employee> $employees */
        $employees = iterator_to_array($select->fetchAll(), false);

        return $employees;
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?string $search = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
        ?string $sort = null,
        string $order = 'asc',
    ): PaginatedResult {
        $column = $sort !== null ? (self::SORT_COLUMNS[$sort] ?? 'id') : 'id';
        $direction = strtoupper($order) === 'DESC' ? 'DESC' : 'ASC';
        $orderBy = $column === 'id' ? ['id' => $direction] : [$column => $direction, 'id' => 'ASC'];

        return $this->paginate(
            $this->criteriaSelect($status, $search, $legalEntityFilter, $departmentId),
            $orderBy,
            $params,
        );
    }

    public function findWorkingDuring(DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd): array
    {
        $select = $this->repository()->select();
        // Уволенные сотрудники исключаются через бизнес-логику Employee::worksDuring,
        // но для выборки можно сократить объём: не брать terminated с termination_date < periodStart
        $select->orderBy('id', 'ASC');

        /** @var list<Employee> $employees */
        $employees = iterator_to_array($select->fetchAll(), false);

        $result = [];
        foreach ($employees as $employee) {
            if ($employee->worksDuring($periodStart, $periodEnd)) {
                $result[] = $employee;
            }
        }

        return $result;
    }

    public function save(Employee $employee): void
    {
        $this->persist($employee);
    }

    public function delete(Employee $employee): void
    {
        $this->deleteEntity($employee);
    }

    /**
     * @return Select<Employee>
     */
    private function criteriaSelect(?string $status, ?string $search, ?array $legalEntityFilter = null, ?int $departmentId = null): Select
    {
        /** @var Select<Employee> $select */
        $select = $this->repository()->select();

        if ($status !== null) {
            $select->andWhere('status', $status);
        }

        if ($legalEntityFilter !== null) {
            $select->andWhere('legal_entity_id', 'IN', $legalEntityFilter);
        }

        if ($departmentId !== null) {
            $select->andWhere('department_id', $departmentId);
        }

        if ($search !== null && $search !== '') {
            $select->andWhere(
                static function (QueryBuilder $q) use ($search): void {
                    $q->where('full_name', 'ILIKE', '%' . $search . '%')
                        ->orWhere('position', 'ILIKE', '%' . $search . '%');
                },
            );
        }

        return $select;
    }

    public function deleteAll(): void
    {
        /** @var Employee $employee */
        foreach ($this->repository()->findAll() as $employee) {
            $this->deleteEntity($employee);
        }
    }
}
