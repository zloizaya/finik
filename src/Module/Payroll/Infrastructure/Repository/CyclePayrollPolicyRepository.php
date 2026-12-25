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

use App\Module\Payroll\Domain\Entity\PayrollPolicy;
use App\Module\Payroll\Domain\Repository\PayrollPolicyRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use DateTimeImmutable;

use function iterator_to_array;

final class CyclePayrollPolicyRepository extends AbstractCycleRepository implements PayrollPolicyRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return PayrollPolicy::class;
    }

    public function findById(int $id): ?PayrollPolicy
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof PayrollPolicy ? $entity : null;
    }

    public function findAll(): array
    {
        /** @var list<PayrollPolicy> $policies */
        $policies = iterator_to_array(
            $this->repository()->select()->orderBy('id', 'ASC')->fetchAll(),
            false,
        );

        return $policies;
    }

    public function findByEffectiveFrom(DateTimeImmutable $effectiveFrom): ?PayrollPolicy
    {
        $entity = $this->repository()
            ->select()
            ->where('effective_from', $effectiveFrom->format('Y-m-d'))
            ->fetchOne();

        return $entity instanceof PayrollPolicy ? $entity : null;
    }

    public function findEffectiveForDate(DateTimeImmutable $date): ?PayrollPolicy
    {
        $entity = $this->repository()
            ->select()
            ->where('status', 'active')
            ->andWhere('effective_from', '<=', $date->format('Y-m-d'))
            ->orderBy('effective_from', 'DESC')
            ->orderBy('id', 'DESC')
            ->fetchOne();

        return $entity instanceof PayrollPolicy ? $entity : null;
    }

    public function save(PayrollPolicy $policy): void
    {
        $this->persist($policy);
    }
}
