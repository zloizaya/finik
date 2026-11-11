<?php

declare(strict_types=1);

namespace App\Module\Currency\Domain\Repository;

use App\Module\Currency\Domain\Entity\Currency;

interface CurrencyRepositoryInterface
{
    public function findByCode(string $code): ?Currency;

    /**
     * @return list<Currency> в порядке `sort_order, code`
     */
    public function findAll(bool $onlyActive = false): array;

    public function existsByCode(string $code): bool;

    /**
     * Сколько раз валюта используется в сделках, счетах, операциях,
     * курсах и настройках.
     */
    public function countUsage(string $code): int;

    public function isInUse(string $code): bool;

    public function save(Currency $currency): void;

    public function delete(Currency $currency): void;
}
