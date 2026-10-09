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

namespace App\Module\Categorization\Domain\Service;

use App\Module\Categorization\Domain\ValueObject\ApplyResult;
use App\Module\Categorization\Domain\ValueObject\DryRunResult;

interface AutoCategorizationServiceInterface
{
    /**
     * @param list<int> $transactionIds
     */
    public function dryRun(array $transactionIds): DryRunResult;

    /**
     * @param list<int> $transactionIds
     */
    public function apply(array $transactionIds): ApplyResult;
}
