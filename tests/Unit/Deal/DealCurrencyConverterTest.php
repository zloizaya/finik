<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Deal\Application\Service\DealCurrencyConverter;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use Codeception\Test\Unit;

final class DealCurrencyConverterTest extends Unit
{
    public function testCrmCurrencyOverridesGlobalDefault(): void
    {
        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->method('get')->with(SettingKey::CrmDefaultCurrency->value)->willReturn('USD');
        $settings->method('getDefaultCurrency')->willReturn('RUB');

        $converter = new DealCurrencyConverter($settings, $this->createMock(CurrencyServiceInterface::class));

        $this->assertSame('USD', $converter->getDefaultCurrency());
    }

    public function testEmptyCrmCurrencyFallsBackToGlobalDefault(): void
    {
        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->method('get')->with(SettingKey::CrmDefaultCurrency->value)->willReturn('');
        $settings->method('getDefaultCurrency')->willReturn('EUR');

        $converter = new DealCurrencyConverter($settings, $this->createMock(CurrencyServiceInterface::class));

        $this->assertSame('EUR', $converter->getDefaultCurrency());
    }

    public function testSameCurrencyReturnsAmountAndMissingRateReturnsNull(): void
    {
        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->method('get')->willReturn('');
        $settings->method('getDefaultCurrency')->willReturn('RUB');

        $currencyService = $this->createMock(CurrencyServiceInterface::class);
        $currencyService->method('convert')
            ->willThrowException(CurrencyRateNotAvailableException::forPair('USD', 'RUB', '2026-11-10'));

        $converter = new DealCurrencyConverter($settings, $currencyService);

        $this->assertSame(12_34, $converter->convertToDefault(12_34, 'RUB'));

        $missingRates = [];
        $this->assertNull($converter->convertToDefault(12_34, 'USD', $missingRates));
        $this->assertSame(['USD'], $missingRates);
    }
}
