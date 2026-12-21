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

final readonly class MoyskladContractDto
{
    public function __construct(
        public string $externalId,
        public string $number,
        public ?string $counterpartyExternalId,
        public DateTimeImmutable $signedAt,
        public DateTimeImmutable $validFrom,
        public ?DateTimeImmutable $validTo,
        public ?int $amount,
        public string $currency,
        public string $subject,
        public ?string $description,
        public string $hash,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function updateFields(int $counterpartyId): array
    {
        return [
            'number' => $this->number,
            'counterpartyId' => $counterpartyId,
            'signedAt' => $this->signedAt,
            'validFrom' => $this->validFrom,
            'validTo' => $this->validTo,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'subject' => $this->subject,
            'description' => $this->description,
        ];
    }
}
