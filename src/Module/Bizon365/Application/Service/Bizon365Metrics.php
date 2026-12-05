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

use App\Module\Bizon365\Domain\Repository\Bizon365OrderRepositoryInterface;
use App\Module\Bizon365\Domain\Repository\Bizon365ViewerRepositoryInterface;
use App\Module\Bizon365\Domain\Repository\Bizon365WebinarRepositoryInterface;
use App\Module\Bizon365\Domain\Service\Bizon365CounterpartyMetricsInterface;
use App\Module\Bizon365\Domain\Service\Bizon365DealMetricsInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;

final readonly class Bizon365Metrics implements Bizon365CounterpartyMetricsInterface, Bizon365DealMetricsInterface
{
    public function __construct(
        private Bizon365ViewerRepositoryInterface $viewers,
        private Bizon365WebinarRepositoryInterface $webinars,
        private Bizon365OrderRepositoryInterface $orders,
        private DealRepositoryInterface $deals,
    ) {
    }

    public function forCounterparty(int $counterpartyId): array
    {
        $viewers = $this->viewers->findByCounterparty($counterpartyId);

        $seenWebinars = [];
        $lastWebinarAt = null;
        $totalDuration = 0;

        foreach ($viewers as $viewer) {
            $webinarId = $viewer->getWebinarId();
            $totalDuration += $viewer->getViewDurationSeconds();
            if (isset($seenWebinars[$webinarId])) {
                continue;
            }
            $seenWebinars[$webinarId] = true;

            $webinar = $this->webinars->findById($webinarId);
            $startedAt = $webinar?->getStartedAt();
            if ($startedAt !== null && ($lastWebinarAt === null || $startedAt > $lastWebinarAt)) {
                $lastWebinarAt = $startedAt;
            }
        }

        return [
            'lastWebinarAt' => $lastWebinarAt?->format('Y-m-d H:i:s'),
            'webinarsAttendedCount' => count($seenWebinars),
        ];
    }

    public function forDeal(int $dealId): array
    {
        $deal = $this->deals->findById($dealId);
        $counterpartyId = $deal?->getCounterpartyId();
        if ($counterpartyId === null) {
            return ['relatedOrdersTotal' => 0];
        }

        $total = 0;
        foreach ($this->orders->findByCounterparty($counterpartyId) as $order) {
            $total += $order->getAmountKopecks();
        }

        return ['relatedOrdersTotal' => $total];
    }
}
