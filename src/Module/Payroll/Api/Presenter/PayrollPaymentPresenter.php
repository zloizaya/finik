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

namespace App\Module\Payroll\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;

/**
 * @implements PresenterInterface<PayrollPayment>
 */
final readonly class PayrollPaymentPresenter implements PresenterInterface
{
    public function __construct(private WalletRepositoryInterface $walletRepository)
    {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof PayrollPayment) {
            return [];
        }

        $employee = $value->getEmployee();
        $walletId = $value->getWalletId();
        $wallet = $walletId !== null ? $this->walletRepository->findById($walletId) : null;

        return [
            'id' => $value->getId(),
            'employeeId' => $employee->getId(),
            'employeeName' => $employee->getFullName(),
            'periodStart' => $value->getPeriodStart()->format('Y-m-d'),
            'periodEnd' => $value->getPeriodEnd()->format('Y-m-d'),
            'grossAmount' => $value->getGrossAmount(),
            'ndfl' => $value->getNdfl(),
            'contributions' => $value->getContributions(),
            'netAmount' => $value->getNetAmount(),
            'deductionAmount' => $value->getDeductionAmount(),
            'payableAmount' => $value->getPayableAmount(),
            'currency' => $value->getCurrency(),
            'policyId' => $value->getPolicyId(),
            'breakdown' => $value->getBreakdown(),
            'recalculatedAt' => $value->getRecalculatedAt()?->format(DATE_ATOM),
            'status' => $value->getStatus(),
            'paidAt' => $value->getPaidAt()?->format('Y-m-d'),
            'walletId' => $walletId,
            'walletName' => $wallet?->getName(),
            'transactionId' => $value->getTransactionId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
