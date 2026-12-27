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

use App\Module\Payroll\Domain\Enum\PayrollPayoutSourceType;
use App\Module\Payroll\Domain\Repository\PayrollPayoutRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollSalaryStaleDetectorInterface;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;

/**
 * @implements PresenterInterface<PayrollPayment>
 */
final readonly class PayrollPaymentPresenter implements PresenterInterface
{
    public function __construct(
        private WalletRepositoryInterface $walletRepository,
        private PayrollPayoutRepositoryInterface $payoutRepository,
        private ?PayrollSalaryStaleDetectorInterface $staleDetector = null,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof PayrollPayment) {
            return [];
        }

        $employee = $value->getEmployee();
        $walletId = $value->getWalletId();
        $wallet = $walletId !== null ? $this->walletRepository->findById($walletId) : null;

        $stale = $this->staleDetector?->detect($value) ?? [];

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
            'paidAmount' => $value->getPaidAmount(),
            'remainingAmount' => $value->getRemainingAmount(),
            'payouts' => $this->presentPayouts(PayrollPayoutSourceType::PAYROLL->value, (int) $value->getId()),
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
            'salaryStale' => (bool) ($stale['salaryStale'] ?? false),
            'usedSalaryBaseMonthlyKopecks' => $stale['usedSalaryBaseMonthlyKopecks'] ?? null,
            'currentSalaryBaseMonthlyKopecks' => $stale['currentSalaryBaseMonthlyKopecks'] ?? null,
            'salaryStaleReason' => $stale['salaryStaleReason'] ?? null,
        ];
    }

    /**
     * @return list<array{id: int|null, amount: int, paidAt: string, walletId: int|null, transactionId: int|null, createdAt: string}>
     */
    private function presentPayouts(string $sourceType, int $sourceId): array
    {
        $rows = [];
        foreach ($this->payoutRepository->findBySource($sourceType, $sourceId) as $payout) {
            $rows[] = [
                'id' => $payout->getId(),
                'amount' => $payout->getAmount(),
                'paidAt' => $payout->getPaidAt()->format('Y-m-d'),
                'walletId' => $payout->getWalletId(),
                'transactionId' => $payout->getTransactionId(),
                'createdAt' => $payout->getCreatedAt()->format(DATE_ATOM),
            ];
        }

        return $rows;
    }
}
