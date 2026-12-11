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

namespace App\Module\Crm\Application\Service;

use App\Module\Crm\Domain\Exception\CrmProviderNotFoundException;
use App\Module\Crm\Domain\Service\CrmProviderInterface;

use function array_values;
use function usort;

/**
 * Реестр драйверов CRM по коду провайдера
 * (по образцу {@see \App\Module\Bot\Application\Service\BotProviderRegistry}).
 */
final class CrmProviderRegistry
{
    /** @var array<string, CrmProviderInterface> */
    private array $providers = [];

    /**
     * @param list<CrmProviderInterface> $providers
     */
    public function __construct(array $providers = [])
    {
        foreach ($providers as $provider) {
            $this->providers[$provider->getCode()] = $provider;
        }
    }

    public function get(string $code): CrmProviderInterface
    {
        if (!isset($this->providers[$code])) {
            throw CrmProviderNotFoundException::forCode($code);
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
     * @return list<CrmProviderInterface>
     */
    public function all(): array
    {
        $providers = array_values($this->providers);
        usort(
            $providers,
            static fn (CrmProviderInterface $a, CrmProviderInterface $b): int => $a->getCode() <=> $b->getCode(),
        );

        return $providers;
    }
}
