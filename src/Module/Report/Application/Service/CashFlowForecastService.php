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

use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestRepositoryInterface;
use App\Module\PaymentSchedule\Domain\Repository\ScheduledPaymentRepositoryInterface;
use App\Module\Recurring\Domain\Service\RecurringServiceInterface;
use App\Module\Report\Domain\Service\CashFlowForecastServiceInterface;
use App\Module\Report\Domain\ValueObject\ForecastEvent;
use App\Module\Report\Domain\ValueObject\ForecastResult;
use App\Module\Report\Domain\ValueObject\ReportWarningCollector;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;
use DateTimeZone;

use InvalidArgumentException;

/**
 * Сбор данных для прогноза: остаток/история — SQL-агрегаты операций,
 * план — открытые плановые платежи, согласованные заявки, неоплаченные
 * счета и вхождения правил повтора. Чистая арифметика — в калькуляторе.
 *
 * Все суммы приводятся к базовой валюте по курсу на дату операции/события
 * (`ReportRateResolver`, та же семантика, что в прочих отчётах); при
 * отсутствии курса сумма считается нулевой, а пропуск попадает в
 * `warnings` (`currency_rate_unavailable`) — не 422.
 */
final class CashFlowForecastService implements CashFlowForecastServiceInterface
{
    /** Дней истории для скользящего среднего по дням недели. */
    private const HISTORY_DAYS = 90;

    private const MIN_HORIZON = 1;

    private const MAX_HORIZON = 90;

    private const DEFAULT_HORIZON = 30;

