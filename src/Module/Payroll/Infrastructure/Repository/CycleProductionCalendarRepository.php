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

use App\Module\Payroll\Domain\Entity\ProductionCalendarBaseDay;
use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Repository\ProductionCalendarRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select\Repository as SelectRepository;

use function iterator_to_array;
use function sprintf;

final class CycleProductionCalendarRepository extends AbstractCycleRepository implements ProductionCalendarRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return ProductionCalendarDay::class;
    }

    public function findByYear(int $year): array
    {
        /** @var list<ProductionCalendarDay> $days */
        $days = iterator_to_array(
            $this->repository()
                ->select()
                ->where('date', '>=', sprintf('%04d-01-01', $year))
                ->andWhere('date', '<=', sprintf('%04d-12-31', $year))
                ->orderBy('date', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $days;
    }

    public function replaceYear(int $year, array $days): void
    {
        foreach ($this->findByYear($year) as $existing) {
            $this->deleteEntity($existing);
        }

        $this->persistAll($days);
    }

    public function findBaseByYear(int $year): array
    {
        /** @var SelectRepository $repository */
        $repository = $this->repositoryFor(ProductionCalendarBaseDay::class);
        /** @var list<ProductionCalendarBaseDay> $days */
        $days = iterator_to_array(
            $repository
                ->select()
                ->where('date', '>=', sprintf('%04d-01-01', $year))
                ->andWhere('date', '<=', sprintf('%04d-12-31', $year))
                ->orderBy('date', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $days;
    }

    public function saveDays(array $days): void
    {
        $this->persistAll($days);
    }
}
