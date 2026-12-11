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

namespace App\Module\Bizon365\Domain\ValueObject;

final readonly class WebinarReportSummary
{
    public function __construct(
        public int $viewersCount = 0,
        public int $finishedCount = 0,
        public int $totalViewDurationSeconds = 0,
    ) {
    }

    /** @return array{viewersCount: int, finishedCount: int, totalViewDurationSeconds: int} */
    public function toArray(): array
    {
        return [
            'viewersCount' => $this->viewersCount,
            'finishedCount' => $this->finishedCount,
            'totalViewDurationSeconds' => $this->totalViewDurationSeconds,
        ];
    }
}
