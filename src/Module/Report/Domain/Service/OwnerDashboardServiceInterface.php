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

namespace App\Module\Report\Domain\Service;

use DateTimeImmutable;

/**
 * Дашборд собственника («Сколько я могу вывести»).
 *
 * Методология закреплена в ответе полем `methodology`
 * (см. API.md §40 и docs/owner-dashboard.md).
 */
interface OwnerDashboardServiceInterface
{
    /**
     * Свободный кэш, прибыль, дивидендный потенциал и запас прочности
     * на дату `asOf` (по умолчанию — сегодня, UTC).
     *
     * Резервы (обязательства в горизонте 30 дней): НДС к уплате за
     * текущий квартал, НДФЛ/взносы ФОТ за текущий месяц, невыплаченный
     * net ФОТ, плановые платежи, согласованные заявки на оплату и
     * кредиторка по счетам со сроком <= +30 дней.
     *
     * @param string|null $baseCurrency базовая валюта (ISO 4217); null/пусто — настройка `currency.default`
     * @param list<int>|null $legalEntityFilter области юрлиц (null — все доступные)
     *
     * @return array{
     *     asOf: string,
     *     baseCurrency: string,
     *     cash: array{
     *         total: int,
     *         byWallet: list<array{walletId: int, name: string, currency: string, balance: int, balanceBase: int, rate: int|null}>,
     *         reserved: array{vat: int, payroll: int, payrollPayable: int, scheduled: int, approvals: int, payables: int, totalReserved: int}
     *     },
     *     freeCash: int,
     *     fundsAllocated: int,
     *     freeCashAfterFunds: int,
     *     profit: array{periodStart: string, periodEnd: string, netProfit: int, ytdNetProfit: int},
     *     dividends: array{declared: int, paid: int, potential: int, safeRatio: float},
     *     safetyMonths: int|null,
     *     warnings: list<array<string, mixed>>,
     *     methodology: string
     * }
     */
    public function dashboard(
        DateTimeImmutable $asOf,
        ?string $baseCurrency = null,
        ?array $legalEntityFilter = null,
    ): array;
}
