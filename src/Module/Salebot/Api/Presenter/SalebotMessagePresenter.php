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

namespace App\Module\Salebot\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Salebot\Domain\Entity\SalebotMessage;

/**
 * @implements PresenterInterface<SalebotMessage>
 */
final class SalebotMessagePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof SalebotMessage) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'clientId' => $value->getClientId(),
            'direction' => $value->getDirection()->value,
            'text' => $value->getText(),
            'attachments' => $value->getAttachments(),
            'sentAt' => $value->getSentAt()->format(DATE_ATOM),
            'externalMessageId' => $value->getExternalMessageId(),
            'delivered' => $value->getDelivered(),
            'errorMessage' => $value->getErrorMessage(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
