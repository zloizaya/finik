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

namespace App\Tests\Unit\Report;

use App\Module\Currency\Domain\Entity\Currency;
use App\Module\Currency\Domain\Entity\CurrencyRate;
use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Report\Application\Service\ReportRateResolver;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Codeception\Test\Unit;
use DateTimeImmutable;

/**
 * Локальный резолвер курсов: прямой/обратный/кросс — только две записи
 * `currency_rates` вместо БД-запроса на каждую дату; редкие fallback-пары
 * уходят в CurrencyService.
 */
final class ReportRateResolverTest extends Unit
{
    public function testResolvesDirectRateFromPreload(): void
    {
        $resolver = $this->resolver(
            preload: [
                new CurrencyRate('USD', 'RUB', 9250, new DateTimeImmutable('2026-09-01')),
                new CurrencyRate('USD', 'RUB', 9500, new DateTimeImmutable('2026-09-20')),
            ],
        );

        $rate = $resolver->resolve('USD', 'RUB', new DateTimeImmutable('2026-09-10'));
        self::assertSame(['rate' => 9250, 'inverted' => false], $rate);

        $rate = $resolver->resolve('USD', 'RUB', new DateTimeImmutable('2026-09-25'));
        self::assertSame(['rate' => 9500, 'inverted' => false], $rate);
    }

    public function testResolvesInversePair(): void
    {
        $resolver = $this->resolver(
            preload: [
                new CurrencyRate('USD', 'RUB', 9250, new DateTimeImmutable('2026-09-01')),
            ],
        );

        $rate = $resolver->resolve('RUB', 'USD', new DateTimeImmutable('2026-09-10'));
        self::assertSame(['rate' => 9250, 'inverted' => true], $rate);
    }

    public function testCrossRateThroughCommonBase(): void
    {
        $resolver = $this->resolver(
            preload: [
                new CurrencyRate('EUR', 'USD', 1100, new DateTimeImmutable('2026-09-01')),
                new CurrencyRate('RUB', 'USD', 9200, new DateTimeImmutable('2026-09-01')),
            ],
            baseCurrency: 'USD',
        );

        // EUR→USD? Нет. USD→EUR? Нет. EUR→RUB через USD: (EUR/USD) * 100 / (RUB/USD)
        $rate = $resolver->resolve('EUR', 'RUB', new DateTimeImmutable('2026-09-10'));
        self::assertNotNull($rate);
        // cross = 1100 * 100 / 9200 = 11.956… → 12
        self::assertSame(['rate' => 12, 'inverted' => false], $rate);
    }

    public function testMissingRateReturnsNullAndIsCached(): void
    {
        $service = new FakeCurrencyService();
        $resolver = $this->resolver(baseCurrency: 'ZZZ', service: $service);

        self::assertNull($resolver->resolve('USD', 'ZZZ', new DateTimeImmutable('2026-09-10')));
        self::assertNull($resolver->resolve('USD', 'ZZZ', new DateTimeImmutable('2026-09-10')));
        // Fallback через сервис вызван ровно один раз на сторону (direct + inverse = 2 на первый вызов)
        self::assertSame(2, $service->calls);
    }

    public function testFallsBackToServiceForUnknownPair(): void
    {
        $service = new FakeCurrencyService();
        $service->rates['JPY:USD'] = 675;

        $resolver = $this->resolver(service: $service);

        $rate = $resolver->resolve('JPY', 'USD', new DateTimeImmutable('2026-09-10'));
        self::assertSame(['rate' => 675, 'inverted' => false], $rate);
        self::assertGreaterThanOrEqual(1, $service->calls);
    }

    /**
     * @param list<CurrencyRate> $preload
     */
    private function resolver(
        array $preload = [],
        string $baseCurrency = 'RUB',
        ?FakeCurrencyService $service = null,
    ): ReportRateResolver {
        $repository = new class($preload) implements CurrencyRateRepositoryInterface {
            /** @param list<CurrencyRate> $preload */
            public function __construct(private readonly array $preload)
            {
            }

            public function findById(int $id): ?CurrencyRate
            {
                return null;
            }

            public function findByPairAndDate(string $currency, string $baseCurrency, DateTimeImmutable $rateDate): ?CurrencyRate
            {
                return null;
            }

            public function findLatest(string $currency, string $baseCurrency, DateTimeImmutable $onOrBefore): ?CurrencyRate
            {
                return null;
            }

            public function findBaseCurrencies(string $currency, DateTimeImmutable $onOrBefore): array
            {
                return [];
            }

            /** @return list<CurrencyRate> */
            public function findPreloadRows(string $baseCurrency, DateTimeImmutable $onOrBefore): array
            {
                $currency = strtoupper($baseCurrency);

                return array_values(array_filter(
                    $this->preload,
                    static fn (CurrencyRate $row): bool =>
                        ($row->getCurrency() === $currency || $row->getBaseCurrency() === $currency)
                        && $row->getRateDate() <= $onOrBefore,
                ));
            }

            public function findPage(PaginationParams $params, ?string $currency = null, ?string $baseCurrency = null, ?DateTimeImmutable $date = null, ?string $source = null, ?int $departmentId = null): PaginatedResult
            {
                return PaginatedResult::empty($params->page, $params->perPage);
            }

            public function save(CurrencyRate $rate): void
            {
            }

            public function delete(CurrencyRate $rate): void
            {
            }

            public function deleteAll(): void
            {
            }
        };

        return new ReportRateResolver(
            $service ?? new FakeCurrencyService(),
            $repository,
            $baseCurrency,
            new DateTimeImmutable('2026-10-01'),
        );
    }
}

final class FakeCurrencyService implements CurrencyServiceInterface
{
    /** @var array<string, int> [from:to] => курс */
    public array $rates = [];

    public int $calls = 0;

    public function getRate(string $from, string $to, DateTimeImmutable $date): ?int
    {
        $this->calls++;

        return $this->rates[strtoupper($from) . ':' . strtoupper($to)] ?? null;
    }

    public function convert(int $amount, string $from, string $to, DateTimeImmutable $date): int
    {
        return $amount;
    }

    public function listRates(PaginationParams $params, ?string $currency = null, ?string $baseCurrency = null, ?DateTimeImmutable $date = null, ?string $source = null): PaginatedResult
    {
        return PaginatedResult::empty($params->page, $params->perPage);
    }

    public function saveManualRate(string $currency, string $baseCurrency, int $rate, DateTimeImmutable $rateDate): CurrencyRate
    {
        throw new \LogicException('not in test');
    }

    public function findById(int $id): ?CurrencyRate
    {
        return null;
    }

    public function updateManualRate(int $id, int $rate, ?DateTimeImmutable $rateDate = null): CurrencyRate
    {
        throw new \LogicException('not in test');
    }

    public function deleteRate(int $id): void
    {
    }

    public function importCbrRates(DateTimeImmutable $date): array
    {
        return [];
    }

    public function listCurrencies(bool $onlyActive = false): array
    {
        return [];
    }

    public function findCurrency(string $code): ?Currency
    {
        return null;
    }

    public function createCurrency(
        string $code,
        string $name,
        ?string $symbol = null,
        int $minorUnits = 2,
        bool $isActive = true,
        int $sortOrder = 0,
    ): Currency {
        throw new \LogicException('not in test');
    }

    public function updateCurrency(string $code, array $data): Currency
    {
        throw new \LogicException('not in test');
    }

    public function deleteCurrency(string $code): void
    {
        throw new \LogicException('not in test');
    }

    public function listCodes(): array
    {
        return [];
    }

    public function getMinorUnits(string $code): int
    {
        return 2;
    }
}
