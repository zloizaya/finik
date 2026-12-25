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
use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Enum\PayrollPaymentStatus;
use App\Module\Payroll\Domain\Exception\PayrollCurrencyMismatchException;
use App\Module\Payroll\Domain\Exception\PayrollInvalidPeriodException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentAlreadyPaidException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentCancelledException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentExistsException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentNotCancellableException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentNotFoundException;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPolicyRepositoryInterface;
use App\Module\Payroll\Domain\Service\EmployeeServiceInterface;
use App\Module\Payroll\Domain\Service\EnforcementServiceInterface;
use App\Module\Payroll\Domain\Service\NdflReportServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollCalculationServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollServiceInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollPaymentSummary;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Module\Payroll\Domain\ValueObject\PayrollRunResult;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function array_key_exists;
use function sprintf;

final class PayrollService implements PayrollServiceInterface
{
    private const ENTITY_TYPE = 'payroll_payment';

    public function __construct(
        private readonly PayrollPaymentRepositoryInterface $paymentRepository,
        private readonly EmployeeServiceInterface $employeeService,
        private readonly PayrollCalculationServiceInterface $calculation,
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly TransactionServiceInterface $transactionService,
        private readonly AuditServiceInterface $auditService,
        private readonly DatabaseInterface $database,
        private readonly PayrollPolicyRepositoryInterface $policies,
        private readonly EnforcementServiceInterface $enforcement,
        private readonly NdflReportServiceInterface $ndfl,
    ) {
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?string $sort = null,
        string $order = 'asc',
    ): PaginatedResult {
        return $this->paymentRepository->findPage($params, $employeeId, $status, $from, $to, $sort, $order);
    }

    public function findAll(
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array {
        return $this->paymentRepository->findAll($employeeId, $status, $from, $to);
    }

    public function findById(int $id): ?PayrollPayment
    {
        return $this->paymentRepository->findById($id);
    }

    public function create(
        int $employeeId,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
    ): PayrollPayment {
        $this->assertPeriod($periodStart, $periodEnd);

        $employee = $this->employeeService->findOrFail($employeeId);

        if ($this->paymentRepository->existsForEmployeeAndPeriod($employeeId, $periodStart, $periodEnd)) {
            throw PayrollPaymentExistsException::forPeriod(
                $employee->getFullName(),
                $periodStart->format('Y-m'),
            );
        }

        $result = $this->calculation->calculate($employee, $periodStart, $periodEnd);
        $payment = new PayrollPayment(
            $employee,
            $periodStart,
            $periodEnd,
            $result->amount,
            $result->policyId,
            $result->breakdown,
        );

        $this->paymentRepository->save($payment);
        $this->applyEnforcementAndSync($payment);
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $payment->getId(),
            AuditAction::Create,
            null,
            [
                'employeeId' => $employeeId,
                'period' => $periodStart->format('Y-m'),
                'gross' => $payment->getGrossAmount(),
                'net' => $payment->getNetAmount(),
                'deduction' => $payment->getDeductionAmount(),
                'payable' => $payment->getPayableAmount(),
            ],
        );

        return $payment;
    }

    public function update(int $id, array $fields): PayrollPayment
    {
        $payment = $this->findOrFail($id);

        if ($payment->isPaid() || $payment->isCancelled()) {
            throw $payment->isPaid()
                ? PayrollPaymentAlreadyPaidException::create()
                : PayrollPaymentCancelledException::create();
        }

        $employee = $payment->getEmployee();

        $periodStart = array_key_exists('periodStart', $fields) && $fields['periodStart'] !== null
            ? self::parseDate($fields['periodStart'])
            : $payment->getPeriodStart();
        $periodEnd = array_key_exists('periodEnd', $fields) && $fields['periodEnd'] !== null
            ? self::parseDate($fields['periodEnd'])
            : $payment->getPeriodEnd();

        $this->assertPeriod($periodStart, $periodEnd);

        $result = $this->calculation->calculate($employee, $periodStart, $periodEnd, $id);
        $payment->changePeriod(
            $periodStart,
            $periodEnd,
            $result->amount,
            $result->policyId,
            $result->breakdown,
        );

        $this->paymentRepository->save($payment);
        $this->applyEnforcementAndSync($payment);
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            ['period' => $periodStart->format('Y-m'), 'gross' => $payment->getGrossAmount()],
        );

