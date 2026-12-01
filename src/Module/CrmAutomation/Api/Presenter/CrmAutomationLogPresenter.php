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
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationLog;

/**
 * @implements PresenterInterface<CrmAutomationLog>
 */
final readonly class CrmAutomationLogPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof CrmAutomationLog) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'ruleId' => $value->getRuleId(),
            'entity' => $value->getEntity()->value,
            'entityId' => $value->getEntityId(),
            'event' => $value->getEvent()->value,
            'status' => $value->getStatus()->value,
            'matchedConditions' => $value->isMatchedConditions(),
            'actionsResult' => $value->getActionsResult(),
            'causationChain' => $value->getCausationChain(),
            'triggeredByType' => $value->getTriggeredByType()->value,
            'triggeredByUserId' => $value->getTriggeredByUserId(),
            'jobId' => $value->getJobId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
