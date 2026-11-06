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

namespace App\Module\DaData\Domain\ValueObject;

use App\Module\DaData\Domain\Enum\PartyStatus;

final readonly class PartySuggestion
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public string $name,
        public ?string $inn,
        public ?string $kpp,
        public ?string $ogrn,
        public PartyStatus $status,
        public ?string $okved,
        public ?string $legalAddress,
        public ?string $actualAddress,
        public ?string $directorName,
        public array $raw = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'inn' => $this->inn,
            'kpp' => $this->kpp,
            'ogrn' => $this->ogrn,
            'status' => $this->status->value,
            'okved' => $this->okved,
            'legalAddress' => $this->legalAddress,
            'actualAddress' => $this->actualAddress,
            'directorName' => $this->directorName,
        ];
    }
}
