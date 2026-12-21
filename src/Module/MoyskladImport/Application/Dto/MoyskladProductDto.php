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

final readonly class MoyskladProductDto
{
    public function __construct(
        public string $externalId,
        public string $sku,
        public string $name,
        public string $unit,
        public int $costPrice,
        public int $salePrice,
        public ?int $vatRate,
        public bool $isActive,
        public string $hash,
    ) {
    }

    /**
     * @return array{sku: string, name: string, unit: string, costPrice: int, salePrice: int, vatRate: ?int}
     */
    public function createFields(): array
    {
        return [
            'sku' => $this->sku,
            'name' => $this->name,
            'unit' => $this->unit,
            'costPrice' => $this->costPrice,
            'salePrice' => $this->salePrice,
            'vatRate' => $this->vatRate,
        ];
    }

    /**
     * @return array{sku: string, name: string, unit: string, costPrice: int, salePrice: int, vatRate: ?int, isActive: bool}
     */
    public function updateFields(): array
    {
        return $this->createFields() + ['isActive' => $this->isActive];
    }
}
