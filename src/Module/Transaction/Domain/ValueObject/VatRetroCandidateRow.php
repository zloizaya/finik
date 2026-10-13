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

namespace App\Module\Transaction\Domain\ValueObject;

/**
 * Операция — кандидат на ретро-разбор НДС (этап N5.4).
 *
 * Плоская строка SQL с реквизитами контрагента и именем категории:
 * без гидратации сущностей. `date` — `Y-m-d`, `amount` — копейки (положительные),
 * `currentRate` — ставка НДС операции (null = не проставлена).
 */
final readonly class VatRetroCandidateRow
{
    public function __construct(
        public int $id,
        public string $type,
        public string $date,
        public int $amount,
        public string $currency,
        public ?string $description,
        public ?int $currentRate,
        public bool $currentIncluded,
        public ?int $counterpartyId,
        public ?string $counterpartyName,
        public ?string $counterpartyInn,
        public ?int $categoryId,
        public ?string $categoryName,
    ) {
    }
}
