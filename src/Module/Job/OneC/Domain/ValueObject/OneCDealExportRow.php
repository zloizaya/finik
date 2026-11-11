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

namespace App\Module\Job\OneC\Domain\ValueObject;

/**
 * Готовая к выгрузке строка сделки для CommerceML 3.1.
 *
 * Сумма — в минорных единицах валюты сделки, как в остальном учёте.
 */
final readonly class OneCDealExportRow
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        public string $id,
        public string $number,
        public string $date,
        public string $title,
        public int $amount,
        public string $currency,
        public ?string $stage,
        public string $status,
        public ?string $counterparty,
        public ?string $responsible,
        public ?string $contract,
        public ?string $project,
        public ?string $type,
        public array $tags,
        public ?string $closedAt,
    ) {}
}
