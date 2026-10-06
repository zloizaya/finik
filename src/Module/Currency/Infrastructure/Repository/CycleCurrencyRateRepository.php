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

namespace App\Module\Currency\Infrastructure\Repository;

use App\Module\Currency\Domain\Entity\CurrencyRate;
use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleCurrencyRateRepository extends AbstractCycleRepository implements CurrencyRateRepositoryInterface
{
    protected function entityClass(): string
    {
        return CurrencyRate::class;
    }

    public function findById(int $id): ?CurrencyRate
    {
        $rate = $this->repository()->findByPK($id);

        return $rate instanceof CurrencyRate ? $rate : null;
    }

    public function findByPairAndDate(
        string $currency,
        string $baseCurrency,
        DateTimeImmutable $rateDate,
    ): ?CurrencyRate {
        /** @var Select<CurrencyRate> $select */
        $select = $this->repository()
            ->select()
            ->where('currency', strtoupper($currency))
            ->andWhere('base_currency', strtoupper($baseCurrency))
            ->andWhere('rate_date', $rateDate)
            ->orderBy('id', 'ASC')
            ->limit(1);

        /** @var list<CurrencyRate> $rates */
        $rates = iterator_to_array($select->fetchAll(), false);

        return $rates[0] ?? null;
    }

    public function findLatest(
        string $currency,
        string $baseCurrency,
        DateTimeImmutable $onOrBefore,
    ): ?CurrencyRate {
        /** @var Select<CurrencyRate> $select */
        $select = $this->repository()
            ->select()
            ->where('currency', strtoupper($currency))
            ->andWhere('base_currency', strtoupper($baseCurrency))
            ->andWhere('rate_date', '<=', $onOrBefore)
            ->orderBy('rate_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(1);

        /** @var list<CurrencyRate> $rates */
        $rates = iterator_to_array($select->fetchAll(), false);

        return $rates[0] ?? null;
    }

    public function findBaseCurrencies(string $currency, DateTimeImmutable $onOrBefore): array
    {
        /** @var Select<CurrencyRate> $select */
        $select = $this->repository()
            ->select()
            ->where('currency', strtoupper($currency))
            ->andWhere('rate_date', '<=', $onOrBefore)
            ->orderBy('base_currency', 'ASC');

        /** @var list<CurrencyRate> $rates */
        $rates = iterator_to_array($select->fetchAll(), false);

        $bases = [];
        foreach ($rates as $rate) {
            $bases[$rate->getBaseCurrency()] = true;
        }

        return array_keys($bases);
    }

    /**
     * @return list<CurrencyRate>
     */
    public function findPreloadRows(string $baseCurrency, DateTimeImmutable $onOrBefore): array
    {
        $currency = strtoupper($baseCurrency);

        /** @var list<CurrencyRate> $asCurrency */
        $asCurrency = iterator_to_array(
            $this->repository()
                ->select()
                ->where('currency', $currency)
                ->andWhere('rate_date', '<=', $onOrBefore)
                ->fetchAll(),
            false,
        );

        /** @var list<CurrencyRate> $asBase */
        $asBase = iterator_to_array(
            $this->repository()
                ->select()
                ->where('base_currency', $currency)
                ->andWhere('rate_date', '<=', $onOrBefore)
                ->fetchAll(),
            false,
        );

        return array_merge($asCurrency, $asBase);
    }

    public function findPage(
        PaginationParams $params,
        ?string $currency = null,
        ?string $baseCurrency = null,
        ?DateTimeImmutable $date = null,
        ?string $source = null,
    ): PaginatedResult {
        /** @var Select<CurrencyRate> $select */
        $select = $this->repository()->select();

        if ($currency !== null) {
            $select->andWhere('currency', strtoupper($currency));
        }
        if ($baseCurrency !== null) {
            $select->andWhere('base_currency', strtoupper($baseCurrency));
        }
        if ($date !== null) {
            $select->andWhere('rate_date', $date);
        }
        if ($source !== null) {
            $select->andWhere('source', $source);
        }

        return $this->paginate($select, ['rate_date' => 'DESC', 'id' => 'DESC'], $params);
    }

    public function deleteAll(): void
    {
        foreach ($this->repository()->findAll() as $rate) {
            if ($rate instanceof CurrencyRate) {
                $this->deleteEntity($rate);
            }
        }
    }

    public function save(CurrencyRate $rate): void
    {
        $this->persist($rate);
    }

    public function delete(CurrencyRate $rate): void
    {
        $this->deleteEntity($rate);
    }
}
