<?php

declare(strict_types=1);

namespace App\Tests\Unit\Currency\Support;

use App\Module\Currency\Domain\Entity\CurrencyRate;
use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

use function array_keys;
use function strtoupper;

/**
 * Курсы в памяти: `rates[from][base] = rate` (минорные единицы базы
 * на одну major-единицу `from`). Достаточно для проверки прямого,
 * обратного и кросс-курса без БД.
 */
final class StaticCurrencyRateRepository implements CurrencyRateRepositoryInterface
{
    /** @var list<CurrencyRate> */
    public array $saved = [];

    /** @param array<string, array<string, int>> $rates */
    public function __construct(private array $rates = [])
    {
    }

    public function findById(int $id): ?CurrencyRate
    {
        return null;
    }

    public function findByPairAndDate(
        string $currency,
        string $baseCurrency,
        DateTimeImmutable $rateDate,
    ): ?CurrencyRate {
        return $this->findLatest($currency, $baseCurrency, $rateDate);
    }

    public function findLatest(
        string $currency,
        string $baseCurrency,
        DateTimeImmutable $onOrBefore,
    ): ?CurrencyRate {
        $currency = strtoupper($currency);
        $baseCurrency = strtoupper($baseCurrency);
        $rate = $this->rates[$currency][$baseCurrency] ?? null;

        return $rate === null
            ? null
            : new CurrencyRate($currency, $baseCurrency, $rate, $onOrBefore);
    }

    public function findBaseCurrencies(string $currency, DateTimeImmutable $onOrBefore): array
    {
        return array_keys($this->rates[strtoupper($currency)] ?? []);
    }

    public function findPreloadRows(string $baseCurrency, DateTimeImmutable $onOrBefore): array
    {
        return [];
    }

    public function findPage(
        PaginationParams $params,
        ?string $currency = null,
        ?string $baseCurrency = null,
        ?DateTimeImmutable $date = null,
        ?string $source = null,
    ): PaginatedResult {
        return PaginatedResult::empty($params->page, $params->perPage);
    }

    public function save(CurrencyRate $rate): void
    {
        $this->saved[] = $rate;
        $this->rates[$rate->getCurrency()][$rate->getBaseCurrency()] = $rate->getRate();
    }

    public function delete(CurrencyRate $rate): void
    {
    }

    public function deleteAll(): void
    {
    }
}
