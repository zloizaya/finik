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

namespace App\Module\Currency\Application\Service;

use App\Module\Currency\Domain\Entity\Currency;
use App\Module\Currency\Domain\Entity\CurrencyRate;
use App\Module\Currency\Domain\Exception\CurrencyInUseException;
use App\Module\Currency\Domain\Exception\CurrencyNotFoundException;
use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Domain\Exception\CurrencyRateNotFoundException;
use App\Module\Currency\Domain\Exception\CurrencyValidationException;
use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Module\Currency\Domain\Repository\CurrencyRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Currency\Infrastructure\Cbr\CbrRatesClientInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;

use function array_intersect;
use function array_key_exists;
use function array_values;
use function is_string;
use function mb_strlen;
use function preg_match;
use function round;
use function strtoupper;
use function trim;

final readonly class CurrencyService implements CurrencyServiceInterface
{
    public function __construct(
        private CurrencyRateRepositoryInterface $rateRepository,
        private CurrencyRepositoryInterface $currencyRepository,
        private SettingsServiceInterface $settingsService,
        private CbrRatesClientInterface $cbrClient,
    ) {
    }

    public function getRate(string $from, string $to, DateTimeImmutable $date): ?int
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return null;
        }

        $direct = $this->rateRepository->findLatest($from, $to, $date);
        if ($direct !== null) {
            return $direct->getRate();
        }

        return $this->crossRate($from, $to, $date, $this->getMinorUnits($to));
    }

    /**
     * Пересчитывает сумму из минорных единиц одной валюты в другую.
     *
     * Курс хранится в минорных единицах базовой валюты на одну major-единицу
     * котируемой, поэтому для валют с разным масштабом (JPY — 0, KWD — 3)
     * делить нужно на 10^fromMinorUnits, а не на фиксированные 100.
     * Обратный курс умножает на 10^toMinorUnits по той же причине.
     * Для двухзначных валют формулы совпадают с прежними.
     */
    public function convert(int $amount, string $from, string $to, DateTimeImmutable $date): int
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return $amount;
        }

        $rate = $this->getRate($from, $to, $date);
        if ($rate !== null) {
            return Rounding::halfUp($amount * $rate, self::minorFactor($this->getMinorUnits($from)));
        }

        $inverse = $this->getRate($to, $from, $date);
        if ($inverse !== null) {
            return Rounding::halfUp($amount * self::minorFactor($this->getMinorUnits($to)), $inverse);
        }

        throw CurrencyRateNotAvailableException::forPair($from, $to, $date->format('Y-m-d'));
    }

    public function listCurrencies(bool $onlyActive = false): array
    {
        return $this->currencyRepository->findAll($onlyActive);
    }

    public function findCurrency(string $code): ?Currency
    {
        return $this->currencyRepository->findByCode(strtoupper(trim($code)));
    }

    public function createCurrency(
        string $code,
        string $name,
        ?string $symbol = null,
        int $minorUnits = 2,
        bool $isActive = true,
        int $sortOrder = 0,
    ): Currency {
        $code = strtoupper(trim($code));
        $this->assertCode($code);
        $this->assertName($name);
        $this->assertMinorUnits($minorUnits);
        $symbol = $this->normalizeSymbol($symbol);

        if ($this->currencyRepository->existsByCode($code)) {
            throw CurrencyValidationException::alreadyExists($code);
        }

        $currency = new Currency($code, $name, $symbol, $minorUnits, $isActive, $sortOrder);
        $this->currencyRepository->save($currency);

        return $currency;
    }

    public function updateCurrency(string $code, array $data): Currency
    {
        $currency = $this->currencyRepository->findByCode(strtoupper(trim($code)))
            ?? throw CurrencyNotFoundException::forCode($code);

        if (array_key_exists('code', $data)) {
            throw CurrencyValidationException::immutableCode();
        }

        if (array_key_exists('name', $data)) {
            $this->assertName($data['name']);
            $currency->changeName($data['name']);
        }
        if (array_key_exists('symbol', $data)) {
            $currency->changeSymbol($this->normalizeSymbol($data['symbol']));
        }
        if (array_key_exists('minorUnits', $data)) {
            $this->assertMinorUnits($data['minorUnits']);
            $currency->changeMinorUnits($data['minorUnits']);
        }
        if (array_key_exists('isActive', $data)) {
            $currency->setActive($data['isActive']);
        }
        if (array_key_exists('sortOrder', $data)) {
            $currency->changeSortOrder($data['sortOrder']);
        }

        $this->currencyRepository->save($currency);

        return $currency;
    }

    public function deleteCurrency(string $code): void
    {
        $currency = $this->currencyRepository->findByCode(strtoupper(trim($code)))
            ?? throw CurrencyNotFoundException::forCode($code);

        $usageCount = $this->currencyRepository->countUsage($currency->getCode());
        if ($usageCount > 0) {
            throw CurrencyInUseException::forCode($currency->getCode(), $usageCount);
        }

        $this->currencyRepository->delete($currency);
    }

    public function listCodes(): array
    {
        $default = strtoupper(trim($this->settingsService->getDefaultCurrency()));
        if ($default === '') {
            $default = 'RUB';
        }

        $result = [];
        foreach ($this->currencyRepository->findAll(true) as $currency) {
            $result[] = [
                'code' => $currency->getCode(),
                'name' => $currency->getName(),
                'symbol' => $currency->getSymbol(),
                'minorUnits' => $currency->getMinorUnits(),
                'isDefault' => $currency->getCode() === $default,
            ];
        }

        return $result;
    }

    public function getMinorUnits(string $code): int
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return 2;
        }

        return $this->currencyRepository->findByCode($code)?->getMinorUnits() ?? 2;
    }

    public function listRates(
        PaginationParams $params,
        ?string $currency = null,
        ?string $baseCurrency = null,
        ?DateTimeImmutable $date = null,
        ?string $source = null,
    ): PaginatedResult {
        return $this->rateRepository->findPage($params, $currency, $baseCurrency, $date, $source);
    }

    public function saveManualRate(
        string $currency,
        string $baseCurrency,
        int $rate,
        DateTimeImmutable $rateDate,
    ): CurrencyRate {
        if ($rate <= 0) {
            throw CurrencyRateNotAvailableException::forPair(
                strtoupper($currency),
                strtoupper($baseCurrency),
                $rateDate->format('Y-m-d'),
            );
        }

        return $this->upsert($currency, $baseCurrency, $rate, $rateDate, CurrencyRate::SOURCE_MANUAL);
    }

    public function findById(int $id): ?CurrencyRate
    {
        return $this->rateRepository->findById($id);
    }

    public function updateManualRate(int $id, int $rate, ?DateTimeImmutable $rateDate = null): CurrencyRate
    {
        $entity = $this->rateRepository->findById($id);
        if ($entity === null) {
            throw CurrencyRateNotFoundException::forId($id);
        }

        if ($rate <= 0) {
            throw CurrencyRateNotAvailableException::forPair(
                $entity->getCurrency(),
                $entity->getBaseCurrency(),
                $entity->getRateDate()->format('Y-m-d'),
            );
        }

        $entity->changeRate($rate);
        if ($rateDate !== null) {
            $entity->changeRateDate($rateDate);
        }
        $this->rateRepository->save($entity);

        return $entity;
    }

    public function deleteRate(int $id): void
    {
        $entity = $this->rateRepository->findById($id);
        if ($entity === null) {
            throw CurrencyRateNotFoundException::forId($id);
        }

        $this->rateRepository->delete($entity);
    }

    public function importCbrRates(DateTimeImmutable $date): array
    {
        $baseCurrency = strtoupper(trim($this->settingsService->getDefaultCurrency()));
        $base = $this->currencyRepository->findByCode($baseCurrency);
        if ($base === null || !$base->isActive()) {
            throw CurrencyValidationException::baseCurrencyNotAvailable($baseCurrency);
        }

        $valutes = $this->cbrClient->fetch($date);
        $baseMinorUnits = $this->getMinorUnits($baseCurrency);

        $imported = 0;
        $skipped = 0;

        foreach ($valutes as $valute) {
            $currency = $valute['currency'];
            $nominal = $valute['nominal'];

            if ($currency === $baseCurrency || $nominal <= 0) {
                $skipped++;
                continue;
            }

            // ЦБ публикует больше валют, чем ведётся в справочнике. Курс
            // неизвестной валюты не сохраняем: currency_rates.currency
            // ссылается на currencies.code, и вставка упала бы по FK.
            if (!$this->currencyRepository->existsByCode($currency)) {
                $skipped++;
                continue;
            }

            // ЦБ приходит float («60,1234» за nominal единиц валюты) —
            // конвертация в минорные единицы курса за одну единицу валюты,
            // не денежная сумма. Для JPY (nominal=100) делим на номинал,
            // иначе курс и суммы разъедутся в 100 раз.
            $rate = (int) round($valute['value'] * self::minorFactor($baseMinorUnits) / $nominal);
            if ($rate <= 0) {
                $skipped++;
                continue;
            }

            $this->upsert($currency, $baseCurrency, $rate, $date, CurrencyRate::SOURCE_CBR);
            $imported++;
        }

        return [
            'date' => $date->format('Y-m-d'),
            'baseCurrency' => $baseCurrency,
            'imported' => $imported,
            'skipped' => $skipped,
            'source' => CurrencyRate::SOURCE_CBR,
        ];
    }

    /**
     * Курс через общую базовую валюту: USD→RUB и EUR→RUB дают USD→EUR.
     *
     * Курсы обеих пар выражены в минорных единицах общей базы, поэтому при
     * делении они сокращаются; результат нужно перевести в минорные единицы
     * целевой валюты (`10^toMinorUnits`), иначе для JPY/KWD кросс-курс
     * разъедется в 100 раз.
     */
    private function crossRate(string $from, string $to, DateTimeImmutable $date, int $toMinorUnits): ?int
    {
        $fromBases = $this->rateRepository->findBaseCurrencies($from, $date);
        $toBases = $this->rateRepository->findBaseCurrencies($to, $date);
        $commonBases = array_values(array_intersect($fromBases, $toBases));

        foreach ($commonBases as $base) {
            $fromRate = $this->rateRepository->findLatest($from, $base, $date);
            $toRate = $this->rateRepository->findLatest($to, $base, $date);

            if ($fromRate === null || $toRate === null || $toRate->getRate() <= 0) {
                continue;
            }

            $rate = Rounding::halfUp(
                $fromRate->getRate() * self::minorFactor($toMinorUnits),
                $toRate->getRate(),
            );
            if ($rate > 0) {
                return $rate;
            }
        }

        return null;
    }

    private static function minorFactor(int $minorUnits): int
    {
        return match ($minorUnits) {
            0 => 1,
            1 => 10,
            2 => 100,
            3 => 1000,
            4 => 10000,
            default => 1,
        };
    }

    private function assertCode(string $code): void
    {
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw CurrencyValidationException::invalidField('code');
        }
    }

    private function assertName(mixed $name): void
    {
        if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 128) {
            throw CurrencyValidationException::invalidField('name');
        }
    }

    private function assertMinorUnits(int $minorUnits): void
    {
        if ($minorUnits < 0 || $minorUnits > 4) {
            throw CurrencyValidationException::invalidField('minor_units');
        }
    }

    private function normalizeSymbol(mixed $symbol): ?string
    {
        if ($symbol === null) {
            return null;
        }
        if (!is_string($symbol)) {
            throw CurrencyValidationException::invalidField('symbol');
        }

        $symbol = trim($symbol);
        if ($symbol === '') {
            return null;
        }
        if (mb_strlen($symbol) > 8) {
            throw CurrencyValidationException::invalidField('symbol');
        }

        return $symbol;
    }

    private function upsert(
        string $currency,
        string $baseCurrency,
        int $rate,
        DateTimeImmutable $rateDate,
        string $source,
    ): CurrencyRate {
        $existing = $this->rateRepository->findByPairAndDate($currency, $baseCurrency, $rateDate);

        if ($existing !== null) {
            $existing->changeRate($rate);
            $existing->changeSource($source);
            $this->rateRepository->save($existing);

            return $existing;
        }

        $entity = new CurrencyRate($currency, $baseCurrency, $rate, $rateDate, $source);
        $this->rateRepository->save($entity);

        return $entity;
    }
}
