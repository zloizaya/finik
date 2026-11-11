<?php

declare(strict_types=1);

namespace App\Tests\Unit\Currency\Support;

use App\Module\Currency\Domain\Entity\Currency;
use App\Module\Currency\Domain\Repository\CurrencyRepositoryInterface;

use function array_values;
use function strtoupper;
use function usort;

/**
 * In-memory справочник валют для Unit-тестов без БД.
 */
final class InMemoryCurrencyRepository implements CurrencyRepositoryInterface
{
    /** @var array<string, Currency> */
    private array $currencies = [];

    /** @var array<string, int> */
    public array $usage = [];

    public function __construct(Currency ...$currencies)
    {
        foreach ($currencies as $currency) {
            $this->currencies[$currency->getCode()] = $currency;
        }
    }

    public function findByCode(string $code): ?Currency
    {
        return $this->currencies[strtoupper($code)] ?? null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $items = array_values($this->currencies);
        if ($onlyActive) {
            $items = array_values(array_filter(
                $items,
                static fn (Currency $currency): bool => $currency->isActive(),
            ));
        }

        usort(
            $items,
            static fn (Currency $left, Currency $right): int => [$left->getSortOrder(), $left->getCode()]
                <=> [$right->getSortOrder(), $right->getCode()],
        );

        return $items;
    }

    public function existsByCode(string $code): bool
    {
        return isset($this->currencies[strtoupper($code)]);
    }

    public function countUsage(string $code): int
    {
        return $this->usage[strtoupper($code)] ?? 0;
    }

    public function isInUse(string $code): bool
    {
        return $this->countUsage($code) > 0;
    }

    public function save(Currency $currency): void
    {
        $this->currencies[$currency->getCode()] = $currency;
    }

    public function delete(Currency $currency): void
    {
        unset($this->currencies[$currency->getCode()]);
    }
}
