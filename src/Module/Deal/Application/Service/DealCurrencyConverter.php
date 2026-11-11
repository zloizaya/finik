<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Deal\Domain\Service\DealCurrencyConverterInterface;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use DateTimeImmutable;

use function in_array;
use function strtoupper;
use function trim;

final class DealCurrencyConverter implements DealCurrencyConverterInterface
{
    public function __construct(
        private readonly SettingsServiceInterface $settingsService,
        private readonly CurrencyServiceInterface $currencyService,
    ) {
    }

    public function getDefaultCurrency(): string
    {
        $crmCurrency = strtoupper(trim((string) $this->settingsService->get(SettingKey::CrmDefaultCurrency->value)));
        if ($crmCurrency !== '') {
            return $crmCurrency;
        }

        $currency = strtoupper(trim($this->settingsService->getDefaultCurrency()));

        return $currency === '' ? SettingKey::DEFAULT_CURRENCY : $currency;
    }

    public function convertToDefault(int $amount, string $from, ?array &$missingRates = null): ?int
    {
        $from = strtoupper(trim($from));
        $to = $this->getDefaultCurrency();

        if ($from === $to) {
            return $amount;
        }

        try {
            return $this->currencyService->convert($amount, $from, $to, new DateTimeImmutable('today'));
        } catch (CurrencyRateNotAvailableException) {
            if ($missingRates !== null && !in_array($from, $missingRates, true)) {
                $missingRates[] = $from;
            }

            return null;
        }
    }
}
