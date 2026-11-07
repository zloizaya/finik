<?php

declare(strict_types=1);

namespace App\Module\Fund\Domain\Service;

use App\Module\Fund\Domain\Entity\FundAllocation;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;

use function is_int;
use function is_numeric;
use function max;
use function min;
use function str_contains;
use function str_pad;
use function str_starts_with;
use function substr;
use function trim;

/**
 * Чистые расчёты по фондам: остаток, конвертация и свободные деньги.
 */
final readonly class FundBalanceCalculator
{
    /**
     * Остаток фонда: сумма проводок на дату включительно.
     *
     * @param iterable<FundAllocation> $allocations
     */
    public function balanceAtDate(iterable $allocations, DateTimeImmutable $asOf): int
    {
        $balance = 0;

        foreach ($allocations as $allocation) {
            if ($allocation->getDate() <= $asOf) {
                $balance += $allocation->getAmount();
            }
        }

        return $balance;
    }

    /**
     * Конвертация суммы в базовую валюту.
     *
     * @param callable(string, string, DateTimeImmutable): (array{rate: int, inverted: bool}|null) $rateResolver
     * @return array{amount: int, warning: bool}
     */
    public function convertToBase(
        int $amount,
        string $currency,
        string $baseCurrency,
        DateTimeImmutable $asOf,
        callable $rateResolver,
    ): array {
        if ($currency === $baseCurrency) {
            return ['amount' => $amount, 'warning' => false];
        }

        $resolved = $rateResolver($currency, $baseCurrency, $asOf);

        if ($resolved === null || $resolved['rate'] <= 0) {
            return ['amount' => 0, 'warning' => true];
        }

        $converted = $resolved['inverted']
            ? Rounding::halfUp($amount * 100, $resolved['rate'])
            : Rounding::halfUp($amount * $resolved['rate'], 100);

        return ['amount' => $converted, 'warning' => false];
    }

    public function freeCash(int $total, int $allocated): int
    {
        return $total - $allocated;
    }

    public function progressPercent(int $balance, ?int $targetAmount): ?int
    {
        if ($targetAmount === null || $targetAmount <= 0) {
            return null;
        }

        $percent = Rounding::halfUp($balance * 100, $targetAmount);

        return max(0, min(100, $percent));
    }

    /**
     * Доля резерва в промилле. Поддерживает как `0.3`, так и `300`.
     */
    public function safetyRatioPermille(int|string $raw): int
    {
        if (is_int($raw)) {
            return max(1, min(1000, $raw));
        }

        $value = trim($raw);

        if ($value === '' || !is_numeric($value) || str_starts_with($value, '-')) {
            return 300;
        }

        if (str_contains($value, '.')) {
            $parts = explode('.', $value, 2);
            $whole = $parts[0] ?? '0';
            $fraction = $parts[1] ?? '';
            $fraction = str_pad(substr($fraction, 0, 3), 3, '0');

            return max(1, min(1000, (int) $whole * 1000 + (int) $fraction));
        }

        return max(1, min(1000, (int) $value));
    }
}
