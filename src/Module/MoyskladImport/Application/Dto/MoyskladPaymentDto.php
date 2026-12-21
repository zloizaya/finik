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

use DateTimeImmutable;

final readonly class MoyskladPaymentDto
{
    public function __construct(
        public string $externalId,
        public int $amountKopecks,
        public string $currency,
        public ?int $exchangeRateKopecksPerUnit,
        public DateTimeImmutable $date,
        public ?string $description,
        public ?string $counterpartyExternalId,
        public ?string $organizationExternalId,
        public ?string $storeExternalId,
        public ?string $organizationName,
        public ?string $storeName,
        public ?int $vatRate,
        public bool $vatIncluded,
        public ?string $projectExternalId,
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
            'amountKopecks' => $this->amountKopecks,
            'currency' => $this->currency,
            'exchangeRateKopecksPerUnit' => $this->exchangeRateKopecksPerUnit,
            'date' => $this->date->format('Y-m-d'),
            'description' => $this->description,
            'counterpartyExternalId' => $this->counterpartyExternalId,
            'organizationExternalId' => $this->organizationExternalId,
            'storeExternalId' => $this->storeExternalId,
            'organizationName' => $this->organizationName,
            'storeName' => $this->storeName,
            'vatRate' => $this->vatRate,
            'vatIncluded' => $this->vatIncluded,
            'projectExternalId' => $this->projectExternalId,
        ];
    }
}
