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

namespace App\Module\Vat\Domain\ValueObject;

/**
 * Сработавшее правило ретро-разбора НДС: какой источник дал ставку.
 *
 * `source` — один из VatRetroRules::SOURCE_*; `confidence` — доверие
 * к правилу (детерминированное, задано типом источника).
 */
final readonly class VatRetroMatch
{
    public function __construct(
        public string $source,
        public int $rate,
        public bool $included,
        public float $confidence,
        public string $reason,
    ) {
    }
}
