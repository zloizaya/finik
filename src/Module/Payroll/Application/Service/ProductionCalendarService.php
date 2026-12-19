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

namespace App\Module\Payroll\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Repository\ProductionCalendarRepositoryInterface;
use App\Module\Payroll\Domain\Service\ProductionCalendarServiceInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function count;
use function sprintf;

final readonly class ProductionCalendarService implements ProductionCalendarServiceInterface
{
    private const ENTITY_TYPE = 'payroll_calendar';

    public function __construct(
        private ProductionCalendarRepositoryInterface $calendar,
        private AuditServiceInterface $audit,
    ) {
    }

    public function findYear(int $year): array
    {
        return $this->calendar->findByYear($year);
    }

    public function replaceYear(int $year, array $days): array
    {
        $entities = [];
        $seen = [];

        foreach ($days as $index => $item) {
            $date = $item['date']->setTime(0, 0, 0);
            if ((int) $date->format('Y') !== $year) {
                throw new InvalidArgumentException(sprintf(
                    'days[%d].date must belong to year %d.',
                    $index,
                    $year,
                ));
            }
            $key = $date->format('Y-m-d');
            if (isset($seen[$key])) {
                throw new InvalidArgumentException(sprintf('Duplicate calendar date %s.', $key));
            }
            $seen[$key] = true;

            $entities[] = new ProductionCalendarDay($date, $item['isWorking'], $item['note']);
        }

        $this->calendar->replaceYear($year, $entities);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $year,
            AuditAction::Update,
            null,
            ['year' => $year, 'days' => count($entities)],
        );

        return $this->calendar->findByYear($year);
    }
}
