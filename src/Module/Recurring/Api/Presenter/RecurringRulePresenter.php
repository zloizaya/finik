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

namespace App\Module\Recurring\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Recurring\Domain\Entity\RecurringRule;

/**
 * @implements PresenterInterface<RecurringRule>
 */
final readonly class RecurringRulePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof RecurringRule) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'frequency' => $value->getFrequency(),
            'interval' => $value->getInterval(),
            'dayOfWeek' => $value->getDayOfWeek(),
            'dayOfMonth' => $value->getDayOfMonth(),
            'startDate' => $value->getStartDate()->format('Y-m-d'),
            'endDate' => $value->getEndDate()?->format('Y-m-d'),
            'nextRunAt' => $value->getNextRunAt()->format('Y-m-d'),
            'template' => $value->getTemplate()->toArray(),
            'autoCreate' => $value->isAutoCreate(),
            'isActive' => $value->isActive(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}