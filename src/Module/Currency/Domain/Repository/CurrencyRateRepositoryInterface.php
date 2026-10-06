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

namespace App\Module\Currency\Domain\Repository;

use App\Module\Currency\Domain\Entity\CurrencyRate;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface CurrencyRateRepositoryInterface
{
    public function findById(int $id): ?CurrencyRate;

    /**
     * Курс точной пары на дату (для идемпотентного upsert).
     */
    public function findByPairAndDate(
        string $currency,
        string $baseCurrency,
        DateTimeImmutable $rateDate,
    ): ?CurrencyRate;

    /**
     * Последний курс пары на дату `onOrBefore` (включительно).
     */
    public function findLatest(
        string $currency,
        string $baseCurrency,
        DateTimeImmutable $onOrBefore,
    ): ?CurrencyRate;

    /**
     * Базовые валюты, для которых есть курс котируемой валюты не позже `onOrBefore`.
     *
     * @return list<string>
     */
    public function findBaseCurrencies(string $currency, DateTimeImmutable $onOrBefore): array;

    /**
     * Все курсы, касающиеся базовой валюты (currency=base OR base_currency=base),
     * с датой не позже onOrBefore: загружается одним запросом для in-memory
     * «прогревания» курсов отчётов без запросов к БД на каждый день.
     *
     * @return list<CurrencyRate>
     */
    public function findPreloadRows(string $baseCurrency, DateTimeImmutable $onOrBefore): array;

    /**
     * Страница курсов с фильтрами (все опциональны), стабильный порядок.
     *
     * @return PaginatedResult<CurrencyRate>
     */
    public function findPage(
        PaginationParams $params,
        ?string $currency = null,
        ?string $baseCurrency = null,
        ?DateTimeImmutable $date = null,
        ?string $source = null,
    ): PaginatedResult;

    public function save(CurrencyRate $rate): void;

    public function delete(CurrencyRate $rate): void;

    /** Удаляет все курсы (технические/производные данные). */
    public function deleteAll(): void;
}