        return $payment;
    }

    public function calculatePeriod(DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd): PayrollRunResult
    {
        $this->assertPeriod($periodStart, $periodEnd);

        $employees = $this->employeeService->findAll(null, null);
        /** @var list<Employee> $employees */
        $employees = array_values(
            array_filter(
                $employees,
                fn (Employee $employee): bool => $employee->worksDuring($periodStart, $periodEnd),
            ),
        );

        $payments = [];
        $skipped = [];

        foreach ($employees as $employee) {
            $employeeId = (int) $employee->getId();

            if ($this->paymentRepository->existsForEmployeeAndPeriod($employeeId, $periodStart, $periodEnd)) {
                $skipped[] = sprintf('%s: начисление за %s уже существует', $employee->getFullName(), $periodStart->format('Y-m'));
                continue;
            }

            $result = $this->calculation->calculate($employee, $periodStart, $periodEnd);
            $amount = $result->amount;
            $payment = new PayrollPayment(
                $employee,
                $periodStart,
                $periodEnd,
                $amount,
                $result->policyId,
                $result->breakdown,
            );
            $this->paymentRepository->save($payment);
            $this->applyEnforcementAndSync($payment);

            $payments[] = new PayrollPaymentSummary(
                (int) $payment->getId(),
                $employeeId,
                $employee->getFullName(),
                $amount->currency,
                $amount->gross,
                $amount->ndfl,
                $amount->contributions,
                $amount->net,
                $amount->months,
            );
        }

        $this->auditService->log(
            self::ENTITY_TYPE,
            'bulk',
            AuditAction::Create,
            null,
            [
                'period' => $periodStart->format('Y-m'),
                'created' => count($payments),
                'skipped' => count($skipped),
            ],
        );

        return new PayrollRunResult(
            $payments,
            $skipped,
            count($employees),
            $periodStart->format('Y-m-d'),
            $periodEnd->format('Y-m-d'),
        );
    }

    public function recalculate(int $id): PayrollPayment
    {
        $payment = $this->findOrFail($id);

        if ($payment->isPaid()) {
            throw PayrollPaymentAlreadyPaidException::create();
        }
        if ($payment->isCancelled()) {
            throw PayrollPaymentCancelledException::create();
        }

        $result = $this->calculation->calculate(
            $payment->getEmployee(),
            $payment->getPeriodStart(),
            $payment->getPeriodEnd(),
            $id,
        );
        $payment->recalculate($result->amount, $result->policyId, $result->breakdown);

        $this->paymentRepository->save($payment);
        $this->applyEnforcementAndSync($payment);
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            [
                'recalculated' => true,
                'period' => $payment->getPeriodStart()->format('Y-m'),
                'gross' => $payment->getGrossAmount(),
                'ndfl' => $payment->getNdfl(),
                'contributions' => $payment->getContributions(),
                'net' => $payment->getNetAmount(),
                'policyId' => $payment->getPolicyId(),
            ],
        );

        return $payment;
    }

    public function pay(
        int $paymentId,
        int $walletId,
        ?DateTimeImmutable $date = null,
        ?int $categoryId = null,
    ): PayrollPayment {
        // FOR UPDATE внутри транзакции: два параллельных POST /pay не создадут
        // двойную выплату — второй увидит статус paid на заблокированной строке.
        return $this->database->transaction(function () use ($paymentId, $walletId, $date, $categoryId): PayrollPayment {
            $payment = $this->paymentRepository->findByIdForUpdate($paymentId);

            if ($payment === null) {
                throw PayrollPaymentNotFoundException::forId($paymentId);
            }

            if ($payment->isPaid()) {
                throw PayrollPaymentAlreadyPaidException::create();
            }

            if ($payment->isCancelled()) {
                throw PayrollPaymentCancelledException::create();
            }

            $wallet = $this->walletRepository->findById($walletId);

            if ($wallet === null) {
                throw WalletNotFoundException::forId($walletId);
            }

            if ($wallet->getCurrency() !== $payment->getCurrency()) {
                throw PayrollCurrencyMismatchException::create();
            }

            $date ??= new DateTimeImmutable('today', new DateTimeZone('UTC'));

            $category = $categoryId === null ? null : $this->findExpenseCategory($categoryId);

            $transaction = $this->transactionService->createExpense(
                $walletId,
                $payment->getPayableAmount(),
                $date,
                $category?->getId(),
                $this->describe($payment),
            );

            $transactionId = $transaction->getId();

            if ($transactionId === null) {
                throw new InvalidArgumentException('Failed to create payroll transaction.');
            }

            $payment->markPaid($date, $walletId, $transactionId);
            $this->paymentRepository->save($payment);
            $this->enforcement->markSourceTransferred('payroll', $paymentId, new DateTimeImmutable());
            $this->ndfl->syncPayrollPayment($payment);

            $this->auditService->log(
                self::ENTITY_TYPE,
                (string) $paymentId,
                AuditAction::Update,
                null,
                [
                    'status' => ['from' => PayrollPaymentStatus::CALCULATED->value, 'to' => PayrollPaymentStatus::PAID->value],
                    'walletId' => $walletId,
                    'transactionId' => $transactionId,
                    'net' => $payment->getNetAmount(),
                ],
            );

            return $payment;
        });
    }

    public function cancel(int $id): PayrollPayment
    {
        $payment = $this->findOrFail($id);

        if ($payment->isPaid()) {
            throw PayrollPaymentNotCancellableException::create();
        }

        $statusBefore = $payment->getStatus();

        $payment->cancel();
        $this->paymentRepository->save($payment);
        $this->enforcement->cancelSource('payroll', $id);
        $this->ndfl->syncPayrollPayment($payment);
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            ['status' => ['from' => $statusBefore, 'to' => PayrollPaymentStatus::CANCELLED->value]],
        );

        return $payment;
    }

    public function delete(int $id): void
    {
        $payment = $this->findOrFail($id);

        if ($payment->isPaid()) {
            throw PayrollPaymentAlreadyPaidException::create();
        }

        $this->enforcement->deleteSource('payroll', $id);
        $this->ndfl->deleteSource('payroll', $id);
        $this->paymentRepository->delete($payment);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
    }

    public function findOrFail(int $id): PayrollPayment
    {
        $payment = $this->paymentRepository->findById($id);

        if ($payment === null) {
            throw PayrollPaymentNotFoundException::forId($id);
        }

        return $payment;
    }

    private function applyEnforcementAndSync(PayrollPayment $payment): void
    {
        $policyId = $payment->getPolicyId();
        $policy = $policyId !== null ? $this->policies->findById($policyId) : null;
        $policy ??= $this->policies->findEffectiveForDate($payment->getPeriodEnd());
        $config = $policy !== null
            ? $policy->getConfigValueObject()
            : PayrollPolicyConfig::fromArray([
                'ndflBrackets' => [['upToKopecks' => null, 'rateBps' => 1300]],
                'contributionBaseLimitKopecks' => 0,
                'contributionTariffs' => [['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510]],
            ]);
        $result = $this->enforcement->applyToSource(
            'payroll',
            (int) $payment->getId(),
            (int) $payment->getEmployee()->getId(),
            $payment->getNetAmount(),
            $config,
            $payment->getPeriodEnd(),
        );
        $payment->applyEnforcement($result->totalDeduction);
        $this->paymentRepository->save($payment);
        $this->ndfl->syncPayrollPayment($payment);
    }

    private function assertPeriod(DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd): void
    {
        if ($periodStart > $periodEnd || $periodStart->format('Y-m') !== $periodEnd->format('Y-m')) {
            throw PayrollInvalidPeriodException::create();
        }
    }

    private function findExpenseCategory(int $categoryId): Category
    {
        $category = $this->categoryRepository->findById($categoryId);

        if ($category === null) {
            throw CategoryNotFoundException::forId($categoryId);
        }

        if ($category->getType() !== 'expense') {
            throw new InvalidArgumentException('Payroll category must be of type expense.');
        }

        return $category;
    }

    private function describe(PayrollPayment $payment): string
    {
        return sprintf(
            'Зарплата: %s за %s',
            $payment->getEmployee()->getFullName(),
            $payment->getPeriodStart()->format('Y-m'),
        );
    }

    private static function parseDate(mixed $value): DateTimeImmutable
    {
        return new DateTimeImmutable((string) $value, new DateTimeZone('UTC'));
    }
}
