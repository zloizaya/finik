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

namespace App\Module\Uis\Application\Service;

use App\Module\Uis\Domain\Repository\UisCallLogRepositoryInterface;
use App\Module\Uis\Domain\Service\UisCallMetricsInterface;

final readonly class UisCallMetrics implements UisCallMetricsInterface
{
    public function __construct(
        private UisCallLogRepositoryInterface $calls,
    ) {
    }

    public function forCounterparty(int $counterpartyId): array
    {
        $call = $this->calls->findLastByCounterparty($counterpartyId);

        return [
            'lastCallAt' => $call?->getStartedAt()?->format('Y-m-d H:i:s'),
            'lastCallDuration' => $call?->getDurationSeconds(),
        ];
    }

    public function forDeal(int $dealId): array
    {
        $call = $this->calls->findLastByDeal($dealId);

        return [
            'lastCallAt' => $call?->getStartedAt()?->format('Y-m-d H:i:s'),
            'lastCallDuration' => $call?->getDurationSeconds(),
        ];
    }
}
