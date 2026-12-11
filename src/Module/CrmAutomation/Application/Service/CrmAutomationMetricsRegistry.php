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

namespace App\Module\CrmAutomation\Application\Service;

use App\Module\CrmAutomation\Domain\Service\CrmAutomationMetricsProviderInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationMetricsRegistryInterface;

use function array_replace;

final readonly class CrmAutomationMetricsRegistry implements CrmAutomationMetricsRegistryInterface
{
    /**
     * @param list<CrmAutomationMetricsProviderInterface> $providers
     */
    public function __construct(private array $providers = []) {}

    public function dealMetrics(int $dealId): array
    {
        $result = [];
        foreach ($this->providers as $provider) {
            $result = array_replace($result, $provider->dealMetrics($dealId));
        }

        return $result;
    }

    public function counterpartyMetrics(int $counterpartyId): array
    {
        $result = [];
        foreach ($this->providers as $provider) {
            $result = array_replace($result, $provider->counterpartyMetrics($counterpartyId));
        }

        return $result;
    }
}
