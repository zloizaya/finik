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

final readonly class MoyskladLegalEntityDto
{
    public function __construct(
        public string $externalId,
        public string $name,
        public ?string $inn,
        public ?string $kpp,
        public ?string $ogrn,
        public string $currency,
        public string $hash,
    ) {
    }

    /**
     * @return array{name: string, inn: ?string, kpp: ?string, ogrn: ?string, currency: string}
     */
    public function createFields(): array
    {
        return [
            'name' => $this->name,
            'inn' => $this->inn,
            'kpp' => $this->kpp,
            'ogrn' => $this->ogrn,
            'currency' => $this->currency,
        ];
    }

    /**
     * @return array{name: string, inn: ?string, kpp: ?string, ogrn: ?string, currency: string}
     */
    public function updateFields(): array
    {
        return $this->createFields();
    }
}
