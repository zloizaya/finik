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

use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Fund\Domain\Service\FundServiceInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestRepositoryInterface;
use App\Module\PaymentSchedule\Domain\Repository\ScheduledPaymentRepositoryInterface;
use App\Module\Report\Domain\Service\OwnerDashboardServiceInterface;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use App\Module\Report\Domain\ValueObject\ReportWarningCollector;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Дашборд собственника: собирает кэш, резервы, P&L и дивиденды по
 * существующим отчётам/агрегатам и отдаёт чистому
 * {@see OwnerDashboardCalculator}.
 *
 * Все конвертации — через локальный {@see ReportRateResolver} и свой
 * {@see ReportWarningCollector} (воркер FrankenPHP живёт между запросами —
 * кэш курсов нельзя держать в свойстве сервиса).
 */
final readonly class OwnerDashboardService implements OwnerDashboardServiceInterface
{
    private const HORIZON_DAYS = 30;
    /** Делитель пермиллей; доля дивидендов хранится целым (500 = 0.5). */
    private const PERMILLE = 1000;
    private const MIN_RATIO_PERMILLE = 1;
    private const MAX_RATIO_PERMILLE = 1000;
    private const MINOR_UNITS = 100;

    public function __construct(
        private ReportServiceInterface $reportService,
        private WalletRepositoryInterface $walletRepository,
        private TransactionRepositoryInterface $transactionRepository,
        private InvoiceRepositoryInterface $invoiceRepository,
        private PayrollPaymentRepositoryInterface $payrollPaymentRepository,
        private ScheduledPaymentRepositoryInterface $scheduledPaymentRepository,
        private PaymentRequestRepositoryInterface $paymentRequestRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private SettingsServiceInterface $settingsService,
        private CurrencyServiceInterface $currencyService,
        private CurrencyRateRepositoryInterface $currencyRateRepository,
        private OwnerDashboardCalculator $calculator,
        private FundServiceInterface $fundService,
    ) {
    }

    public function dashboard(
        DateTimeImmutable $asOf,
        ?string $baseCurrency = null,
        ?array $legalEntityFilter = null,
    ): array {
        $base = $baseCurrency === null || $baseCurrency === ''
            ? $this->settingsService->getDefaultCurrency()
            : strtoupper($baseCurrency);

        $ownWarnings = new ReportWarningCollector();
        $rateResolver = new ReportRateResolver($this->currencyService, $this->currencyRateRepository, $base, $asOf);
        $fundBalances = $this->fundService->getBalances($asOf, $base, $legalEntityFilter);

        // Окна: с начала года, 3 календарных месяца (для расхода и P&L),
        // текущий месяц (ФОТ), квартал (НДС), горизонт 30 дней (обязательства).
        $tz = new DateTimeZone('UTC');
        $ytdFrom = new DateTimeImmutable($asOf->format('Y') . '-01-01', $tz);
        $threeFrom = $this->firstOfMonthMinus($asOf, 2, $tz);
        $monthFrom = new DateTimeImmutable($asOf->format('Y') . '-' . $asOf->format('m') . '-01', $tz);
        $monthEnd = $this->lastDayOfNextMonth($asOf, $tz);
        $horizon = $asOf->modify('+' . self::HORIZON_DAYS . ' days');
        [$quarterFrom, $quarterTo] = $this->quarterOf($asOf, $tz);

        // --- Кэш: остатки кошельков на дату (как в balanceSheet, без ОС) ---
        /** @var list<Wallet> $wallets */
        $wallets = $this->walletRepository->findAll();
        $legalByWallet = [];
        foreach ($wallets as $wallet) {
            /** @var int $walletId */
            $walletId = $wallet->getId();
            $legalByWallet[$walletId] = $wallet->getLegalEntityId();
        }
        if ($legalEntityFilter !== null) {
            $wallets = array_values(array_filter(
                $wallets,
                static fn (Wallet $w): bool => in_array($w->getLegalEntityId(), $legalEntityFilter, true),
            ));
        }
        $balances = $this->transactionRepository->sumSignedByWalletsUpTo($asOf, null, null, $legalEntityFilter);
        $byWallet = [];
        $cashTotal = 0;
        foreach ($wallets as $wallet) {
            /** @var int $walletId */
            $walletId = $wallet->getId();
            $currency = $wallet->getCurrency();
            $balance = $balances[$walletId] ?? 0;
            $inBase = $this->toBase($balance, $currency, $base, $asOf, $rateResolver, $ownWarnings);
            $cashTotal += $inBase;
            $byWallet[] = [
                'walletId' => $walletId,
                'name' => $wallet->getName(),
                'currency' => $currency,
                'balance' => $balance,
                'balanceBase' => $inBase,
                'rate' => $this->rateFor($currency, $base, $asOf, $rateResolver),
            ];
        }

        // --- P&L: 3 месяца (окно с запасом прочности) и с начала года ---
        $ytd = $this->reportService->incomeStatement($ytdFrom, $asOf, $base, null, $legalEntityFilter, null, 'cash');
        $three = $this->reportService->incomeStatement($threeFrom, $asOf, $base, null, $legalEntityFilter, null, 'cash');

        // --- Резерв: НДС к уплате за квартал, содержащий asOf (в RUB) ---
        $vat = $this->reportService->vatReport($quarterFrom, $quarterTo, $legalEntityFilter, null, 'accrual');
        $vatPayable = $vat['payableVat'];
        $reservedVat = $vatPayable > 0
            ? $this->toBase($vatPayable, 'RUB', $base, $asOf, $rateResolver, $ownWarnings)
            : 0;

        // --- Резерв: НДФЛ/взносы ФОТ за текущий месяц (начислено) ---
        $payroll = $this->reportService->payrollReport($monthFrom, $monthEnd, $base, $legalEntityFilter);
        $reservedPayroll = (int) $payroll['ndfl'] + (int) $payroll['contributions'];

        // --- Резерв: ФОТ к выплате (net статуса calculated за месяц) ---
        $reservedPayrollPayable = 0;
        foreach ($this->payrollPaymentRepository->aggregateUnpaidNet($monthFrom, $monthEnd, $legalEntityFilter) as $row) {
            $reservedPayrollPayable += $this->toBase($row['total'], $row['currency'], $base, $asOf, $rateResolver, $ownWarnings);
        }

        // --- Резерв: плановые платежи до горизонта + открытые дивиденды ---
        $dividendIds = $this->dividendCategoryIds();
        $reservedScheduled = 0;
        $dividendsOpen = 0;
        foreach ($this->scheduledPaymentRepository->findOpenUpTo($horizon) as $payment) {
            // Счёт-источник уже лежит в payables — иначе двойной счёт.
            if ($payment->getInvoiceId() !== null) {
                continue;
            }
            if (!$this->walletAllowed($payment->getWalletId(), $legalEntityFilter, $legalByWallet)) {
                continue;
            }
            $amount = $payment->getOutstanding();
            if ($amount <= 0) {
                continue;
            }
            $inBase = $this->toBase($amount, $payment->getCurrency(), $base, $asOf, $rateResolver, $ownWarnings);
            $reservedScheduled += $inBase;
            $categoryId = $payment->getCategoryId();
            if ($categoryId !== null && in_array($categoryId, $dividendIds, true)) {
                // Плановый платёж-дивиденд — это ещё не выплата, а
                // объявленный: попадает в dividends.declared.
                $dividendsOpen += $inBase;
            }
        }

        // --- Резерв: согласованные заявки на оплату до горизонта ---
        $reservedApprovals = 0;
        foreach ($this->paymentRequestRepository->findApprovedUnpaidUpTo($horizon) as $request) {
            // approve создаёт linked scheduled payment — уже учтён выше.
            if ($request->getScheduledPaymentId() !== null) {
                continue;
            }
            if (!$this->walletAllowed($request->getWalletId(), $legalEntityFilter, $legalByWallet)) {
                continue;
            }
            $reservedApprovals += $this->toBase($request->getAmount(), $request->getCurrency(), $base, $asOf, $rateResolver, $ownWarnings);
        }

        // --- Резерв: кредиторка по счетам к оплате со сроком <= горизонта ---
        $reservedPayables = 0;
        foreach ($this->invoiceRepository->aggregateOutstandingDueUpTo($horizon, 'payable', $legalEntityFilter) as $row) {
            $reservedPayables += $this->toBase($row['total'], $row['currency'], $base, $asOf, $rateResolver, $ownWarnings, $row['count']);
        }

        // --- Дивиденды: выплаченные операции с категорией типа dividend ---
        $paidYtd = 0;
        $paidThree = 0;
        if ($dividendIds !== []) {
            foreach ($this->transactionRepository->aggregateExpenseByCategoryType($ytdFrom, $asOf, Category::TYPE_DIVIDEND, $legalEntityFilter) as $row) {
                $paidYtd += $this->toBase($row['total'], $row['currency'], $base, $asOf, $rateResolver, $ownWarnings, $row['count']);
            }
            foreach ($this->transactionRepository->aggregateExpenseByCategoryType($threeFrom, $asOf, Category::TYPE_DIVIDEND, $legalEntityFilter) as $row) {
                $paidThree += $this->toBase($row['total'], $row['currency'], $base, $asOf, $rateResolver, $ownWarnings, $row['count']);
            }
        }

        // --- Предупреждения: свои (конвертации) + из подотчётов ---
        /** @var list<array<string, mixed>> $payrollWarnings */
        $payrollWarnings = \is_array($payroll['warnings'] ?? null) ? $payroll['warnings'] : [];
        /** @var list<array<string, mixed>> $ytdWarnings */
        $ytdWarnings = $ytd['warnings'];
        /** @var list<array<string, mixed>> $threeWarnings */
        $threeWarnings = $three['warnings'];
        /** @var list<array<string, mixed>> $vatWarnings */
        $vatWarnings = $vat['warnings'];

        $allWarnings = [...$ownWarnings->toArray(), ...$ytdWarnings, ...$vatWarnings, ...$payrollWarnings, ...$fundBalances['warnings']];
        if ($threeFrom < $ytdFrom) {
            // Окно «3 месяца» пересекается с YTD — предупреждения
            // дублировались бы, берём только если оно шире (начало года).
            $allWarnings = [...$allWarnings, ...$threeWarnings];
        }
        $warnings = $this->mergeWarnings($allWarnings);

        return $this->calculator->calculate(
            $asOf->format('Y-m-d'),
            $base,
            $cashTotal,
            $byWallet,
            [
                'vat' => $reservedVat,
                'payroll' => $reservedPayroll,
                'payrollPayable' => $reservedPayrollPayable,
                'scheduled' => $reservedScheduled,
                'approvals' => $reservedApprovals,
                'payables' => $reservedPayables,
            ],
            $three['expense'],
            [
                'periodStart' => $threeFrom->format('Y-m-d'),
                'periodEnd' => $asOf->format('Y-m-d'),
                'profit' => $three['profit'],
                'ytdProfit' => $ytd['profit'],
            ],
            [
                'paidThreeMonths' => $paidThree,
                'paidYtd' => $paidYtd,
                'declaredOpen' => $dividendsOpen,
                'safeRatioPermille' => $this->safeRatioPermille(),
            ],
            $warnings,
            $fundBalances['totalAllocated'],
        );
    }

    /**
     * Конвертация в базовую валюту: курс на дату, при отсутствии курса — 0
     * и запись в warnings (как в ReportService::toBase, не 422).
     *
     * @param ReportWarningCollector $warnings коллектор предупреждений запроса
     */
    private function toBase(
        int $amount,
        string $currency,
        string $base,
        DateTimeImmutable $date,
        ReportRateResolver $rateResolver,
        ReportWarningCollector $warnings,
        int $itemsCount = 1,
    ): int {
        if (strtoupper($currency) === strtoupper($base)) {
            return $amount;
        }

        $resolved = $rateResolver->resolve(strtoupper($currency), strtoupper($base), $date);
        if ($resolved === null) {
            $warnings->add($currency, $base, $date, $amount, $itemsCount);

            return 0;
        }

        return $resolved['inverted']
            ? Rounding::halfUp($amount * self::MINOR_UNITS, $resolved['rate'])
            : Rounding::halfUp($amount * $resolved['rate'], self::MINOR_UNITS);
    }

    /**
     * Курс пары для презентера: прямой/обратный/крросс как в toBase.
     * null — валюта уже базовая либо курса нет.
     *
     * @return int|null курс в минорных единицах (9500 = 95,00)
     */
    private function rateFor(string $currency, string $base, DateTimeImmutable $date, ReportRateResolver $rateResolver): ?int
    {
        if (strtoupper($currency) === strtoupper($base)) {
            return null;
        }

        $resolved = $rateResolver->resolve(strtoupper($currency), strtoupper($base), $date);

        return $resolved === null ? null : $resolved['rate'];
    }

    /**
     * Кошелёк входит в области юрлиц: null-фильтр = всё, иначе строгое
     * совпадение (как в balanceSheet: кошелёк без юрлица исключается).
     *
     * @param list<int>|null $legalEntityFilter
     * @param array<int, int|null> $legalByWallet
     */
    private function walletAllowed(?int $walletId, ?array $legalEntityFilter, array $legalByWallet): bool
    {
        if ($legalEntityFilter === null) {
            return true;
        }
        if ($walletId === null) {
            return false;
        }

        return in_array($legalByWallet[$walletId] ?? null, $legalEntityFilter, true);
    }

    /**
     * Id категорий типа «Дивиденды» (пусто, если справочник не создан).
     * Отдельного метода `findByType` в репозитории нет — фильтрация по
     * типу на стороне PHP (справочник категорий невелик).
     *
     * @return list<int>
     */
    private function dividendCategoryIds(): array
    {
        $ids = [];
        foreach ($this->categoryRepository->findAll() as $category) {
            if ($category->getType() !== Category::TYPE_DIVIDEND) {
                continue;
            }
            $id = $category->getId();
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Доля безопасных выплат из настройки `dividend.safe_ratio` в пермиллях.
     * Разбор строки (без float-арифметики на деньги): "0.5" → 500.
     */
    private function safeRatioPermille(): int
    {
        $raw = trim((string) $this->settingsService->get(SettingKey::DividendSafeRatio->value));
        if (str_contains($raw, '.')) {
            $parts = explode('.', $raw, 2);
            $whole = $parts[0];
            $fraction = $parts[1] ?? '';
        } else {
            $whole = $raw;
            $fraction = '';
        }
        $permille = ((int) $whole) * self::PERMILLE + (int) substr(str_pad($fraction, 3, '0'), 0, 3);

        return max(self::MIN_RATIO_PERMILLE, min(self::MAX_RATIO_PERMILLE, $permille));
    }

    /**
     * Слияние предупреждений по «пара + валюта + база + дата» (паттерн
     * ConsolidatedReportCalculator::mergeWarnings): суммы и itemsCount
     * складываются, truncated — дизъюнкция.
     *
     * @param list<array<string, mixed>> $warnings
     *
     * @return list<array<string, mixed>>
     */
    private function mergeWarnings(array $warnings): array
    {
        if ($warnings === []) {
            return [];
        }

        $merged = [];
        foreach ($warnings as $warning) {
            if (!isset($warning['code'], $warning['currency'], $warning['baseCurrency'], $warning['date'])) {
                continue;
            }
            $key = implode('|', [(string) $warning['code'], (string) $warning['currency'], (string) $warning['baseCurrency'], (string) $warning['date']]);
            if (!isset($merged[$key])) {
                $merged[$key] = $warning;
                continue;
            }
            $merged[$key]['amount'] = (int) ($merged[$key]['amount'] ?? 0) + (int) ($warning['amount'] ?? 0);
            $merged[$key]['itemsCount'] = (int) ($merged[$key]['itemsCount'] ?? 0) + (int) ($warning['itemsCount'] ?? 0);
            $merged[$key]['truncated'] = (bool) ($merged[$key]['truncated'] ?? false) || (bool) ($warning['truncated'] ?? false);
        }

        return array_values($merged);
    }

    /**
     * Первый день месяца, отступающего на `$months` назад от месяца даты.
     * Арифметика строкой (без modify месяцев — DST-безопасно).
     */
    private function firstOfMonthMinus(DateTimeImmutable $date, int $months, DateTimeZone $tz): DateTimeImmutable
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n') - $months;
        while ($month < 1) {
            $month += 12;
            $year--;
        }

        return new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $tz);
    }

    /**
     * Последний день текущего месяца даты (через первый день следующего).
     */
    private function lastDayOfNextMonth(DateTimeImmutable $date, DateTimeZone $tz): DateTimeImmutable
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n') + 1;
        if ($month > 12) {
            $month = 1;
            $year++;
        }

        $nextMonth = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $tz);

        return $nextMonth->modify('-1 day');
    }

    /**
     * Квартал, содержащий дату: [первый день квартала, последний день].
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    private function quarterOf(DateTimeImmutable $date, DateTimeZone $tz): array
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');
        $startMonth = intdiv($month - 1, 3) * 3 + 1;
        $from = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $startMonth), $tz);
        if ($startMonth === 10) {
            $nextQuarter = new DateTimeImmutable(sprintf('%04d-01-01', $year + 1), $tz);
        } else {
            $nextQuarter = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $startMonth + 3), $tz);
        }

        return [$from, $nextQuarter->modify('-1 day')];
    }
}
