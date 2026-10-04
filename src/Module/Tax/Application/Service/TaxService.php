<?php

declare(strict_types=1);

namespace App\Module\Tax\Application\Service;

use App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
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
        $transactions = $this->transactionRepository->findByPeriod($start, $end);
        $incomeSum = $this->sumByType($transactions, 'income');
        $expensesSum = $this->sumByType($transactions, 'expense');
        $regime = $profile?->getRegime()->value ?? 'usn_income';
        $rate = $profile?->getRate() ?? 6;
        $taxBase = $incomeSum;
        if ($regime === 'usn_income_expense') {
            $taxBase = max($incomeSum - $expensesSum, 0);
            $rate = $profile?->getRate() ?? 15;
        }
        $taxAmount = self::percentage($taxBase, $rate);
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

    /**
     * Процент от целого числа копеек, округление half-up (как в НДС).
     *
     * Float-деление здесь недопустимо: суммы хранятся в копейках, а `(int)` от
     * float отбрасывает дробную часть вниз и теряет точность на больших базах.
     */
    private static function percentage(int $amount, int $percent): int
    {
        $sign = $amount < 0 ? -1 : 1;
        $abs = abs($amount);
        return $sign * intdiv($abs * $percent * 2 + 100, 200);
    }

    /**
     * Сумма операций заданного типа за период. Переводы (`transfer`) в налоговую
     * базу не попадают, поэтому фильтруем явно.
     *
     * @param list<Transaction> $transactions
     */
    private function sumByType(array $transactions, string $type): int
    {
        $sum = 0;
        foreach ($transactions as $transaction) {
            if ($transaction->getType() === $type) {
                $sum += $transaction->getAmount();
            }
        }

        return $sum;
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
            throw new \RuntimeException('from > to');
        }
    }
}
