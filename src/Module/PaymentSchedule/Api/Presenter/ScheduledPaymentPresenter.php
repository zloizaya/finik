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

namespace App\Module\PaymentSchedule\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\PaymentSchedule\Domain\Entity\ScheduledPayment;

/**
 * @implements PresenterInterface<ScheduledPayment>
 */
final readonly class ScheduledPaymentPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof ScheduledPayment) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'dueDate' => $value->getDueDate()->format('Y-m-d'),
            'amount' => $value->getAmount(),
            'currency' => $value->getCurrency(),
            'direction' => $value->getDirection(),
            'counterpartyId' => $value->getCounterpartyId(),
            'contractId' => $value->getContractId(),
            'invoiceId' => $value->getInvoiceId(),
            'walletId' => $value->getWalletId(),
            'categoryId' => $value->getCategoryId(),
            'projectId' => $value->getProjectId(),
            'description' => $value->getDescription(),
            'status' => $value->getStatus(),
            'paidAmount' => $value->getPaidAmount(),
            'outstanding' => $value->getOutstanding(),
            'recurringRuleId' => $value->getRecurringRuleId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}