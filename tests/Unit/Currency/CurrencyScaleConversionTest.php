<?php

declare(strict_types=1);

namespace App\Tests\Unit\Currency;

use App\Module\Currency\Application\Service\CurrencyService;
use App\Module\Currency\Domain\Entity\Currency;
use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Infrastructure\Cbr\CbrRatesClientInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Tests\Unit\Currency\Support\InMemoryCurrencyRepository;
use App\Tests\Unit\Currency\Support\StaticCurrencyRateRepository;
use Codeception\Test\Unit;
use DateTimeImmutable;

/**
 * Масштаб валют в конвертации: 2/2, 2/0, 0/2, 3/2 и кросс-курс.
 */
final class CurrencyScaleConversionTest extends Unit
{
    private const DATE = '2026-09-25';

    public function testTwoDecimalPairKeepsLegacyBehaviour(): void
    {
        $service = $this->service(['USD' => ['RUB' => 9250]]);

        // 100,00 USD → 9 250,00 RUB; прежняя формула amount * rate / 100.
        $this->assertSame(925_000, $service->convert(10_000, 'USD', 'RUB', $this->date()));
        $this->assertSame(1_141_913, $service->convert(12_345, 'USD', 'RUB', $this->date()));
        $this->assertSame(925_000, $service->convert(10_000, 'usd', 'rub', $this->date()));
    }

    public function testTwoToZeroDecimalCurrency(): void
    {
        $service = $this->service(['USD' => ['JPY' => 15_000]]);

        // 100,00 USD → 1 500 000 JPY: делим на 10^2 (масштаб USD), не на 10^0.
        $this->assertSame(1_500_000, $service->convert(10_000, 'USD', 'JPY', $this->date()));
    }

    public function testZeroToTwoDecimalCurrencyViaInverseRate(): void
    {
        // Прямой JPY→RUB курс целым числом копеек невыразим; есть RUB→JPY = 15.
        $service = $this->service(['RUB' => ['JPY' => 15]]);

        // 15 000 JPY / 15 JPY за RUB = 1 000,00 RUB = 100 000 копеек.
        $this->assertSame(100_000, $service->convert(15_000, 'JPY', 'RUB', $this->date()));
    }

    public function testThreeToTwoDecimalCurrency(): void
    {
        $service = $this->service(['KWD' => ['RUB' => 30_000]]);

        // 1,500 KWD * 300,00 RUB = 450,00 RUB; делим на 10^3.
        $this->assertSame(45_000, $service->convert(1_500, 'KWD', 'RUB', $this->date()));
    }

    public function testCrossRateUsesTargetMinorUnits(): void
    {
        $service = $this->service([
            'USD' => ['RUB' => 9_250],
            'KRW' => ['RUB' => 6],
        ]);

        // 9250 / 6 = 1541,67 → 1542 KRW за 1 USD (у KRW 0 знаков).
        $this->assertSame(1_542, $service->getRate('USD', 'KRW', $this->date()));
        $this->assertSame(154_200, $service->convert(10_000, 'USD', 'KRW', $this->date()));
    }

    public function testUnknownCurrencyFallsBackToTwoMinorUnits(): void
    {
        $service = $this->service(['XXX' => ['RUB' => 500]]);

        $this->assertSame(2, $service->getMinorUnits('XXX'));
        $this->assertSame(2, $service->getMinorUnits('ZZZ'));
        $this->assertSame(50_000, $service->convert(10_000, 'XXX', 'RUB', $this->date()));
    }

    public function testMissingRateThrows(): void
    {
        $service = $this->service([]);

        $this->expectException(CurrencyRateNotAvailableException::class);
        $service->convert(100, 'USD', 'EUR', $this->date());
    }

    /**
     * @param array<string, array<string, int>> $rates
     */
    private function service(array $rates): CurrencyService
    {
        $currencies = new InMemoryCurrencyRepository(
            new Currency('RUB', 'Российский рубль', '₽', 2, sortOrder: 10),
            new Currency('USD', 'Доллар США', '$', 2, sortOrder: 20),
            new Currency('JPY', 'Японская иена', '¥', 0, sortOrder: 30),
            new Currency('KWD', 'Кувейтский динар', 'د.ك', 3, sortOrder: 40),
            new Currency('KRW', 'Южнокорейская вона', '₩', 0, sortOrder: 50),
            new Currency('XXX', 'Тестовая валюта', null, 2, sortOrder: 60),
        );

        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->method('getDefaultCurrency')->willReturn('RUB');

        return new CurrencyService(
            new StaticCurrencyRateRepository($rates),
            $currencies,
            $settings,
            $this->createMock(CbrRatesClientInterface::class),
        );
    }

    private function date(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::DATE);
    }
}
