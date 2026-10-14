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

namespace App\Module\Crm\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Crm\Domain\Entity\CrmEvent;

/**
 * @implements PresenterInterface<CrmEvent>
 */
final readonly class CrmEventPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof CrmEvent) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'provider' => $value->getProvider(),
            'externalId' => $value->getExternalId(),
            'eventType' => $value->getEventType(),
            'status' => $value->getStatus(),
            'amount' => $value->getAmount(),
            'currency' => $value->getCurrency(),
            'counterpartyName' => $value->getCounterpartyName(),
            'counterpartyEmail' => $value->getCounterpartyEmail(),
            'counterpartyPhone' => $value->getCounterpartyPhone(),
            'counterpartyInn' => $value->getCounterpartyInn(),
            'counterpartyId' => $value->getCounterpartyId(),
            'scheduledPaymentId' => $value->getScheduledPaymentId(),
            'dealName' => $value->getDealName(),
            'closesAt' => $value->getClosesAt()?->format('Y-m-d'),
            'message' => $value->getMessage(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
