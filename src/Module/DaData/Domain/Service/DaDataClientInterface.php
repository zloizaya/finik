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

namespace App\Module\DaData\Domain\Service;

use App\Module\DaData\Domain\ValueObject\CleanAddress;
use App\Module\DaData\Domain\ValueObject\CleanEmail;
use App\Module\DaData\Domain\ValueObject\CleanName;
use App\Module\DaData\Domain\ValueObject\CleanPhone;
use App\Module\DaData\Domain\ValueObject\PartySuggestion;

interface DaDataClientInterface
{
    /**
     * @return list<PartySuggestion>
     */
    public function suggestParty(string $query, int $count = 5): array;

    public function findPartyByInn(string $inn): ?PartySuggestion;

    public function findPartyById(string $id): ?PartySuggestion;

    public function cleanAddress(string $value): CleanAddress;

    public function cleanName(string $value): CleanName;

    public function cleanPhone(string $value): CleanPhone;

    public function cleanEmail(string $value): CleanEmail;
}
