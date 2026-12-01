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

namespace App\Module\CrmAutomation\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRule;

/**
 * @implements PresenterInterface<CrmAutomationRule>
 */
final readonly class CrmAutomationRulePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof CrmAutomationRule) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'description' => $value->getDescription(),
            'entity' => $value->getEntity()->value,
            'event' => $value->getEvent()->value,
            'conditions' => $value->getConditions(),
            'actions' => CrmAutomationSecretMasker::maskActions($value->getActions()),
            'isActive' => $value->isActive(),
            'priority' => $value->getPriority(),
            'stopOnMatch' => $value->isStopOnMatch(),
            'runOnce' => $value->isRunOnce(),
            'legalEntityId' => $value->getLegalEntityId(),
            'createdByUserId' => $value->getCreatedByUserId(),
            'version' => $value->getVersion(),
            'targetFilter' => $value->getTargetFilter(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
            'deletedAt' => $value->getDeletedAt()?->format(DATE_ATOM),
        ];
    }
}
