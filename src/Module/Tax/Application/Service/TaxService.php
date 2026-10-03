<?php

declare(strict_types=1);

namespace App\Module\Tax\Application\Service;

use App\Module\Report\Api\Exception\InvalidDateRangeException;
use App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use DateTimeImmutable;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\ValidatorInterface;

final readonly class TaxService implements TaxServiceInterface
{
    public function __construct(
        private TransactionRepositoryInterface $transactionRepository,
        private TaxProfileRepositoryInterface $taxProfileRepository,
        private ValidatorInterface $validator,
    ) {
    }

    public function calculate(string $from, string $to): array
    {
        $this->validateDates($from, $to);
        $profile = $this->taxProfileRepository->findActive();
        $start = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);
        $incomes = $this->transactionRepository->findAllByTypeAndDateRange('income', $start, $end);
        $expenses = $this->transactionRepository->findAllByTypeAndDateRange('expense', $start, $end);
        $incomeSum = 0;
        $expenseSum = 0;
        foreach ($incomes as $tx) {
            $incomeSum += $tx->getAmount();
        }
        foreach ($expenses as $tx) {
            $expenseSum += $tx->getAmount();
        }
        $regime = $profile?->getRegime()->value ?? 'usn_income';
        $rate = $profile?->getRate() ?? 6;
        $taxBase = $incomeSum;
        if ($regime === 'usn_income_expense') {
            $taxBase = max($incomeSum - $expenseSum, 0);
            $rate = $profile?->getRate() ?? 15;
        }
        $taxAmount = (int)($taxBase * $rate / 100);
        $contributions = 0;
        $totalToPay = max($taxAmount - $contributions, 0);
        $dueDates = [$end->modify('first day of next month')->format('Y-m-01')];
        return [
            'regime' => $regime,
            'rate' => $rate,
            'taxBase' => $taxBase,
            'taxAmount' => $taxAmount,
            'contributions' => $contributions,
            'totalToPay' => $totalToPay,
            'dueDates' => $dueDates,
        ];
    }

    private function validateDates(string $from, string $to): void
    {
        $result = $this->validator->validate([
            'from' => $from,
            'to' => $to,
        ], [
            'from' => [new Date(format: 'php:Y-m-d')],
            'to' => [new Date(format: 'php:Y-m-d')],
        ]);
        if (!$result->isValid()) {
            throw new \RuntimeException('Invalid dates');
        }
        if ($from > $to) {
            throw new InvalidDateRangeException('from > to');
        }
    }
}
