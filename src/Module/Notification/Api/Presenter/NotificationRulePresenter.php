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

namespace App\Module\Notification\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Notification\Domain\Entity\NotificationRule;

/**
 * @implements PresenterInterface<NotificationRule>
 */
final readonly class NotificationRulePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof NotificationRule) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'event' => $value->getEvent()->value,
            'channel' => $value->getChannel()->value,
            'conditions' => (object) $value->getConditions(),
            'recipients' => $value->getRecipients(),
            'subject' => $value->getSubjectTemplate(),
            'isActive' => $value->isActive(),
            'createdAt' => $value->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $value->getUpdatedAt()?->format('Y-m-d H:i:s'),
        ];
    }
}
