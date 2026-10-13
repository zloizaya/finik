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

namespace App\Module\Vat\Domain\Service;

use App\Module\Vat\Domain\ValueObject\VatRetroApplyResult;
use App\Module\Vat\Domain\ValueObject\VatRetroReport;
use DateTimeImmutable;

/**
 * Ретро-разбор НДС по старым операциям (этап N5.4).
 *
 * `analyze` — обязательный dry-run: правила (приоритет из настройки
 * `vat.retro_rules`: контрагент → категория → описание → кратность суммы)
 * предлагают ставку, ничего не меняя. `apply` — применяет изменения
 * только к явно выбранным операциям, пересчитывая правила заново.
 */
interface VatRetroServiceInterface
{
    /** Период по умолчанию (дней) для консольного/HTTP-вызова без дат. */
    public const DEFAULT_PERIOD_DAYS = 365;

    /** Максимальный период анализа (дней). */
    public const MAX_PERIOD_DAYS = 1825;

    /** Максимум строк в одном dry-run (период длиннее — обрезается, truncated). */
    public const ANALYZE_LIMIT = 1000;

    /** Максимум операций в одном `apply`. */
    public const APPLY_LIMIT = 500;

    /**
     * Dry-run: предложения по ставке НДС для операций периода.
     *
     * @throws \InvalidArgumentException from > to или период > MAX_PERIOD_DAYS
     */
    public function analyze(DateTimeImmutable $from, DateTimeImmutable $to): VatRetroReport;

    /**
     * Применить предложения к выбранным операциям (правила пересчитываются
     * на месте — клиент присылает только id).
     *
     * @param list<int> $transactionIds
     *
     * @throws \InvalidArgumentException Слишком много id (> APPLY_LIMIT)
     */
    public function apply(array $transactionIds): VatRetroApplyResult;
}
