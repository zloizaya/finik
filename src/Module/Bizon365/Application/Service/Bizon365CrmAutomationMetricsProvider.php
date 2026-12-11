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

namespace App\Module\Bizon365\Application\Service;

use App\Module\Bizon365\Domain\Service\Bizon365CounterpartyMetricsInterface;
use App\Module\Bizon365\Domain\Service\Bizon365DealMetricsInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationMetricsProviderInterface;

final readonly class Bizon365CrmAutomationMetricsProvider implements CrmAutomationMetricsProviderInterface
{
    public function __construct(
        private Bizon365CounterpartyMetricsInterface $counterpartyMetrics,
        private Bizon365DealMetricsInterface $dealMetrics,
    ) {}

    public function dealMetrics(int $dealId): array
    {
        $metrics = $this->dealMetrics->forDeal($dealId);

        return [
            'bizon365.related_orders_total' => $metrics['relatedOrdersTotal'],
        ];
    }

    public function counterpartyMetrics(int $counterpartyId): array
    {
        $metrics = $this->counterpartyMetrics->forCounterparty($counterpartyId);

        return [
            'bizon365.last_webinar_at' => $metrics['lastWebinarAt'],
            'bizon365.webinars_attended_count' => $metrics['webinarsAttendedCount'],
        ];
    }
}
