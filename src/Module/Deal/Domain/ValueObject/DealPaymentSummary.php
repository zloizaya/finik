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

namespace App\Module\Deal\Domain\ValueObject;

/**
 * Итоги по платежам сделки в валюте сделки.
 *
 * `paid`/`remaining`/`progressPercent` равны null, если хотя бы для одного
 * завершённого платежа нет курса на дату платежа. В этом случае
 * `missingRates` содержит валюты, для которых курс не найден.
 */
final readonly class DealPaymentSummary
{
    /**
     * @param list<string> $missingRates
     */
    public function __construct(
        public string $currency,
        public int $total,
        public ?int $paid,
        public ?int $remaining,
        public int $overpaid,
        public ?float $progressPercent,
        public int $paymentsCount,
        public array $missingRates,
    ) {
    }
}
