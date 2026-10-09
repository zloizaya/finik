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

use App\Module\Currency\Domain\Entity\CurrencyRate;
use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Domain\Exception\CurrencyRateNotFoundException;
use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Currency\Infrastructure\Cbr\CbrRatesClientInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;

use function array_intersect;
use function array_values;
use function round;
use function strtoupper;

final readonly class CurrencyService implements CurrencyServiceInterface
{
    /** Минорных единиц в одной major-единице (копейки в рубле). */
    private const MINOR_UNITS = 100;

    public function __construct(
        private CurrencyRateRepositoryInterface $rateRepository,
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

        return $this->crossRate($from, $to, $date);
    }

    /**
     * Пересчитывает сумму из минорных единиц одной валюты в другую.
     *
     * Прямой курс (или кросс-курс через общую базу) применяется как
     * `amount * rate / 100`. Если курс известен только в обратном направлении,
     * используется обратная формула `amount * 100 / rate` — это сохраняет
     * точность для «слабых» валют, где целочисленный обратный курс невыразим.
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
            return Rounding::halfUp($amount * $rate, self::MINOR_UNITS);
        }

        $inverse = $this->getRate($to, $from, $date);
        if ($inverse !== null) {
            return Rounding::halfUp($amount * self::MINOR_UNITS, $inverse);
        }

        throw CurrencyRateNotAvailableException::forPair($from, $to, $date->format('Y-m-d'));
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
        $baseCurrency = $this->settingsService->getDefaultCurrency();
        $valutes = $this->cbrClient->fetch($date);

        $imported = 0;
        $skipped = 0;

        foreach ($valutes as $valute) {
            $currency = $valute['currency'];

            if ($currency === $baseCurrency || $valute['nominal'] !== 1) {
                $skipped++;
                continue;
            }

            // Курс ЦБ приходит float («60,1234») — конвертация в минорные
            // единицы курса, не денежная сумма.
            $rate = (int) round($valute['value'] * self::MINOR_UNITS);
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
     */
    private function crossRate(string $from, string $to, DateTimeImmutable $date): ?int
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

            $rate = Rounding::halfUp($fromRate->getRate() * self::MINOR_UNITS, $toRate->getRate());
            if ($rate > 0) {
                return $rate;
            }
        }

        return null;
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
