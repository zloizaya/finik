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

namespace App\Module\PaymentRequest\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequestApproval;

/**
 * @implements PresenterInterface<PaymentRequestApproval>
 */
final readonly class PaymentRequestApprovalPresenter implements PresenterInterface
{
    public function __construct(
        private UserRepositoryInterface $userRepository,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof PaymentRequestApproval) {
            return [];
        }

        $approver = $this->userRepository->findById($value->getApproverId());
        $approverName = $approver === null
            ? null
            : trim(
                ($approver->getLastName() ?? '') . ' '
                . ($approver->getFirstName() ?? '') . ' '
                . ($approver->getMiddleName() ?? ''),
            );

        return [
            'id' => $value->getId(),
            'approverId' => (string) $value->getApproverId(),
            'approverName' => $approverName,
            'approverEmail' => $approver?->getEmail(),
            'order' => $value->getOrder(),
            'mode' => $value->getMode()->value,
            'status' => $value->getStatus()->value,
            'comment' => $value->getComment(),
            'decidedVia' => $value->getDecidedVia()->value,
            'decidedAt' => $value->getDecidedAt()?->format(DATE_ATOM),
        ];
    }
}