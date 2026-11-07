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

namespace App\Module\Report\Application\Service;

use App\Shared\Domain\Money\Rounding;

/**
 * Чистый расчёт дашборда собственника («Сколько я могу вывести»).
 *
 * Принимает только готовые числа в базовой валюте (БД и конвертация —
 * в {@see OwnerDashboardService}), возвращает итоговый массив ответа.
 * Деньги считаются в целых копейках; доля безопасных выплат хранится в
 * пермиллях (500 = 0.5), чтобы не умножать суммы на float.
 */
final readonly class OwnerDashboardCalculator
{
    /**
     * Идентификатор методологии ответа: свободный кэш = остатки − резервы,
     * дивиденды = min(прибыль с начала года − выплачено, кэш × доля).
     * Расшифровка — в API.md §40 и docs/owner-dashboard.md.
     */
    public const METHODOLOGY = 'free_cash_reserves';

    /** Делитель пермиллей (1000‰ = 1.0). */
    private const PERMILLE = 1000;

    /**
     * @param int $cashTotal остатки всех кошельков в базовой валюте
     * @param list<array{walletId: int, name: string, currency: string, balance: int, balanceBase: int, rate: int|null}> $byWallet
     * @param array{vat: int, payroll: int, payrollPayable: int, scheduled: int, approvals: int, payables: int} $reserved
     * @param int $expenseThreeMonths расходы P&L за 3 календарных месяца (базовая валюта)
     * @param array{periodStart: string, periodEnd: string, profit: int, ytdProfit: int} $profit прибыль P&L (без добавления дивидендов)
     * @param array{paidThreeMonths: int, paidYtd: int, declaredOpen: int, safeRatioPermille: int} $dividends
     * @param list<array<string, mixed>> $warnings
     * @param int $fundsAllocated средства, закреплённые за фондами (базовая валюта)
     *
     * @return array{
     *     asOf: string,
     *     baseCurrency: string,
     *     methodology: string,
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
     *     warnings: list<array<string, mixed>>
     * }
     */
    public function calculate(
        string $asOf,
        string $baseCurrency,
        int $cashTotal,
        array $byWallet,
        array $reserved,
        int $expenseThreeMonths,
        array $profit,
        array $dividends,
        array $warnings,
        int $fundsAllocated = 0,
    ): array {
        $totalReserved = $reserved['vat']
            + $reserved['payroll']
            + $reserved['payrollPayable']
            + $reserved['scheduled']
            + $reserved['approvals']
            + $reserved['payables'];
        $freeCash = $cashTotal - $totalReserved;

        // Выплаты собственника — не расход предпринятия: в P&L их нет,
        // поэтому добавляем их обратно к прибыли (net = P&L + дивиденды).
        $netProfit = $profit['profit'] + $dividends['paidThreeMonths'];
        $ytdNetProfit = $profit['ytdProfit'] + $dividends['paidYtd'];

        // Запас прочности: сколько месяцев «жизни» при текущем темпе расходов.
        $safetyMonths = $expenseThreeMonths > 0
            ? Rounding::halfUp($freeCash * 3, $expenseThreeMonths)
            : null;

        // Потенциал к выплате: не больше прибыли с начала года за вычетом
        // уже выплаченного и не больше доли свободного кэша (safeRatio).
        $cashShare = Rounding::halfUp($freeCash * $dividends['safeRatioPermille'], self::PERMILLE);
        $potential = max(0, min($ytdNetProfit - $dividends['paidYtd'], $cashShare));

        return [
            'asOf' => $asOf,
            'baseCurrency' => $baseCurrency,
            'methodology' => self::METHODOLOGY,
            'cash' => [
                'total' => $cashTotal,
                'byWallet' => $byWallet,
                // Резерв лежит внутри cash — по структуре TZ (§P4 API).
                'reserved' => [
                    'vat' => $reserved['vat'],
                    'payroll' => $reserved['payroll'],
                    'payrollPayable' => $reserved['payrollPayable'],
                    'scheduled' => $reserved['scheduled'],
                    'approvals' => $reserved['approvals'],
                    'payables' => $reserved['payables'],
                    'totalReserved' => $totalReserved,
                ],
            ],
            'freeCash' => $freeCash,
            'fundsAllocated' => $fundsAllocated,
            'freeCashAfterFunds' => $freeCash - $fundsAllocated,
            'profit' => [
                'periodStart' => $profit['periodStart'],
                'periodEnd' => $profit['periodEnd'],
                'netProfit' => $netProfit,
                'ytdNetProfit' => $ytdNetProfit,
            ],
            'dividends' => [
                'declared' => $dividends['paidYtd'] + $dividends['declaredOpen'],
                'paid' => $dividends['paidYtd'],
                'potential' => $potential,
                'safeRatio' => $dividends['safeRatioPermille'] / self::PERMILLE,
            ],
            'safetyMonths' => $safetyMonths,
            'warnings' => $warnings,
        ];
    }
}
