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

namespace App\Module\Inventory\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Inventory\Domain\Entity\PurchaseRequestApproval;

/**
 * @implements PresenterInterface<PurchaseRequestApproval>
 */
final readonly class PurchaseRequestApprovalPresenter implements PresenterInterface
{
    public function __construct(
        private UserRepositoryInterface $users,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof PurchaseRequestApproval) {
            return [];
        }

        $decidedByUserId = $value->getDecidedByUserId();

        return [
            'id' => $value->getId(),
            'purchaseRequestId' => $value->getPurchaseRequestId(),
            'step' => $value->getStep(),
            'status' => $value->getStatus()->value,
            'statusLabel' => $value->getStatus()->label(),
            'decidedByUserId' => $decidedByUserId,
            'decidedByName' => $this->userName($decidedByUserId),
            'comment' => $value->getComment(),
            'decidedAt' => $value->getDecidedAt()?->format(DATE_ATOM),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    private function userName(?int $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        $user = $this->users->findById($userId);
        if (!$user instanceof User) {
            return null;
        }

        $name = trim(($user->getLastName() ?? '') . ' ' . ($user->getFirstName() ?? ''));

        return $name !== '' ? $name : $user->getEmail();
    }
}
