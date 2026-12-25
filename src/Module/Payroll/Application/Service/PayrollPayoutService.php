<?php

declare(strict_types=1);

namespace App\Module\Payroll\Application\Service;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeeBenefit;
use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Entity\PayrollPayout;
use App\Module\Payroll\Domain\Entity\SeveranceCalculation;
use App\Module\Payroll\Domain\Entity\VacationCalculation;
use App\Module\Payroll\Domain\Enum\PayrollPayoutSourceType;
use App\Module\Payroll\Domain\Exception\BenefitInformationalException;
use App\Module\Payroll\Domain\Exception\BenefitNotFoundException;
use App\Module\Payroll\Domain\Exception\BenefitStatusConflictException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentAlreadyPaidException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentCancelledException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentNotFoundException;
use App\Module\Payroll\Domain\Exception\SeveranceCalculationNotFoundException;
use App\Module\Payroll\Domain\Exception\SeveranceStatusConflictException;
use App\Module\Payroll\Domain\Exception\VacationCalculationNotFoundException;
use App\Module\Payroll\Domain\Exception\VacationStatusConflictException;
use App\Module\Payroll\Domain\Repository\EmployeeBenefitRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPayoutRepositoryInterface;
use App\Module\Payroll\Domain\Repository\SeveranceCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Repository\VacationCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Service\EnforcementServiceInterface;
use App\Module\Payroll\Domain\Service\NdflReportServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollPayoutServiceInterface;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_filter;
use function array_map;
use function array_sum;
use function array_values;
use function in_array;
use function max;
use function min;
use function usort;

