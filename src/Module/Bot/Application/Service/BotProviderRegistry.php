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

namespace App\Module\Bot\Application\Service;

use App\Module\Bot\Domain\Exception\BotProviderNotSupportedException;
use App\Module\Bot\Domain\Service\BotProviderInterface;

use function usort;

/**
 * Реестр мессенджеров-ботов (по образцу {@see \App\Module\Bank\Application\Service\BankProviderRegistry}).
 */
final class BotProviderRegistry
{
    /** @var array<string, BotProviderInterface> */
    private array $providers = [];

    public function __construct(BotProviderInterface ...$providers)
    {
        foreach ($providers as $provider) {
            $this->providers[$provider->getCode()] = $provider;
        }
    }

    public function get(string $code): BotProviderInterface
    {
        if (!isset($this->providers[$code])) {
            throw BotProviderNotSupportedException::forCode($code);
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
     * @return list<BotProviderInterface>
     */
    public function all(): array
    {
        $providers = array_values($this->providers);
        usort(
            $providers,
            static fn (BotProviderInterface $a, BotProviderInterface $b): int => $a->getCode() <=> $b->getCode(),
        );

        return $providers;
    }
}