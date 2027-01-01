<?php

declare(strict_types=1);

namespace App\Tests\Unit\Currency;

use App\Module\Currency\Application\Service\CurrencyService;
use App\Module\Currency\Domain\Entity\Currency;
use App\Module\Currency\Domain\Exception\CurrencyValidationException;
use App\Module\Currency\Infrastructure\Cbr\CbrRatesClientInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Tests\Unit\Currency\Support\InMemoryCurrencyRepository;
use App\Tests\Unit\Currency\Support\StaticCurrencyRateRepository;
use Codeception\Test\Unit;
use DateTimeImmutable;

/**
 * Импорт ЦБ не должен падать на валютах, которых нет в справочнике.
 */
final class CurrencyCbrImportTest extends Unit
{
    public function testUnknownCbrCurrencyIsSkipped(): void
    {
        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->method('getDefaultCurrency')->willReturn('RUB');

        $client = new class implements CbrRatesClientInterface {
            public function fetch(DateTimeImmutable $date): array
            {
                return [
                    ['currency' => 'USD', 'nominal' => 1, 'value' => 92.5],
                    ['currency' => 'EUR', 'nominal' => 1, 'value' => 100.1],
                    ['currency' => 'AUD', 'nominal' => 1, 'value' => 56.77],
                ];
            }
        };

        $rates = new StaticCurrencyRateRepository();
        $service = new CurrencyService(
            $rates,
            new InMemoryCurrencyRepository(
                new Currency('RUB', 'Российский рубль', '₽', 2, sortOrder: 10),
                new Currency('USD', 'Доллар США', '$', 2, sortOrder: 20),
                new Currency('EUR', 'Евро', '€', 2, sortOrder: 30),
            ),
            $settings,
            $client,
        );

        $result = $service->importCbrRates(new DateTimeImmutable('2026-11-13'));

        $this->assertSame(2, $result['imported']);
        $this->assertSame(1, $result['skipped']);
        $this->assertCount(2, $rates->saved);
    }

    public function testNominalCurrencyIsConvertedPerUnit(): void
    {
        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->method('getDefaultCurrency')->willReturn('RUB');

        $client = new class implements CbrRatesClientInterface {
            public function fetch(DateTimeImmutable $date): array
            {
                return [
                    ['currency' => 'USD', 'nominal' => 1, 'value' => 92.5],
                    ['currency' => 'JPY', 'nominal' => 100, 'value' => 60.0],
                    ['currency' => 'KWD', 'nominal' => 10, 'value' => 295.0],
                ];
            }
        };

        $rates = new StaticCurrencyRateRepository();
        $service = new CurrencyService(
            $rates,
            new InMemoryCurrencyRepository(
                new Currency('RUB', 'Российский рубль', '₽', 2, sortOrder: 10),
                new Currency('USD', 'Доллар США', '$', 2, sortOrder: 20),
                new Currency('JPY', 'Японская иена', '¥', 0, sortOrder: 120),
                new Currency('KWD', 'Кувейтский динар', 'د.ك', 3, sortOrder: 130),
            ),
            $settings,
            $client,
        );

        $result = $service->importCbrRates(new DateTimeImmutable('2026-11-13'));

        $this->assertSame(3, $result['imported']);
        $this->assertSame(0, $result['skipped']);
        $ratesByCode = [];
        foreach ($rates->saved as $rate) {
            $ratesByCode[$rate->getCurrency()] = $rate->getRate();
        }
        // JPY: 60 ₽ за 100 иен → 60 копеек за 1 иену (minorUnits 0).
        $this->assertSame(60, $ratesByCode['JPY'] ?? null);
        // KWD: 295 ₽ за 10 динаров → 2950 копеек за 1 динар.
        $this->assertSame(2950, $ratesByCode['KWD'] ?? null);
        $this->assertSame(9250, $ratesByCode['USD'] ?? null);
    }

    public function testMissingBaseCurrencyFailsBeforeFetch(): void
    {
        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->method('getDefaultCurrency')->willReturn('RUB');

        $client = $this->createMock(CbrRatesClientInterface::class);
        $client->expects($this->never())->method('fetch');

        $service = new CurrencyService(
            new StaticCurrencyRateRepository(),
            new InMemoryCurrencyRepository(
                new Currency('USD', 'Доллар США', '$', 2, sortOrder: 20),
            ),
            $settings,
            $client,
        );

        $this->expectException(CurrencyValidationException::class);
        $this->expectExceptionMessage('Base currency RUB does not exist or is inactive.');
        $service->importCbrRates(new DateTimeImmutable('2026-11-13'));
    }
}
