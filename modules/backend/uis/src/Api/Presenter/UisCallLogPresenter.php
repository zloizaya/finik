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

namespace App\Module\Uis\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Uis\Domain\Entity\UisCallLog;

/**
 * @implements PresenterInterface<UisCallLog>
 */
final class UisCallLogPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof UisCallLog) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'externalCallId' => $value->getExternalCallId(),
            'direction' => $value->getDirection()->value,
            'directionLabel' => $value->getDirection()->label(),
            'status' => $value->getStatus()->value,
            'statusLabel' => $value->getStatus()->label(),
            'fromNumber' => $value->getFromNumber(),
            'toNumber' => $value->getToNumber(),
            'startedAt' => $value->getStartedAt()?->format(DATE_ATOM),
            'endedAt' => $value->getEndedAt()?->format(DATE_ATOM),
            'durationSeconds' => $value->getDurationSeconds(),
            'recordingUrl' => $value->getRecordingUrl(),
            'counterpartyId' => $value->getCounterpartyId(),
            'contactId' => $value->getContactId(),
            'dealId' => $value->getDealId(),
            'employeeUserId' => $value->getEmployeeUserId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
