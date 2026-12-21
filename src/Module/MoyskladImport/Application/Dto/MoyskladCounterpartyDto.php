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

namespace App\Module\MoyskladImport\Application\Dto;

final readonly class MoyskladCounterpartyDto
{
    public function __construct(
        public string $externalId,
        public string $name,
        public ?string $inn,
        public ?string $kpp,
        public ?string $ogrn,
        public ?string $legalAddress,
        public ?string $actualAddress,
        public ?string $directorName,
        public string $status,
        public ?string $okved,
        public bool $isCustomer,
        public bool $isSupplier,
        public ?string $email,
        public ?string $phone,
        public string $hash,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function hashPayload(): array
    {
        return [
            'externalId' => $this->externalId,
            'name' => $this->name,
            'inn' => $this->inn,
            'kpp' => $this->kpp,
            'ogrn' => $this->ogrn,
            'legalAddress' => $this->legalAddress,
            'actualAddress' => $this->actualAddress,
            'directorName' => $this->directorName,
            'status' => $this->status,
            'okved' => $this->okved,
            'isCustomer' => $this->isCustomer,
            'isSupplier' => $this->isSupplier,
            'email' => $this->email,
            'phone' => $this->phone,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toUpdateFields(): array
    {
        return $this->hashPayload();
    }
}
