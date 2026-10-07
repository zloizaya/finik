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

namespace App\Module\Project\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Project\Domain\Entity\Project;

/**
 * @implements PresenterInterface<Project>
 */
final readonly class ProjectPresenter implements PresenterInterface
{
    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private UserRepositoryInterface $userRepository,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Project) {
            return [];
        }

        $customerId = $value->getCustomerId();
        $counterparty = $customerId === null
            ? null
            : $this->counterpartyRepository->findById($customerId);
        $responsibleUserId = $value->getResponsibleUserId();
        $responsible = $responsibleUserId === null
            ? null
            : $this->userRepository->findById($responsibleUserId);

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'code' => $value->getCode(),
            'status' => $value->getStatusValue(),
            'statusLabel' => $value->getStatus()->label(),
            'startsAt' => $value->getStartsAt()?->format('Y-m-d'),
            'endsAt' => $value->getEndsAt()?->format('Y-m-d'),
            'budgetAmount' => $value->getBudgetAmount(),
            'currency' => $value->getCurrency(),
            'customerId' => $value->getCustomerId(),
            'customerName' => $counterparty?->getName(),
            'responsibleUserId' => $value->getResponsibleUserId(),
            'responsibleUserName' => $responsible === null
                ? null
                : trim(
                    ($responsible->getLastName() ?? '') . ' '
                    . ($responsible->getFirstName() ?? '') . ' '
                    . ($responsible->getMiddleName() ?? ''),
                ),
            'description' => $value->getDescription(),
            'createdAt' => $value->getCreatedAt()?->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
            'deletedAt' => $value->getDeletedAt()?->format(DATE_ATOM),
        ];
    }
}