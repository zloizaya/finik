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

namespace App\Module\Bizon365\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Bizon365\Domain\Entity\Bizon365Viewer;

/**
 * @implements PresenterInterface<Bizon365Viewer>
 */
final class Bizon365ViewerPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof Bizon365Viewer) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'webinarId' => $value->getWebinarId(),
            'externalViewerId' => $value->getExternalViewerId(),
            'email' => $value->getEmail(),
            'username' => $value->getUsername(),
            'phone' => $value->getPhone(),
            'viewDurationSeconds' => $value->getViewDurationSeconds(),
            'finished' => $value->isFinished(),
            'utmSource' => $value->getUtmSource(),
            'utmMedium' => $value->getUtmMedium(),
            'utmCampaign' => $value->getUtmCampaign(),
            'utmContent' => $value->getUtmContent(),
            'utmTerm' => $value->getUtmTerm(),
            'counterpartyId' => $value->getCounterpartyId(),
            'contactId' => $value->getContactId(),
            'matched' => $value->getCounterpartyId() !== null || $value->getContactId() !== null,
            'syncedAt' => $value->getSyncedAt()->format(DATE_ATOM),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
