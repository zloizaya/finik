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

namespace App\Module\Bank\Application\Service;

use App\Module\Bank\Domain\Exception\UnknownBankProviderException;
use App\Module\Bank\Domain\Service\BankProviderInterface;

use function array_values;
use function usort;

use const SORT_ASC;

/**
 * Реестр зарегистрированных банковских провайдеров.
 */
final class BankProviderRegistry
{
    /** @var array<string, BankProviderInterface> */
    private array $providers = [];

    public function __construct(
        BankProviderInterface ...$providers,
    ) {
        foreach ($providers as $provider) {
            $this->providers[$provider->getCode()] = $provider;
        }
    }

    public function get(string $code): BankProviderInterface
    {
        if (!isset($this->providers[$code])) {
            throw UnknownBankProviderException::forCode($code);
        }

        return $this->providers[$code];
    }

    public function has(string $code): bool
    {
        return isset($this->providers[$code]);
    }

    /**
     * Провайдеры в стабильном порядке (по коду).
     *
     * @return list<BankProviderInterface>
     */
    public function all(): array
    {
        $providers = array_values($this->providers);
        usort(
            $providers,
            static fn (BankProviderInterface $a, BankProviderInterface $b): int => $a->getCode() <=> $b->getCode(),
        );

        return $providers;
    }
}