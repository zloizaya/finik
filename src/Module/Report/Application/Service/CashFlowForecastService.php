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

use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestRepositoryInterface;
use App\Module\PaymentSchedule\Domain\Repository\ScheduledPaymentRepositoryInterface;
use App\Module\Recurring\Domain\Service\RecurringServiceInterface;
use App\Module\Report\Domain\Service\CashFlowForecastServiceInterface;
use App\Module\Report\Domain\ValueObject\ForecastEvent;
use App\Module\Report\Domain\ValueObject\ForecastResult;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;
use DateTimeZone;

use InvalidArgumentException;

use function array_sum;

/**
 * Сбор данных для прогноза: остаток/история — SQL-агрегаты операций,
 * план — открытые плановые платежи, согласованные заявки, неоплаченные
 * счета и вхождения правил повтора. Чистая арифметика — в калькуляторе.
 *
 * Суммы сырые (копейки без пересчёта валют) — как в платёжном календаре:
 * прогноз показывает движение денежных единиц, а не валютную переоценку.
 */
final class CashFlowForecastService implements CashFlowForecastServiceInterface
{
    /** Дней истории для скользящего среднего по дням недели. */
    private const HISTORY_DAYS = 90;

    private const MIN_HORIZON = 1;

    private const MAX_HORIZON = 90;

    private const DEFAULT_HORIZON = 30;

    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly ScheduledPaymentRepositoryInterface $scheduledPaymentRepository,
        private readonly PaymentRequestRepositoryInterface $paymentRequestRepository,
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly RecurringServiceInterface $recurringService,
        private readonly CashFlowForecastCalculator $calculator,
    ) {
    }

    public function forecast(
        DateTimeImmutable $from,
        ?DateTimeImmutable $to = null,
        ?int $walletId = null,
        ?int $horizon = null,
        ?array $legalEntityFilter = null,
    ): ForecastResult {
        $from = $from->setTime(0, 0, 0);
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));

        if ($from < $today) {
            throw new InvalidArgumentException('Forecast from date must not be earlier than today.');
        }

        $days = $this->resolveDays($from, $to, $horizon);

        if ($walletId !== null && $this->walletRepository->findById($walletId) === null) {
            throw WalletNotFoundException::forId($walletId);
        }

        $opening = $this->openingBalance($from, $walletId, $legalEntityFilter);

        $historyFrom = $from->modify('-' . self::HISTORY_DAYS . ' days');
        $historyTo = $from->modify('-1 day');
        $averages = $this->weekdayAverages($historyFrom, $historyTo, $walletId, $legalEntityFilter);
        $dayTotals = $this->dayTotals($from, $walletId, $legalEntityFilter);

        $lastDate = $from->modify('+' . ($days - 1) . ' days');
        $events = $this->plannedEvents($from, $lastDate, $walletId);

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
     * Остаток на конец дня перед from — тот же приём, что в платёжном календаре.
     *
     * @param list<int>|null $legalEntityFilter
     */
    private function openingBalance(DateTimeImmutable $from, ?int $walletId, ?array $legalEntityFilter): int
    {
        $totals = $this->transactionRepository->sumSignedByWalletsUpTo(
            $from->modify('-1 day'),
            $walletId,
            null,
            $legalEntityFilter,
        );

        if ($walletId !== null) {
            return $totals[$walletId] ?? 0;
        }

        return array_sum($totals);
    }

    /**
     * Средние движения по дням недели (1..7, ISO) за 90-дневное окно
     * [from-90; from-1] и средний дневной расход за то же окно.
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
            $dow = (int) (new DateTimeImmutable($row->date, new DateTimeZone('UTC')))->format('N');
            $sums['inflow'][$dow] += $row->inflow;
            $sums['outflow'][$dow] += $row->outflow;
            $totalOutflow += $row->outflow;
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
     * проведены и в средние по дням недели они не входят).
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return array{inflow: int, outflow: int}
     */
    private function dayTotals(DateTimeImmutable $from, ?int $walletId, ?array $legalEntityFilter): array
    {
        $totals = ['inflow' => 0, 'outflow' => 0];

        $rows = $this->transactionRepository->aggregateInOutByDate($from, $from, $walletId, $legalEntityFilter);
        foreach ($rows as $row) {
            $totals['inflow'] += $row->inflow;
            $totals['outflow'] += $row->outflow;
        }

        return $totals;
    }

    /**
     * Планируемые события окна [from; to]:
     * - открытые плановые платежи (просроченные прижимаются к from);
     * - согласованные, но не оплаченные заявки без привязанного планового
     *   платежа (иначе двойной счёт);
     * - неоплаченные счета — только в суммарном прогнозе (у счетов нет
     *   кошелька), уже привязанные к плановым платежам пропускаются;
     * - вхождения активных правил повтора ещё не созданных транзакций
     *   (вхождения до nextRunAt уже превращены в операции).
     *
     * @return list<ForecastEvent>
     */
    private function plannedEvents(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId,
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

            $events[] = new ForecastEvent(
                $this->clampToWindow($payment->getDueDate(), $from, $to),
                'scheduled_payment',
                'scheduled_payment',
                (int) $payment->getId(),
                $payment->getDirection(),
                $outstanding,
                $payment->getCurrency(),
                $payment->getDescription(),
                $payment->getWalletId(),
            );
        }

        foreach ($this->paymentRequestRepository->findApprovedUnpaidUpTo($to, $walletId) as $request) {
            if ($request->getScheduledPaymentId() !== null) {
                continue;
            }

            $events[] = new ForecastEvent(
                $this->clampToWindow($request->getDueDate(), $from, $to),
                'payment_request',
                'payment_request',
                (int) $request->getId(),
                'out',
                $request->getAmount(),
                $request->getCurrency(),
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

                $events[] = new ForecastEvent(
                    $this->clampToWindow($dueAt, $from, $to),
                    'invoice',
                    'invoice',
                    (int) $invoice->getId(),
                    $invoice->getKind() === InvoiceKind::RECEIVABLE->value ? 'in' : 'out',
                    $invoice->getOutstanding(),
                    $invoice->getCurrency(),
                    $invoice->getDescription(),
                );
            }
        }

        foreach ($this->recurringService->findAll(true) as $rule) {
            $template = $rule->getTemplate();

            if ($walletId !== null && $template->getWalletId() !== $walletId) {
                continue;
            }

            foreach ($this->recurringService->occurrencesBetween($rule, $from, $to) as $occurrence) {
                if ($occurrence < $rule->getNextRunAt()) {
                    continue;
                }

                $events[] = new ForecastEvent(
                    $occurrence->setTime(0, 0, 0),
                    'recurring',
                    'recurring_rule',
                    (int) $rule->getId(),
                    $template->getType() === 'income' ? 'in' : 'out',
                    $template->getAmount(),
                    null,
                    $template->getDescription(),
                    $template->getWalletId(),
                );
            }
        }

        return $events;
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
