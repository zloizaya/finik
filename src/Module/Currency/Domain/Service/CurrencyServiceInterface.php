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

namespace App\Module\Currency\Domain\Service;

use App\Module\Currency\Domain\Entity\CurrencyRate;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface CurrencyServiceInterface
{
    /**
     * Курс перевода `from` → `to` на дату (в минорных единицах `to` на 1 единицу `from`).
     *
     * Возвращает `null`, если валюты совпадают (конвертация не нужна) либо курса нет.
     * Если прямой пары нет, курс выводится через общую базовую валюту
     * (например, USD→RUB и EUR→RUB дают USD→EUR).
     */
    public function getRate(string $from, string $to, DateTimeImmutable $date): ?int;

    /**
     * Конвертирует сумму из минорных единиц `from` в минорные единицы `to`.
     *
     * @throws \App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException
     */
    public function convert(int $amount, string $from, string $to, DateTimeImmutable $date): int;

    /**
     * Список курсов (постраничный) с фильтрами по валюте, базовой валюте, дате и источнику.
     *
     * @return PaginatedResult<CurrencyRate>
     */
    public function listRates(
        PaginationParams $params,
        ?string $currency = null,
        ?string $baseCurrency = null,
        ?DateTimeImmutable $date = null,
        ?string $source = null,
    ): PaginatedResult;

    /**
     * Ручной курс: создать или обновить пару на дату (идемпотентно по паре+дата).
     */
    public function saveManualRate(
        string $currency,
        string $baseCurrency,
        int $rate,
        DateTimeImmutable $rateDate,
    ): CurrencyRate;

    public function findById(int $id): ?CurrencyRate;

    public function updateManualRate(int $id, int $rate, ?DateTimeImmutable $rateDate = null): CurrencyRate;

    public function deleteRate(int $id): void;

    /**
     * Импорт курсов ЦБ РФ на дату (по умолчанию — последний рабочий день ЦБ, т.е. запрошенная дата).
     *
     * @return array{date: string, baseCurrency: string, imported: int, skipped: int, source: string}
     */
    public function importCbrRates(DateTimeImmutable $date): array;
}
