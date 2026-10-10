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

namespace App\Module\Report\Domain\ValueObject;

/**
 * Событие-виновник кассового разрыва (день firstNegativeDate).
 */
final readonly class ForecastCulprit
{
    /**
     * @param int $amount Знаковая сумма в копейках: приход +, расход −
     */
    public function __construct(
        public string $date,
        public string $source,
        public string $entityType,
        public int $entityId,
        public int $amount,
    ) {
    }

    /**
     * @return array{date: string, source: string, entityType: string, entityId: int, amount: int}
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            'source' => $this->source,
            'entityType' => $this->entityType,
            'entityId' => $this->entityId,
            'amount' => $this->amount,
        ];
    }
}
