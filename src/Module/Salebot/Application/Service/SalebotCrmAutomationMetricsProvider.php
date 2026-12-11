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

namespace App\Module\Salebot\Application\Service;

use App\Module\CrmAutomation\Domain\Service\CrmAutomationMetricsProviderInterface;
use App\Module\Salebot\Domain\Service\SalebotCounterpartyMetricsInterface;

final readonly class SalebotCrmAutomationMetricsProvider implements CrmAutomationMetricsProviderInterface
{
    public function __construct(private SalebotCounterpartyMetricsInterface $metrics) {}

    public function dealMetrics(int $dealId): array
    {
        return [];
    }

    public function counterpartyMetrics(int $counterpartyId): array
    {
        $metrics = $this->metrics->forCounterparty($counterpartyId);

        return [
            'salebot.last_message_at' => $metrics['lastMessageAt'],
            'salebot.messages_count' => $metrics['messagesCount'],
            'salebot.current_funnel_stage' => $metrics['currentFunnelStage'],
        ];
    }
}
