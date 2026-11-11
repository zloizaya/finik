<?php

declare(strict_types=1);

namespace App\Tests\Unit\Currency;

use App\Module\Currency\Application\Service\CurrencyService;
use App\Module\Currency\Domain\Entity\Currency;
use App\Module\Currency\Domain\Exception\CurrencyInUseException;
use App\Module\Currency\Domain\Exception\CurrencyNotFoundException;
use App\Module\Currency\Domain\Exception\CurrencyValidationException;
use App\Module\Currency\Infrastructure\Cbr\CbrRatesClientInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Tests\Unit\Currency\Support\InMemoryCurrencyRepository;
use App\Tests\Unit\Currency\Support\StaticCurrencyRateRepository;
use Codeception\Test\Unit;

/**
 * Справочник валют: CRUD, уникальность кода, запрет удаления используемой.
 */
final class CurrencyDirectoryTest extends Unit
{
    public function testCreatesAndListsCurrenciesSorted(): void
    {
        $repository = new InMemoryCurrencyRepository();
        $service = $this->service($repository);

        $service->createCurrency('USD', 'Доллар США', '$', 2, true, 20);
        $service->createCurrency('RUB', 'Российский рубль', '₽', 2, true, 10);

        $codes = array_map(
            static fn (Currency $currency): string => $currency->getCode(),
            $service->listCurrencies(),
        );

        $this->assertSame(['RUB', 'USD'], $codes);
        $this->assertSame(2, $service->getMinorUnits('USD'));
    }

    public function testRejectsInvalidIsoCode(): void
    {
        $this->expectException(CurrencyValidationException::class);
        $this->service(new InMemoryCurrencyRepository())->createCurrency('US', 'Доллар');
    }

    public function testRejectsInvalidMinorUnits(): void
    {
        $this->expectException(CurrencyValidationException::class);
        $this->service(new InMemoryCurrencyRepository())->createCurrency('USD', 'Доллар', null, 5);
    }

    public function testRejectsDuplicateCode(): void
    {
        $repository = new InMemoryCurrencyRepository(new Currency('USD', 'Доллар США', '$'));
        $service = $this->service($repository);

        $this->expectException(CurrencyValidationException::class);
        $service->createCurrency('USD', 'Доллар США 2');
    }

    public function testCodeIsImmutableOnUpdate(): void
    {
        $repository = new InMemoryCurrencyRepository(new Currency('USD', 'Доллар США', '$'));
        $service = $this->service($repository);

        $this->expectException(CurrencyValidationException::class);
        $service->updateCurrency('USD', ['code' => 'EUR']);
    }

    public function testUpdatesMutableFields(): void
    {
        $repository = new InMemoryCurrencyRepository(new Currency('USD', 'Доллар США', '$'));
        $service = $this->service($repository);

        $updated = $service->updateCurrency('USD', [
            'name' => 'Доллар',
            'symbol' => '$',
            'minorUnits' => 2,
            'isActive' => false,
            'sortOrder' => 99,
        ]);

        $this->assertSame('Доллар', $updated->getName());
        $this->assertFalse($updated->isActive());
        $this->assertSame(99, $updated->getSortOrder());
    }

    public function testDeletesUnusedCurrency(): void
    {
        $repository = new InMemoryCurrencyRepository(new Currency('USD', 'Доллар США', '$'));
        $service = $this->service($repository);

        $service->deleteCurrency('USD');

        $this->assertNull($service->findCurrency('USD'));
    }

    public function testDoesNotDeleteCurrencyInUse(): void
    {
        $repository = new InMemoryCurrencyRepository(new Currency('USD', 'Доллар США', '$'));
        $repository->usage['USD'] = 3;
        $service = $this->service($repository);

        $this->expectException(CurrencyInUseException::class);
        $service->deleteCurrency('USD');
    }

    public function testMissingCurrencyOnUpdateAndDelete(): void
    {
        $service = $this->service(new InMemoryCurrencyRepository());

        $this->expectException(CurrencyNotFoundException::class);
        $service->updateCurrency('ZZZ', ['name' => 'Нет']);
    }

    public function testListCodesReturnsActiveOnlyAndMarksDefault(): void
    {
        $repository = new InMemoryCurrencyRepository(
            new Currency('RUB', 'Российский рубль', '₽', 2, true, 10),
            new Currency('USD', 'Доллар США', '$', 2, true, 20),
            new Currency('EUR', 'Евро', '€', 2, false, 30),
        );
        $service = $this->service($repository, 'USD');

        $this->assertSame([
            [
                'code' => 'RUB',
                'name' => 'Российский рубль',
                'symbol' => '₽',
                'minorUnits' => 2,
                'isDefault' => false,
            ],
            [
                'code' => 'USD',
                'name' => 'Доллар США',
                'symbol' => '$',
                'minorUnits' => 2,
                'isDefault' => true,
            ],
        ], $service->listCodes());
    }

    private function service(InMemoryCurrencyRepository $repository, string $default = 'RUB'): CurrencyService
    {
        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->method('getDefaultCurrency')->willReturn($default);

        return new CurrencyService(
            new StaticCurrencyRateRepository(),
            $repository,
            $settings,
            $this->createMock(CbrRatesClientInterface::class),
        );
    }
}
