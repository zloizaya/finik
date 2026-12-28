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

namespace App\Module\Payroll\Application\Service;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeeBenefit;
use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Entity\SeveranceCalculation;
use App\Module\Payroll\Domain\Entity\VacationCalculation;
use App\Module\Payroll\Domain\Enum\PayrollPayoutSourceType;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeeBenefitRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPayoutRepositoryInterface;
use App\Module\Payroll\Domain\Repository\SeveranceCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Repository\VacationCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollEmployeeHistoryServiceInterface;

use function array_slice;
use function array_values;
use function ceil;
use function count;
use function ksort;
use function max;
use function sprintf;
use function strcmp;
use function usort;

final readonly class PayrollEmployeeHistoryService implements PayrollEmployeeHistoryServiceInterface
{
    public function __construct(
        private EmployeeRepositoryInterface $employees,
        private PayrollPaymentRepositoryInterface $payments,
        private VacationCalculationRepositoryInterface $vacations,
        private EmployeeBenefitRepositoryInterface $benefits,
        private SeveranceCalculationRepositoryInterface $severances,
        private PayrollPayoutRepositoryInterface $payouts,
    ) {}

    public function history(int $employeeId, int $page = 1, int $perPage = 50): array
    {
        $employee = $this->employees->findById($employeeId);
        if ($employee === null) {
            throw EmployeeNotFoundException::forId($employeeId);
        }

        $items = [];
        /** @var array<string, array{document: string, currency: string}> $sources */
        $sources = [];
        /** @var array<string, array{currency: string, accrued: int, paid: int, remaining: int, grossAccrued: int, grossPaid: int, grossRemaining: int}> $totals */
        $totals = [];

        foreach ($this->payments->findAll($employeeId) as $payment) {
            $this->addPayment($payment, $items, $sources, $totals);
        }
        foreach ($this->vacations->findAll() as $vacation) {
            if ($vacation->getEmployeeId() !== $employeeId) {
                continue;
            }
            $this->addVacation($vacation, $employee, $items, $sources, $totals);
        }
        foreach ($this->benefits->findAll() as $benefit) {
            if ($benefit->getEmployeeId() !== $employeeId) {
                continue;
            }
            $this->addBenefit($benefit, $employee, $items, $sources, $totals);
        }
        foreach ($this->severances->findAll() as $severance) {
            if ($severance->getEmployeeId() !== $employeeId) {
                continue;
            }
            $this->addSeverance($severance, $employee, $items, $sources, $totals);
        }
        foreach ($this->payouts->findByEmployee($employeeId) as $payout) {
            $id = $payout->getId();
            if ($id === null) {
                continue;
            }
            $sourceKey = $payout->getSourceType() . ':' . $payout->getSourceId();
            $source = $sources[$sourceKey] ?? null;
            $currency = $source['currency'] ?? $employee->getCurrency();
            $document = $source !== null
                ? 'Выплата по документу: ' . $source['document']
                : sprintf('Выплата: %s #%d', $this->sourceLabel($payout->getSourceType()), $payout->getSourceId());
            $items[] = [
                'id' => sprintf('payment:%d', $id),
                'date' => $payout->getPaidAt()->format('Y-m-d'),
                'type' => 'payment',
                'amount' => $payout->getAmount(),
                'currency' => $currency,
                'status' => 'paid',
                'sourceType' => $payout->getSourceType(),
                'sourceLabel' => $this->sourceLabel($payout->getSourceType()),
                'sourceId' => $payout->getSourceId(),
                'document' => $document,
                'periodStart' => null,
                'periodEnd' => null,
                'walletId' => $payout->getWalletId(),
                'transactionId' => $payout->getTransactionId(),
            ];
        }

        usort($items, static function (array $a, array $b): int {
            $date = strcmp((string) $b['date'], (string) $a['date']);
            if ($date !== 0) {
                return $date;
            }
            $rankA = $a['type'] === 'accrual' ? 0 : 1;
            $rankB = $b['type'] === 'accrual' ? 0 : 1;
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }
            $source = strcmp((string) $a['sourceType'], (string) $b['sourceType']);
            if ($source !== 0) {
                return $source;
            }
            if ($a['sourceId'] !== $b['sourceId']) {
                return $a['sourceId'] <=> $b['sourceId'];
            }

            return strcmp((string) $a['id'], (string) $b['id']);
        });

        ksort($totals);
        $page = max(1, $page);
        $perPage = max(1, $perPage);
        $total = count($items);
        $pages = $total === 0 ? 0 : (int) ceil($total / $perPage);
        $pageItems = array_slice($items, ($page - 1) * $perPage, $perPage);

        return [
            'employee' => [
                'id' => (int) $employee->getId(),
                'fullName' => $employee->getFullName(),
                'position' => $employee->getPosition(),
                'departmentId' => $employee->getDepartmentId(),
                'currency' => $employee->getCurrency(),
                'status' => $employee->getStatus(),
            ],
            'totalsByCurrency' => array_values($totals),
            'items' => $pageItems,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'pages' => $pages,
        ];
    }

    /**
     * @return array{grossPaidAmount: int, grossRemainingAmount: int}
     */
    private function grossBreakdown(int $gross, int $payable, int $paid, int $remaining): array
    {
        $grossRemaining = $remaining <= 0
            ? 0
            : (($payable <= 0 || $remaining >= $payable)
                ? $gross
                : intdiv($gross * $remaining + intdiv($payable, 2), $payable));
        $grossPaid = $paid <= 0 ? 0 : max(0, $gross - $grossRemaining);

        return ['grossPaidAmount' => $grossPaid, 'grossRemainingAmount' => $grossRemaining];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, array{document: string, currency: string}> $sources
     * @param array<string, array{currency: string, accrued: int, paid: int, remaining: int, grossAccrued: int, grossPaid: int, grossRemaining: int}> $totals
     */
    private function addPayment(
        PayrollPayment $payment,
        array &$items,
        array &$sources,
        array &$totals,
    ): void {
        $id = $payment->getId();
        if ($id === null) {
            return;
        }
        $date = $payment->getPeriodStart()->format('Y-m-d');
        $document = sprintf('Начисление ФОТ за %s', $payment->getPeriodStart()->format('Y-m'));
        $sourceType = PayrollPayoutSourceType::PAYROLL->value;
        $sources[$sourceType . ':' . $id] = [
            'document' => $document,
            'currency' => $payment->getCurrency(),
        ];
        $items[] = [
            'id' => sprintf('accrual:%s:%d', $sourceType, $id),
            'date' => $date,
            'type' => 'accrual',
            'amount' => $payment->getPayableAmount(),
            'grossAmount' => $payment->getGrossAmount(),
            'grossPaidAmount' => $this->grossBreakdown($payment->getGrossAmount(), $payment->getPayableAmount(), $payment->getPaidAmount(), $payment->getRemainingAmount())['grossPaidAmount'],
            'grossRemainingAmount' => $this->grossBreakdown($payment->getGrossAmount(), $payment->getPayableAmount(), $payment->getPaidAmount(), $payment->getRemainingAmount())['grossRemainingAmount'],
            'currency' => $payment->getCurrency(),
            'status' => $payment->getStatus(),
            'sourceType' => $sourceType,
            'sourceLabel' => PayrollPayoutSourceType::PAYROLL->label(),
            'sourceId' => $id,
            'document' => $document,
            'periodStart' => $payment->getPeriodStart()->format('Y-m-d'),
            'periodEnd' => $payment->getPeriodEnd()->format('Y-m-d'),
            'walletId' => null,
            'transactionId' => null,
        ];
        if ($payment->isCancelled()) {
            return;
        }
        $this->accumulate(
            $totals,
            $payment->getCurrency(),
            $payment->getPayableAmount(),
            $payment->getPaidAmount(),
            $payment->getRemainingAmount(),
            $payment->getGrossAmount(),
            $this->grossBreakdown($payment->getGrossAmount(), $payment->getPayableAmount(), $payment->getPaidAmount(), $payment->getRemainingAmount())['grossPaidAmount'],
            $this->grossBreakdown($payment->getGrossAmount(), $payment->getPayableAmount(), $payment->getPaidAmount(), $payment->getRemainingAmount())['grossRemainingAmount'],
        );
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, array{document: string, currency: string}> $sources
     * @param array<string, array{currency: string, accrued: int, paid: int, remaining: int, grossAccrued: int, grossPaid: int, grossRemaining: int}> $totals
     */
    private function addVacation(
        VacationCalculation $vacation,
        Employee $employee,
        array &$items,
        array &$sources,
        array &$totals,
    ): void {
        $id = $vacation->getId();
        if ($id === null || $vacation->isDraft()) {
            return;
        }
        $date = $vacation->getStartDate()->format('Y-m-d');
        $document = sprintf(
            'Отпускные за %s — %s',
            $vacation->getStartDate()->format('d.m.Y'),
            $vacation->getEndDate()->format('d.m.Y'),
        );
        $currency = $employee->getCurrency();
        $sourceType = PayrollPayoutSourceType::VACATION->value;
        $sources[$sourceType . ':' . $id] = ['document' => $document, 'currency' => $currency];
        $items[] = [
            'id' => sprintf('accrual:%s:%d', $sourceType, $id),
            'date' => $date,
            'type' => 'accrual',
            'amount' => $vacation->getPayableAmount(),
            'grossAmount' => $vacation->getGrossAmount(),
            'grossPaidAmount' => $this->grossBreakdown($vacation->getGrossAmount(), $vacation->getPayableAmount(), $vacation->getPaidAmount(), $vacation->getRemainingAmount())['grossPaidAmount'],
            'grossRemainingAmount' => $this->grossBreakdown($vacation->getGrossAmount(), $vacation->getPayableAmount(), $vacation->getPaidAmount(), $vacation->getRemainingAmount())['grossRemainingAmount'],
            'currency' => $currency,
            'status' => $vacation->getStatus(),
            'sourceType' => $sourceType,
            'sourceLabel' => PayrollPayoutSourceType::VACATION->label(),
            'sourceId' => $id,
            'document' => $document,
            'periodStart' => $date,
            'periodEnd' => $vacation->getEndDate()->format('Y-m-d'),
            'walletId' => null,
            'transactionId' => null,
        ];
        if ($vacation->isCancelled()) {
            return;
        }
        $this->accumulate(
            $totals,
            $currency,
            $vacation->getPayableAmount(),
            $vacation->getPaidAmount(),
            $vacation->getRemainingAmount(),
            $vacation->getGrossAmount(),
            $this->grossBreakdown($vacation->getGrossAmount(), $vacation->getPayableAmount(), $vacation->getPaidAmount(), $vacation->getRemainingAmount())['grossPaidAmount'],
            $this->grossBreakdown($vacation->getGrossAmount(), $vacation->getPayableAmount(), $vacation->getPaidAmount(), $vacation->getRemainingAmount())['grossRemainingAmount'],
        );
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, array{document: string, currency: string}> $sources
     * @param array<string, array{currency: string, accrued: int, paid: int, remaining: int, grossAccrued: int, grossPaid: int, grossRemaining: int}> $totals
     */
    private function addBenefit(
        EmployeeBenefit $benefit,
        Employee $employee,
        array &$items,
        array &$sources,
        array &$totals,
    ): void {
        $id = $benefit->getId();
        if ($id === null || $benefit->isDraft() || $benefit->isInformational()) {
            return;
        }
        $date = $benefit->getStartDate()->format('Y-m-d');
        $document = sprintf('Пособие за %s', $benefit->getStartDate()->format('d.m.Y'));
        $currency = $employee->getCurrency();
        $sourceType = PayrollPayoutSourceType::BENEFIT->value;
        $sources[$sourceType . ':' . $id] = ['document' => $document, 'currency' => $currency];
        $items[] = [
            'id' => sprintf('accrual:%s:%d', $sourceType, $id),
            'date' => $date,
            'type' => 'accrual',
            'amount' => $benefit->getPayableAmount(),
            'grossAmount' => $benefit->getGrossAmount(),
            'grossPaidAmount' => $this->grossBreakdown($benefit->getGrossAmount(), $benefit->getPayableAmount(), $benefit->getPaidAmount(), $benefit->getRemainingAmount())['grossPaidAmount'],
            'grossRemainingAmount' => $this->grossBreakdown($benefit->getGrossAmount(), $benefit->getPayableAmount(), $benefit->getPaidAmount(), $benefit->getRemainingAmount())['grossRemainingAmount'],
            'currency' => $currency,
            'status' => $benefit->getStatus(),
            'sourceType' => $sourceType,
            'sourceLabel' => PayrollPayoutSourceType::BENEFIT->label(),
            'sourceId' => $id,
            'document' => $document,
            'periodStart' => $date,
            'periodEnd' => $benefit->getEndDate()?->format('Y-m-d'),
            'walletId' => null,
            'transactionId' => null,
        ];
        if ($benefit->isCancelled()) {
            return;
        }
        $this->accumulate(
            $totals,
            $currency,
            $benefit->getPayableAmount(),
            $benefit->getPaidAmount(),
            $benefit->getRemainingAmount(),
            $benefit->getGrossAmount(),
            $this->grossBreakdown($benefit->getGrossAmount(), $benefit->getPayableAmount(), $benefit->getPaidAmount(), $benefit->getRemainingAmount())['grossPaidAmount'],
            $this->grossBreakdown($benefit->getGrossAmount(), $benefit->getPayableAmount(), $benefit->getPaidAmount(), $benefit->getRemainingAmount())['grossRemainingAmount'],
        );
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, array{document: string, currency: string}> $sources
     * @param array<string, array{currency: string, accrued: int, paid: int, remaining: int, grossAccrued: int, grossPaid: int, grossRemaining: int}> $totals
     */
    private function addSeverance(
        SeveranceCalculation $severance,
        Employee $employee,
        array &$items,
        array &$sources,
        array &$totals,
    ): void {
        $id = $severance->getId();
        if ($id === null || $severance->isDraft()) {
            return;
        }
        $date = $severance->getTerminationDate()->format('Y-m-d');
        $document = sprintf('Расчёт при увольнении от %s', $severance->getTerminationDate()->format('d.m.Y'));
        $currency = $employee->getCurrency();
        $sourceType = PayrollPayoutSourceType::SEVERANCE->value;
        $sources[$sourceType . ':' . $id] = ['document' => $document, 'currency' => $currency];
        $items[] = [
            'id' => sprintf('accrual:%s:%d', $sourceType, $id),
            'date' => $date,
            'type' => 'accrual',
            'amount' => $severance->getPayableAmount(),
            'grossAmount' => $severance->getGrossAmount(),
            'grossPaidAmount' => $this->grossBreakdown($severance->getGrossAmount(), $severance->getPayableAmount(), $severance->getPaidAmount(), $severance->getRemainingAmount())['grossPaidAmount'],
            'grossRemainingAmount' => $this->grossBreakdown($severance->getGrossAmount(), $severance->getPayableAmount(), $severance->getPaidAmount(), $severance->getRemainingAmount())['grossRemainingAmount'],
            'currency' => $currency,
            'status' => $severance->getStatus(),
            'sourceType' => $sourceType,
            'sourceLabel' => PayrollPayoutSourceType::SEVERANCE->label(),
            'sourceId' => $id,
            'document' => $document,
            'periodStart' => null,
            'periodEnd' => null,
            'walletId' => null,
            'transactionId' => null,
        ];
        if ($severance->isCancelled()) {
            return;
        }
        $this->accumulate(
            $totals,
            $currency,
            $severance->getPayableAmount(),
            $severance->getPaidAmount(),
            $severance->getRemainingAmount(),
            $severance->getGrossAmount(),
            $this->grossBreakdown($severance->getGrossAmount(), $severance->getPayableAmount(), $severance->getPaidAmount(), $severance->getRemainingAmount())['grossPaidAmount'],
            $this->grossBreakdown($severance->getGrossAmount(), $severance->getPayableAmount(), $severance->getPaidAmount(), $severance->getRemainingAmount())['grossRemainingAmount'],
        );
    }

    /**
     * @param array<string, array{currency: string, accrued: int, paid: int, remaining: int, grossAccrued: int, grossPaid: int, grossRemaining: int}> $totals
     */
    private function accumulate(
        array &$totals,
        string $currency,
        int $accrued,
        int $paid,
        int $remaining,
        int $grossAccrued = 0,
        int $grossPaid = 0,
        int $grossRemaining = 0,
    ): void {
        $totals[$currency] ??= [
            'currency' => $currency,
            'accrued' => 0,
            'paid' => 0,
            'remaining' => 0,
            'grossAccrued' => 0,
            'grossPaid' => 0,
            'grossRemaining' => 0,
        ];
        $totals[$currency]['accrued'] += $accrued;
        $totals[$currency]['paid'] += $paid;
        $totals[$currency]['remaining'] += $remaining;
        $totals[$currency]['grossAccrued'] += $grossAccrued;
        $totals[$currency]['grossPaid'] += $grossPaid;
        $totals[$currency]['grossRemaining'] += $grossRemaining;
    }

    private function sourceLabel(string $sourceType): string
    {
        return PayrollPayoutSourceType::tryFrom($sourceType)?->label() ?? $sourceType;
    }
}
