<?php

declare(strict_types=1);

namespace App\Tests\Unit\Currency;

use App\Module\Currency\Application\Service\CurrencyService;
use App\Module\Currency\Domain\Entity\Currency;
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

        $service = new CurrencyService(
            new StaticCurrencyRateRepository(),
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
    }
}
