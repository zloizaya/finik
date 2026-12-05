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

use App\Module\Salebot\Domain\Repository\SalebotClientRepositoryInterface;
use App\Module\Salebot\Domain\Repository\SalebotMessageRepositoryInterface;
use App\Module\Salebot\Domain\Service\SalebotCounterpartyMetricsInterface;

final readonly class SalebotCounterpartyMetrics implements SalebotCounterpartyMetricsInterface
{
    public function __construct(
        private SalebotClientRepositoryInterface $clients,
        private SalebotMessageRepositoryInterface $messages,
    ) {
    }

    public function forCounterparty(int $counterpartyId): array
    {
        $clients = $this->clients->findByCounterparty($counterpartyId);
        if ($clients === []) {
            return [
                'lastMessageAt' => null,
                'messagesCount' => 0,
                'currentFunnelStage' => null,
            ];
        }

        $lastMessageAt = null;
        $messagesCount = 0;
        $stage = null;

        foreach ($clients as $client) {
            $clientId = $client->getId();
            if ($clientId === null) {
                continue;
            }

            $messagesCount += $this->messages->countByClient($clientId);
            $recent = $this->messages->findRecentByClient($clientId, 1);
            if ($recent !== []) {
                $sentAt = $recent[0]->getSentAt();
                if ($lastMessageAt === null || $sentAt > $lastMessageAt) {
                    $lastMessageAt = $sentAt;
                }
            }

            $stage = $stage ?? $client->getCurrentFunnelStage();
        }

        return [
            'lastMessageAt' => $lastMessageAt?->format('Y-m-d H:i:s'),
            'messagesCount' => $messagesCount,
            'currentFunnelStage' => $stage,
        ];
    }
}
