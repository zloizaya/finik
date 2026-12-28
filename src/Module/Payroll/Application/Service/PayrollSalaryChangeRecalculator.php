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

namespace App\Module\Payroll\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Enum\PayrollPaymentStatus;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPolicyRepositoryInterface;
use App\Module\Payroll\Domain\Service\EnforcementServiceInterface;
use App\Module\Payroll\Domain\Service\NdflReportServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollCalculationServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollSalaryChangeRecalculatorInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;

final readonly class PayrollSalaryChangeRecalculator implements PayrollSalaryChangeRecalculatorInterface
{
    public function __construct(
        private PayrollPaymentRepositoryInterface $paymentRepository,
        private PayrollCalculationServiceInterface $calculation,
        private AuditServiceInterface $auditService,
        private PayrollPolicyRepositoryInterface $policies,
        private EnforcementServiceInterface $enforcement,
        private NdflReportServiceInterface $ndfl,
    ) {}

    public function recalculateCalculatedForEmployee(int $employeeId, string $reason = 'salary_changed'): int
    {
        $payments = $this->paymentRepository->findAll(
            $employeeId,
            PayrollPaymentStatus::CALCULATED->value,
        );
        $count = 0;
        foreach ($payments as $payment) {
            if ($this->recalculatePayment($payment, $reason)) {
                $count++;
            }
        }

        return $count;
    }

    public function recalculateAllCalculated(): int
    {
        $payments = $this->paymentRepository->findAll(
            null,
            PayrollPaymentStatus::CALCULATED->value,
        );
        $count = 0;
        foreach ($payments as $payment) {
            if ($this->recalculatePayment($payment)) {
                $count++;
            }
        }

        return $count;
    }

    private function recalculatePayment(PayrollPayment $payment, string $reason = 'salary_changed'): bool
    {
        if ($payment->getStatusEnum() !== PayrollPaymentStatus::CALCULATED
            || $payment->isPaid()
            || $payment->isCancelled()
            || $payment->hasPayouts()
        ) {
            return false;
        }

        $result = $this->calculation->calculate(
            $payment->getEmployee(),
            $payment->getPeriodStart(),
            $payment->getPeriodEnd(),
            $payment->getId(),
            $payment->shouldConsiderAbsences(),
        );
        $payment->recalculate($result->amount, $result->policyId, $result->breakdown);
        $this->paymentRepository->save($payment);
        $this->applyEnforcementAndSync($payment);
        $this->auditService->log(
            'payroll_payment',
            (string) $payment->getId(),
            AuditAction::Update,
            null,
            [
                'recalculated' => true,
                'reason' => $reason,
                'period' => $payment->getPeriodStart()->format('Y-m'),
                'gross' => $payment->getGrossAmount(),
                'ndfl' => $payment->getNdfl(),
                'contributions' => $payment->getContributions(),
                'net' => $payment->getNetAmount(),
                'policyId' => $payment->getPolicyId(),
            ],
        );

        return true;
    }

    private function applyEnforcementAndSync(PayrollPayment $payment): void
    {
        $policy = $payment->getPolicyId() !== null
            ? $this->policies->findById($payment->getPolicyId())
            : null;
        $policy ??= $this->policies->findEffectiveForDate($payment->getPeriodEnd());
        $config = $policy !== null
            ? $policy->getConfigValueObject()
            : PayrollPolicyConfig::fromArray([
                'ndflBrackets' => [['upToKopecks' => null, 'rateBps' => 1300]],
                'contributionBaseLimitKopecks' => 0,
                'contributionTariffs' => [[
                    'code' => 'default',
                    'withinLimitBps' => 3000,
                    'aboveLimitBps' => 1510,
                ]],
            ]);

        $enforcement = $this->enforcement->applyToSource(
            'payroll',
            (int) $payment->getId(),
            (int) $payment->getEmployee()->getId(),
            $payment->getNetAmount(),
            $config,
            $payment->getPeriodEnd(),
        );
        $payment->applyEnforcement($enforcement->totalDeduction);
        $this->paymentRepository->save($payment);
        $this->ndfl->syncPayrollPayment($payment);
    }
}
