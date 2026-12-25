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

use App\Module\Payroll\Domain\Entity\SickLeave;
use App\Module\Payroll\Domain\Repository\SickLeaveRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleSickLeaveRepository extends AbstractCycleRepository implements SickLeaveRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return SickLeave::class;
    }

    public function findById(int $id): ?SickLeave
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof SickLeave ? $entity : null;
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?string $cause = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        return $this->paginate($this->criteriaSelect($employeeId, $status, $cause, $from, $to), ['id' => 'ASC'], $params);
    }

    public function existsActiveCertificate(
        int $employeeId,
        string $certificateNumber,
        ?int $excludeId = null,
    ): bool {
        $select = $this->repository()
            ->select()
            ->where('employee_id', $employeeId)
            ->andWhere('certificate_number', $certificateNumber)
            ->andWhere('status', '!=', 'cancelled');
        if ($excludeId !== null) {
            $select->andWhere('id', '!=', $excludeId);
        }

        return $select->count() > 0;
    }

    public function findApprovedOverlapping(
        int $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $excludeId = null,
    ): array {
        $select = $this->repository()
            ->select()
            ->where('employee_id', $employeeId)
            ->andWhere('status', 'approved')
            ->andWhere('start_date', '<=', $to)
            ->andWhere('end_date', '>=', $from)
            ->orderBy('id', 'ASC');
        if ($excludeId !== null) {
            $select->andWhere('id', '!=', $excludeId);
        }

        /** @var list<SickLeave> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function save(SickLeave $sickLeave): void
    {
        $this->persist($sickLeave);
    }

    public function delete(SickLeave $sickLeave): void
    {
        $this->deleteEntity($sickLeave);
    }

    /**
     * @return Select<SickLeave>
     */
    private function criteriaSelect(
        ?int $employeeId,
        ?string $status,
        ?string $cause,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
    ): Select {
        /** @var Select<SickLeave> $select */
        $select = $this->repository()->select();

        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }
        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($cause !== null) {
            $select->andWhere('cause', $cause);
        }
        if ($from !== null) {
            $select->andWhere('end_date', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('start_date', '<=', $to);
        }

        return $select;
    }
}
