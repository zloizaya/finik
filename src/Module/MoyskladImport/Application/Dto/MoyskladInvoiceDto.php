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

final readonly class MoyskladInvoiceDto
{
    public function __construct(
        public string $externalId,
        public string $number,
        public string $kind,
        public ?string $counterpartyExternalId,
        public ?string $organizationExternalId,
        public ?string $contractExternalId,
        public DateTimeImmutable $issuedAt,
        public ?DateTimeImmutable $dueAt,
        public int $amountKopecks,
        public string $currency,
        public ?int $exchangeRateKopecksPerUnit,
        public ?string $description,
        public string $hash,
    ) {
    }

    /** @return array<string, mixed> */
    public function hashPayload(): array
    {
        return [
            'externalId' => $this->externalId,
            'number' => $this->number,
            'kind' => $this->kind,
            'counterpartyExternalId' => $this->counterpartyExternalId,
            'organizationExternalId' => $this->organizationExternalId,
            'contractExternalId' => $this->contractExternalId,
            'issuedAt' => $this->issuedAt->format('Y-m-d'),
            'dueAt' => $this->dueAt?->format('Y-m-d'),
            'amountKopecks' => $this->amountKopecks,
            'currency' => $this->currency,
            'exchangeRateKopecksPerUnit' => $this->exchangeRateKopecksPerUnit,
            'description' => $this->description,
        ];
    }
}