final readonly class PayrollPayoutService implements PayrollPayoutServiceInterface
{
    public function __construct(
        private PayrollPaymentRepositoryInterface $payments,
        private VacationCalculationRepositoryInterface $vacations,
        private EmployeeBenefitRepositoryInterface $benefits,
        private SeveranceCalculationRepositoryInterface $severances,
        private PayrollPayoutRepositoryInterface $payouts,
        private PayrollAccrualOperations $operations,
        private EnforcementServiceInterface $enforcement,
        private NdflReportServiceInterface $ndfl,
        private DatabaseInterface $database,
    ) {}

    public function pay(
        string $sourceType,
        int $sourceId,
        int $walletId,
        ?DateTimeImmutable $date = null,
        ?int $categoryId = null,
        ?int $amount = null,
        string $description = 'Выплата ФОТ',
    ): array {
        $this->assertSourceType($sourceType);
        $initialTarget = $this->findTarget($sourceType, $sourceId);
        $employee = $initialTarget->getEmployee();
        $employeeId = $employee->getId();
        if ($employeeId === null) {
            throw new InvalidArgumentException('Employee id is missing.');
        }
        $currency = $this->sourceCurrency($sourceType, $initialTarget, $employee);
        $description = $description !== '' ? $description : 'Выплата ФОТ';

        return $this->database->transaction(function () use (
            $sourceType,
            $sourceId,
            $walletId,
            $date,
            $categoryId,
            $amount,
            $description,
            $employeeId,
            $currency,
        ): array {
            $locked = [
                'payroll' => $this->payments->findByEmployeeForUpdate($employeeId),
                'vacation' => $this->vacations->findByEmployeeForUpdate($employeeId),
                'benefit' => $this->benefits->findByEmployeeForUpdate($employeeId),
                'severance' => $this->severances->findByEmployeeForUpdate($employeeId),
            ];
            $target = $this->findInLocked($locked, $sourceType, $sourceId);
            if ($target === null) {
                throw $this->notFound($sourceType, $sourceId);
            }
            $this->assertTargetPayable($sourceType, $target);
            $candidates = $this->eligibleCandidates($locked, $currency);
            $targetRemaining = $target->getRemainingAmount();

            if ($amount === null) {
                if ($targetRemaining <= 0) {
                    throw $this->alreadyPaid($sourceType);
                }
                $allocations = [[
                    'type' => $sourceType,
                    'id' => $sourceId,
                    'entity' => $target,
                    'amount' => $targetRemaining,
                ]];
                $total = $targetRemaining;
            } else {
                if ($amount <= 0) {
                    throw new InvalidArgumentException('Payout amount must be positive.');
                }
                $totalDebt = array_sum(array_map(
                    static fn(array $candidate): int => $candidate['entity']->getRemainingAmount(),
                    $candidates,
                ));
                if ($amount > $totalDebt) {
                    throw new InvalidArgumentException('Payout amount exceeds total employee debt.');
                }
                $allocations = [];
                $left = $amount;
                foreach ($candidates as $candidate) {
                    if ($left <= 0) {
                        break;
                    }
                    $take = min($left, $candidate['entity']->getRemainingAmount());
                    if ($take <= 0) {
                        continue;
                    }
                    $allocations[] = [
                        'type' => $candidate['type'],
                        'id' => $candidate['id'],
                        'entity' => $candidate['entity'],
                        'amount' => $take,
                    ];
                    $left -= $take;
                }
                if ($left > 0 || $allocations === []) {
                    throw new InvalidArgumentException('Payout amount exceeds total employee debt.');
                }
                $total = $amount;
            }

            $expense = $this->operations->createExpense(
                $walletId,
                $total,
                $currency,
                $date,
                $categoryId,
                $description,
            );
            $paidAt = $expense['date'];
            $transactionId = $expense['transactionId'];
            $transferredAt = new DateTimeImmutable();

            foreach ($allocations as $allocation) {
                $type = $allocation['type'];
                $id = $allocation['id'];
                $entity = $allocation['entity'];
                $entity->applyPayout($allocation['amount'], $paidAt, $walletId, $transactionId);
                $this->saveSource($type, $entity);
                $this->payouts->save(new PayrollPayout(
                    $employeeId,
                    $type,
                    $id,
                    $allocation['amount'],
                    $paidAt,
                    $walletId,
                    $transactionId,
                ));
                if ($entity->isPaid()) {
                    $this->enforcement->markSourceTransferred($type, $id, $transferredAt);
                }
                $this->syncNdfl($type, $entity);
            }

            return [
                'transactionId' => $transactionId,
                'amount' => $total,
                'date' => $paidAt,
            ];
        });
    }

    private function assertSourceType(string $sourceType): void
    {
        $allowed = array_map(
            static fn(PayrollPayoutSourceType $type): string => $type->value,
            PayrollPayoutSourceType::cases(),
        );
        if (!in_array($sourceType, $allowed, true)) {
            throw new InvalidArgumentException('Unknown payout source type.');
        }
    }

    private function findTarget(
        string $sourceType,
        int $sourceId,
    ): PayrollPayment|VacationCalculation|EmployeeBenefit|SeveranceCalculation {
        return match ($sourceType) {
            PayrollPayoutSourceType::PAYROLL->value => $this->payments->findById($sourceId)
                ?? throw PayrollPaymentNotFoundException::forId($sourceId),
            PayrollPayoutSourceType::VACATION->value => $this->vacations->findById($sourceId)
                ?? throw VacationCalculationNotFoundException::forId($sourceId),
            PayrollPayoutSourceType::BENEFIT->value => $this->benefits->findById($sourceId)
                ?? throw BenefitNotFoundException::forId($sourceId),
            PayrollPayoutSourceType::SEVERANCE->value => $this->severances->findById($sourceId)
                ?? throw SeveranceCalculationNotFoundException::forId($sourceId),
            default => throw new InvalidArgumentException('Unknown payout source type.'),
        };
    }

    /**
     * @param array{
     *     payroll: list<PayrollPayment>,
     *     vacation: list<VacationCalculation>,
     *     benefit: list<EmployeeBenefit>,
     *     severance: list<SeveranceCalculation>
     * } $locked
     */
    private function findInLocked(
        array $locked,
        string $sourceType,
        int $sourceId,
    ): PayrollPayment|VacationCalculation|EmployeeBenefit|SeveranceCalculation|null {
        $items = match ($sourceType) {
            PayrollPayoutSourceType::PAYROLL->value => $locked['payroll'],
            PayrollPayoutSourceType::VACATION->value => $locked['vacation'],
            PayrollPayoutSourceType::BENEFIT->value => $locked['benefit'],
            PayrollPayoutSourceType::SEVERANCE->value => $locked['severance'],
            default => [],
        };
        foreach ($items as $item) {
            if ($item->getId() === $sourceId) {
                return $item;
            }
        }

        return null;
    }

    private function assertTargetPayable(
        string $sourceType,
        PayrollPayment|VacationCalculation|EmployeeBenefit|SeveranceCalculation $target,
    ): void {
        if ($sourceType === PayrollPayoutSourceType::PAYROLL->value && $target instanceof PayrollPayment) {
            if ($target->isCancelled()) {
                throw PayrollPaymentCancelledException::create();
            }
            if ($target->isPaid() || $target->getRemainingAmount() <= 0) {
                throw PayrollPaymentAlreadyPaidException::create();
            }

            return;
        }
        if ($sourceType === PayrollPayoutSourceType::VACATION->value && $target instanceof VacationCalculation) {
            if (!$target->isApproved() && !$target->isPartiallyPaid()) {
                throw VacationStatusConflictException::cannotTransition($target->getStatus(), 'paid');
            }

            return;
        }
        if ($sourceType === PayrollPayoutSourceType::BENEFIT->value && $target instanceof EmployeeBenefit) {
            if ($target->isInformational()) {
                throw BenefitInformationalException::cannotPay();
            }
            if (!$target->isApproved() && !$target->isPartiallyPaid()) {
                throw BenefitStatusConflictException::cannotTransition($target->getStatus(), 'paid');
            }

            return;
        }
        if ($sourceType === PayrollPayoutSourceType::SEVERANCE->value && $target instanceof SeveranceCalculation) {
            if (!$target->isApproved() && !$target->isPartiallyPaid()) {
                throw SeveranceStatusConflictException::cannotTransition($target->getStatus(), 'paid');
            }

            return;
        }
        throw new InvalidArgumentException('Payout source type mismatch.');
    }

    /**
     * @param array{
     *     payroll: list<PayrollPayment>,
     *     vacation: list<VacationCalculation>,
     *     benefit: list<EmployeeBenefit>,
     *     severance: list<SeveranceCalculation>
     * } $locked
     *
     * @return list<array{
     *     date: DateTimeImmutable,
     *     priority: int,
     *     type: string,
     *     id: int,
     *     entity: PayrollPayment|VacationCalculation|EmployeeBenefit|SeveranceCalculation
     * }>
     */
    private function eligibleCandidates(array $locked, string $currency): array
    {
        $candidates = [];
        foreach ($locked['payroll'] as $payment) {
            $id = $payment->getId();
            if ($id === null || $payment->isCancelled() || $payment->isPaid() || $payment->getRemainingAmount() <= 0) {
                continue;
            }
            if ($payment->getCurrency() !== $currency) {
                continue;
            }
            $candidates[] = [
                'date' => $payment->getPeriodStart(),
                'priority' => 0,
                'type' => PayrollPayoutSourceType::PAYROLL->value,
                'id' => $id,
                'entity' => $payment,
            ];
        }
        foreach ($locked['vacation'] as $vacation) {
            $id = $vacation->getId();
            if ($id === null || $vacation->getRemainingAmount() <= 0) {
                continue;
            }
            if (!$vacation->isApproved() && !$vacation->isPartiallyPaid()) {
                continue;
            }
            if ($vacation->getEmployee()->getCurrency() !== $currency) {
                continue;
            }
            $candidates[] = [
                'date' => $vacation->getStartDate(),
                'priority' => 1,
                'type' => PayrollPayoutSourceType::VACATION->value,
                'id' => $id,
                'entity' => $vacation,
            ];
        }
        foreach ($locked['benefit'] as $benefit) {
            $id = $benefit->getId();
            if ($id === null || $benefit->isInformational() || $benefit->getRemainingAmount() <= 0) {
                continue;
            }
            if (!$benefit->isApproved() && !$benefit->isPartiallyPaid()) {
                continue;
            }
            if ($benefit->getEmployee()->getCurrency() !== $currency) {
                continue;
            }
            $candidates[] = [
                'date' => $benefit->getStartDate(),
                'priority' => 2,
                'type' => PayrollPayoutSourceType::BENEFIT->value,
                'id' => $id,
                'entity' => $benefit,
            ];
        }
        foreach ($locked['severance'] as $severance) {
            $id = $severance->getId();
            if ($id === null || $severance->getRemainingAmount() <= 0) {
                continue;
            }
            if (!$severance->isApproved() && !$severance->isPartiallyPaid()) {
                continue;
            }
            if ($severance->getEmployee()->getCurrency() !== $currency) {
                continue;
            }
            $candidates[] = [
                'date' => $severance->getTerminationDate(),
                'priority' => 3,
                'type' => PayrollPayoutSourceType::SEVERANCE->value,
                'id' => $id,
                'entity' => $severance,
            ];
        }

        usort(
            $candidates,
            static fn(array $a, array $b): int => [
                $a['date']->getTimestamp(),
                $a['priority'],
                $a['id'],
            ] <=> [
                $b['date']->getTimestamp(),
                $b['priority'],
                $b['id'],
            ],
        );

        return $candidates;
    }

    private function sourceCurrency(
        string $sourceType,
        PayrollPayment|VacationCalculation|EmployeeBenefit|SeveranceCalculation $source,
        Employee $employee,
    ): string {
        if ($sourceType === PayrollPayoutSourceType::PAYROLL->value && $source instanceof PayrollPayment) {
            return $source->getCurrency();
        }

        return $employee->getCurrency();
    }

    private function saveSource(
        string $sourceType,
        PayrollPayment|VacationCalculation|EmployeeBenefit|SeveranceCalculation $entity,
    ): void {
        match ($sourceType) {
            PayrollPayoutSourceType::PAYROLL->value => $this->payments->save($entity instanceof PayrollPayment ? $entity : throw new InvalidArgumentException()),
            PayrollPayoutSourceType::VACATION->value => $this->vacations->save($entity instanceof VacationCalculation ? $entity : throw new InvalidArgumentException()),
            PayrollPayoutSourceType::BENEFIT->value => $this->benefits->save($entity instanceof EmployeeBenefit ? $entity : throw new InvalidArgumentException()),
            PayrollPayoutSourceType::SEVERANCE->value => $this->severances->save($entity instanceof SeveranceCalculation ? $entity : throw new InvalidArgumentException()),
            default => throw new InvalidArgumentException('Unknown payout source type.'),
        };
    }

    private function syncNdfl(
        string $sourceType,
        PayrollPayment|VacationCalculation|EmployeeBenefit|SeveranceCalculation $entity,
    ): void {
        match ($sourceType) {
            PayrollPayoutSourceType::PAYROLL->value => $this->ndfl->syncPayrollPayment($entity instanceof PayrollPayment ? $entity : throw new InvalidArgumentException()),
            PayrollPayoutSourceType::VACATION->value => $this->ndfl->syncVacation($entity instanceof VacationCalculation ? $entity : throw new InvalidArgumentException()),
            PayrollPayoutSourceType::BENEFIT->value => $this->ndfl->syncBenefit($entity instanceof EmployeeBenefit ? $entity : throw new InvalidArgumentException()),
            PayrollPayoutSourceType::SEVERANCE->value => $this->ndfl->syncSeverance($entity instanceof SeveranceCalculation ? $entity : throw new InvalidArgumentException()),
            default => throw new InvalidArgumentException('Unknown payout source type.'),
        };
    }

    private function notFound(string $sourceType, int $id): \Throwable
    {
        return match ($sourceType) {
            PayrollPayoutSourceType::PAYROLL->value => PayrollPaymentNotFoundException::forId($id),
            PayrollPayoutSourceType::VACATION->value => VacationCalculationNotFoundException::forId($id),
            PayrollPayoutSourceType::BENEFIT->value => BenefitNotFoundException::forId($id),
            PayrollPayoutSourceType::SEVERANCE->value => SeveranceCalculationNotFoundException::forId($id),
            default => new InvalidArgumentException('Unknown payout source type.'),
        };
    }

    private function alreadyPaid(string $sourceType): \Throwable
    {
        return match ($sourceType) {
            PayrollPayoutSourceType::PAYROLL->value => PayrollPaymentAlreadyPaidException::create(),
            PayrollPayoutSourceType::VACATION->value => VacationStatusConflictException::cannotTransition('paid', 'paid'),
            PayrollPayoutSourceType::BENEFIT->value => BenefitStatusConflictException::cannotTransition('paid', 'paid'),
            PayrollPayoutSourceType::SEVERANCE->value => SeveranceStatusConflictException::cannotTransition('paid', 'paid'),
            default => new InvalidArgumentException('Unknown payout source type.'),
        };
    }
}