    private const MINOR_UNITS = 100;

    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly ScheduledPaymentRepositoryInterface $scheduledPaymentRepository,
        private readonly PaymentRequestRepositoryInterface $paymentRequestRepository,
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly RecurringServiceInterface $recurringService,
        private readonly CashFlowForecastCalculator $calculator,
        private readonly CurrencyServiceInterface $currencyService,
        private readonly CurrencyRateRepositoryInterface $currencyRateRepository,
        private readonly SettingsServiceInterface $settingsService,
    ) {
    }

    public function forecast(
        DateTimeImmutable $from,
        ?DateTimeImmutable $to = null,
        ?int $walletId = null,
        ?int $horizon = null,
        ?array $legalEntityFilter = null,
        ?string $baseCurrency = null,
    ): ForecastResult {
        $from = $from->setTime(0, 0, 0);
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));

        if ($from < $today) {
            throw new InvalidArgumentException('Forecast from date must not be earlier than today.');
        }

        $days = $this->resolveDays($from, $to, $horizon);

        $base = strtoupper($baseCurrency ?? $this->settingsService->getDefaultCurrency());
        $lastDate = $from->modify('+' . ($days - 1) . ' days');

        $walletCurrencies = $this->walletCurrencies($walletId);
        $rateResolver = new ReportRateResolver($this->currencyService, $this->currencyRateRepository, $base, $lastDate);
        $warnings = new ReportWarningCollector();

        $opening = $this->openingBalance($from, $walletId, $legalEntityFilter, $walletCurrencies, $base, $rateResolver, $warnings);

        $historyFrom = $from->modify('-' . self::HISTORY_DAYS . ' days');
        $historyTo = $from->modify('-1 day');
        $averages = $this->weekdayAverages($historyFrom, $historyTo, $walletId, $legalEntityFilter, $base, $rateResolver, $warnings);
        $dayTotals = $this->dayTotals($from, $walletId, $legalEntityFilter, $base, $rateResolver, $warnings);

        $events = $this->plannedEvents($from, $lastDate, $walletId, $walletCurrencies, $base, $rateResolver, $warnings);

        return $this->calculator->calculate(
            $from,
            $days,
            $walletId,
            $opening,
            $dayTotals['inflow'],
            $dayTotals['outflow'],
            ['inflow' => $averages['inflow'], 'outflow' => $averages['outflow']],
            $averages['avgDailyOutflow'],
            $events,
            $base,
            $warnings->toArray(),
        );
    }

    /**
     * Горизонт: `to` перекрывает `horizon` (если заданы оба — считается по to).
     *
     * @throws \InvalidArgumentException
     */
    private function resolveDays(DateTimeImmutable $from, ?DateTimeImmutable $to, ?int $horizon): int
    {
        if ($to !== null) {
            $to = $to->setTime(0, 0, 0);

            if ($to < $from) {
                throw new InvalidArgumentException('From date must not be later than To date.');
            }

            $days = (int) (($to->getTimestamp() - $from->getTimestamp()) / 86400) + 1;

            if ($days > self::MAX_HORIZON) {
                throw new InvalidArgumentException(
                    'Forecast horizon must not exceed ' . self::MAX_HORIZON . ' days.',
                );
            }

            return $days;
        }

        $days = $horizon ?? self::DEFAULT_HORIZON;

        if ($days < self::MIN_HORIZON || $days > self::MAX_HORIZON) {
            throw new InvalidArgumentException(
                'Forecast horizon must be between ' . self::MIN_HORIZON . ' and ' . self::MAX_HORIZON . ' days.',
            );
        }

        return $days;
    }

    /**
     * Валюты кошельков: при явном walletId — только его, иначе все активные.
     * Нужны для пересчёта остатков и вхождений повтора (шаблон валюты не хранит).
     *
     * @return array<int, string> walletId => ISO 4217 (uppercase)
     *
     * @throws WalletNotFoundException
     */
    private function walletCurrencies(?int $walletId): array
    {
        if ($walletId !== null) {
            $wallet = $this->walletRepository->findById($walletId);

            if ($wallet === null) {
                throw WalletNotFoundException::forId($walletId);
            }

            return [$walletId => strtoupper($wallet->getCurrency())];
        }

        /** @var array<int, string> $currencies */
        $currencies = [];

        /** @var list<Wallet> $wallets */
        $wallets = $this->walletRepository->findAll();
        foreach ($wallets as $wallet) {
            $currencies[(int) $wallet->getId()] = strtoupper($wallet->getCurrency());
        }

        return $currencies;
    }

    /**
     * Остаток на конец дня перед from — тот же приём, что в платёжном календаре;
     * каждая сумма приводится к базовой валюте по курсу на этот день.
     *
     * @param array<int, string> $walletCurrencies
     * @param list<int>|null     $legalEntityFilter
     */
    private function openingBalance(
        DateTimeImmutable $from,
        ?int $walletId,
        ?array $legalEntityFilter,
        array $walletCurrencies,
        string $base,
        ReportRateResolver $rateResolver,
        ReportWarningCollector $warnings,
    ): int {
        $totals = $this->transactionRepository->sumSignedByWalletsUpTo(
            $from->modify('-1 day'),
            $walletId,
            null,
            $legalEntityFilter,
        );

        $openingDate = $from->modify('-1 day');
        $total = 0;

        foreach ($totals as $id => $amount) {
            $currency = $walletCurrencies[$id] ?? $base;
            $total += $this->toBase($amount, $currency, $openingDate, $base, $rateResolver, $warnings);
        }

        return $total;
    }

    /**
     * Средние движения по дням недели (1..7, ISO) за 90-дневное окно
     * [from-90; from-1] и средний дневной расход за то же окно — в базовой
     * валюте (курс на дату каждой операции).
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return array{
     *     inflow: array<int, int>,
     *     outflow: array<int, int>,
     *     avgDailyOutflow: int
     * }
     */
    private function weekdayAverages(
        DateTimeImmutable $historyFrom,
        DateTimeImmutable $historyTo,
        ?int $walletId,
        ?array $legalEntityFilter,
        string $base,
        ReportRateResolver $rateResolver,
        ReportWarningCollector $warnings,
    ): array {
        $sums = ['inflow' => [], 'outflow' => []];
        $counts = [];

        foreach ([1, 2, 3, 4, 5, 6, 7] as $dow) {
            $sums['inflow'][$dow] = 0;
            $sums['outflow'][$dow] = 0;
            $counts[$dow] = 0;
        }

        for ($day = $historyFrom; $day <= $historyTo; $day = $day->modify('+1 day')) {
            $counts[(int) $day->format('N')]++;
        }

        $totalOutflow = 0;
        $rows = $this->transactionRepository->aggregateInOutByDate(
            $historyFrom,
            $historyTo,
            $walletId,
            $legalEntityFilter,
        );

        foreach ($rows as $row) {
            $rowDate = new DateTimeImmutable($row->date, new DateTimeZone('UTC'));
            $dow = (int) $rowDate->format('N');
            $inflow = $this->toBase($row->inflow, $row->currency, $rowDate, $base, $rateResolver, $warnings);
            $outflow = $this->toBase($row->outflow, $row->currency, $rowDate, $base, $rateResolver, $warnings, $inflow === 0 ? 1 : 0);
            $sums['inflow'][$dow] += $inflow;
            $sums['outflow'][$dow] += $outflow;
            $totalOutflow += $outflow;
        }

        $inflow = [];
        $outflow = [];
        foreach ([1, 2, 3, 4, 5, 6, 7] as $dow) {
            $divisor = $counts[$dow] > 0 ? $counts[$dow] : 1;
            $inflow[$dow] = Rounding::halfUp($sums['inflow'][$dow], $divisor);
            $outflow[$dow] = Rounding::halfUp($sums['outflow'][$dow], $divisor);
        }

        return [
            'inflow' => $inflow,
            'outflow' => $outflow,
            'avgDailyOutflow' => Rounding::halfUp($totalOutflow, self::HISTORY_DAYS),
        ];
    }

    /**
     * Фактическое движение дня from (день мог уже наступить — операции уже
     * проведены и в средние по дням недели они не входят), в базовой валюте.
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return array{inflow: int, outflow: int}
     */
    private function dayTotals(
        DateTimeImmutable $from,
        ?int $walletId,
        ?array $legalEntityFilter,
        string $base,
        ReportRateResolver $rateResolver,
        ReportWarningCollector $warnings,
    ): array {
        $totals = ['inflow' => 0, 'outflow' => 0];

        $rows = $this->transactionRepository->aggregateInOutByDate($from, $from, $walletId, $legalEntityFilter);
        foreach ($rows as $row) {
            $inflow = $this->toBase($row->inflow, $row->currency, $from, $base, $rateResolver, $warnings);
            $totals['inflow'] += $inflow;
            $totals['outflow'] += $this->toBase($row->outflow, $row->currency, $from, $base, $rateResolver, $warnings, $inflow === 0 ? 1 : 0);
        }

        return $totals;
    }

    /**
     * Планируемые события окна [from; to] (суммы — в базовой валюте):
     * - открытые плановые платежи (просроченные прижимаются к from);
     * - согласованные, но не оплаченные заявки без привязанного планового
     *   платежа (иначе двойной счёт);
     * - неоплаченные счета — только в суммарном прогнозе (у счетов нет
     *   кошелька), уже привязанные к плановым платежам пропускаются;
     * - вхождения активных правил повтора ещё не созданных транзакций
     *   (вхождения до nextRunAt уже превращены в операции).
     *
     * @param array<int, string> $walletCurrencies
     *
     * @return list<ForecastEvent>
     */
    private function plannedEvents(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId,
        array $walletCurrencies,
        string $base,
        ReportRateResolver $rateResolver,
        ReportWarningCollector $warnings,
    ): array {
        $events = [];
        /** @var array<int, true> $linkedInvoiceIds */
        $linkedInvoiceIds = [];

        foreach ($this->scheduledPaymentRepository->findOpenUpTo($to, $walletId) as $payment) {
            if ($payment->getInvoiceId() !== null) {
                $linkedInvoiceIds[(int) $payment->getInvoiceId()] = true;
            }

            $outstanding = $payment->getOutstanding();
            if ($outstanding <= 0) {
                continue;
            }

            $date = $this->clampToWindow($payment->getDueDate(), $from, $to);
            $events[] = new ForecastEvent(
                $date,
                'scheduled_payment',
                'scheduled_payment',
                (int) $payment->getId(),
                $payment->getDirection(),
                $this->toBase($outstanding, $payment->getCurrency(), $date, $base, $rateResolver, $warnings),
                $base,
                $payment->getDescription(),
                $payment->getWalletId(),
            );
        }

        foreach ($this->paymentRequestRepository->findApprovedUnpaidUpTo($to, $walletId) as $request) {
            if ($request->getScheduledPaymentId() !== null) {
                continue;
            }

            $date = $this->clampToWindow($request->getDueDate(), $from, $to);
            $events[] = new ForecastEvent(
                $date,
                'payment_request',
                'payment_request',
                (int) $request->getId(),
                'out',
                $this->toBase($request->getAmount(), $request->getCurrency(), $date, $base, $rateResolver, $warnings),
                $base,
                $request->getDescription(),
                $request->getWalletId(),
            );
        }

        if ($walletId === null) {
            foreach ($this->invoiceRepository->findUnpaid() as $invoice) {
                $dueAt = $invoice->getDueAt();
                if ($dueAt === null || $invoice->getOutstanding() <= 0) {
                    continue;
                }

                if ($dueAt->format('Y-m-d') > $to->format('Y-m-d')) {
                    continue;
                }

                if (isset($linkedInvoiceIds[(int) $invoice->getId()])) {
                    continue;
                }

                $date = $this->clampToWindow($dueAt, $from, $to);
                $events[] = new ForecastEvent(
                    $date,
                    'invoice',
                    'invoice',
                    (int) $invoice->getId(),
                    $invoice->getKind() === InvoiceKind::RECEIVABLE->value ? 'in' : 'out',
                    $this->toBase($invoice->getOutstanding(), $invoice->getCurrency(), $date, $base, $rateResolver, $warnings),
                    $base,
                    $invoice->getDescription(),
                );
            }
        }

        foreach ($this->recurringService->findAll(true) as $rule) {
            $template = $rule->getTemplate();

            if ($walletId !== null && $template->getWalletId() !== $walletId) {
                continue;
            }

            // Шаблон валюту не хранит — берём валюту кошелька правила.
            $currency = $walletCurrencies[$template->getWalletId()] ?? $base;

            foreach ($this->recurringService->occurrencesBetween($rule, $from, $to) as $occurrence) {
                if ($occurrence < $rule->getNextRunAt()) {
                    continue;
                }

                $date = $occurrence->setTime(0, 0, 0);
                $events[] = new ForecastEvent(
                    $date,
                    'recurring',
                    'recurring_rule',
                    (int) $rule->getId(),
                    $template->getType() === 'income' ? 'in' : 'out',
                    $this->toBase($template->getAmount(), $currency, $date, $base, $rateResolver, $warnings),
                    $base,
                    $template->getDescription(),
                    $template->getWalletId(),
                );
            }
        }

        return $events;
    }

    /**
     * Приведение суммы к базовой валюте (та же математика, что в
     * `ReportService::toBase`): курс — на дату операции/события; нет
     * курса — 0 и пропуск в warnings.
     */
    private function toBase(
        int $amount,
        string $currency,
        DateTimeImmutable $date,
        string $base,
        ReportRateResolver $rateResolver,
        ReportWarningCollector $warnings,
        int $itemsCount = 1,
    ): int {
        if (strtoupper($currency) === $base) {
            return $amount;
        }

        $resolved = $rateResolver->resolve($currency, $base, $date);
        if ($resolved === null) {
            $warnings->add($currency, $base, $date, $amount, $itemsCount);

            return 0;
        }

        return $resolved['inverted']
            ? Rounding::halfUp($amount * self::MINOR_UNITS, $resolved['rate'])
            : Rounding::halfUp($amount * $resolved['rate'], self::MINOR_UNITS);
    }

    /** Дата события внутри окна прогноза: просроченное прижимается к from. */
    private function clampToWindow(DateTimeImmutable $date, DateTimeImmutable $from, DateTimeImmutable $to): DateTimeImmutable
    {
        $date = $date->setTime(0, 0, 0);

        if ($date < $from) {
            return $from;
        }

        return $date > $to ? $to : $date;
    }
}
