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

namespace App\Module\PaymentSchedule\Application\Service;

use App\Module\Category\Domain\Entity\Category;
use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\PaymentSchedule\Domain\Entity\ScheduledPayment;
use App\Module\PaymentSchedule\Domain\Enum\ScheduledPaymentDirection;
use App\Module\PaymentSchedule\Domain\Enum\ScheduledPaymentStatus;
use App\Module\PaymentSchedule\Domain\Exception\ScheduledPaymentNotFoundException;
use App\Module\PaymentSchedule\Domain\Exception\ScheduledPaymentStateException;
use App\Module\PaymentSchedule\Domain\Repository\ScheduledPaymentRepositoryInterface;
use App\Module\PaymentSchedule\Domain\Service\ScheduledPaymentServiceInterface;
use App\Module\PaymentSchedule\Domain\ValueObject\CashFlowForecastDay;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Exception\TransactionNotFoundException;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Domain\Money\Money;
use App\Shared\Event\AutomationEvent;
use App\Shared\Event\AutomationEventContext;
use App\Shared\Event\BusinessEvent;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;
use function sprintf;

final class ScheduledPaymentService implements ScheduledPaymentServiceInterface
{
    public function __construct(
        private readonly ScheduledPaymentRepositoryInterface $scheduledPayments,
        private readonly TransactionRepositoryInterface $transactions,
        private readonly WalletRepositoryInterface $wallets,
        private readonly CategoryRepositoryInterface $categories,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ProjectRepositoryInterface $projectRepository,
        private readonly DatabaseInterface $database,
        private readonly CurrencyServiceInterface $currencyService,
        private readonly SettingsServiceInterface $settingsService,
        private readonly ?DepartmentRepositoryInterface $departmentRepository = null,
    ) {
    }

    /**
     * @param list<int>|null $allowedProjectIds
     * @return list<ScheduledPayment>
     */
    public function findAll(
        ?int $walletId = null,
        ?string $direction = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
    ): array {
        $this->overdueDetection(new DateTimeImmutable('today'));

        return $this->scheduledPayments->findAll($walletId, $direction, $status, $from, $to, $allowedProjectIds, $departmentId);
    }

    public function findById(int $id): ?ScheduledPayment
    {
        return $this->scheduledPayments->findById($id);
    }

    public function create(
        DateTimeImmutable $dueDate,
        int $amount,
        string $direction,
        string $currency = 'RUB',
        ?int $counterpartyId = null,
        ?int $contractId = null,
        ?int $invoiceId = null,
        ?int $walletId = null,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $projectId = null,
        ?int $departmentId = null,
    ): ScheduledPayment {
        $this->assertDirection($direction);
        $this->assertPositiveAmount($amount, $currency);
        $this->assertCurrency($currency);
        if ($walletId !== null) {
            $this->getWallet($walletId);
        }
        if ($categoryId !== null) {
            $this->getCategory($categoryId);
        }
        if ($projectId !== null && $this->projectRepository->findById($projectId) === null) {
            throw ProjectNotFoundException::forId($projectId);
        }

        $this->assertDepartment($departmentId);

        $payment = new ScheduledPayment(
            $dueDate,
            $amount,
            $direction,
            $currency,
            $counterpartyId,
            $contractId,
            $invoiceId,
            $walletId,
            $categoryId,
            $description,
            $projectId,
        );
        $payment->changeDepartment($departmentId);
        $this->scheduledPayments->save($payment);
        $this->publishAutomation(
            'scheduled_payment.created',
            $payment,
            [],
            $this->automationSnapshot($payment),
        );

        return $payment;
    }

    public function update(int $id, array $fields): ScheduledPayment
    {
        $payment = $this->getPayment($id);

        if (array_key_exists('departmentId', $fields)) {
            $departmentId = $fields['departmentId'] === null ? null : (int) $fields['departmentId'];
            $this->assertDepartment($departmentId);
            $payment->changeDepartment($departmentId);
        }

        if (array_key_exists('cancel', $fields) && (bool) $fields['cancel'] === true) {
            if ($payment->isClosed()) {
                throw ScheduledPaymentStateException::forMessage('Scheduled payment is already closed.');
            }
            $payment->cancel();
            $this->scheduledPayments->save($payment);

            return $payment;
        }

        $dueDate = $payment->getDueDate();
        $amount = $payment->getAmount();
        $direction = $payment->getDirection();
        $currency = $payment->getCurrency();
        $counterpartyId = $payment->getCounterpartyId();
        $contractId = $payment->getContractId();
        $invoiceId = $payment->getInvoiceId();
        $walletId = $payment->getWalletId();
        $categoryId = $payment->getCategoryId();
        $description = $payment->getDescription();

        if (array_key_exists('dueDate', $fields) && $fields['dueDate'] !== null && $fields['dueDate'] !== '') {
            $dueDate = new DateTimeImmutable((string) $fields['dueDate']);
        }
        if (array_key_exists('amount', $fields) && $fields['amount'] !== null && $fields['amount'] !== '') {
            $amount = (int) $fields['amount'];
            $newCurrency = array_key_exists('currency', $fields) && $fields['currency'] !== null && $fields['currency'] !== ''
                ? (string) $fields['currency']
                : $payment->getCurrency();
            $this->assertPositiveAmount($amount, $newCurrency);
        }
        if (array_key_exists('direction', $fields) && $fields['direction'] !== null && $fields['direction'] !== '') {
            $direction = (string) $fields['direction'];
            $this->assertDirection($direction);
        }
        if (array_key_exists('currency', $fields) && $fields['currency'] !== null && $fields['currency'] !== '') {
            $currency = (string) $fields['currency'];
            $this->assertCurrency($currency);
        }

        if (array_key_exists('walletId', $fields)) {
            $walletId = $this->nullableIntField($fields['walletId']);
            if ($walletId !== null) {
                $this->getWallet($walletId);
            }
        }
        if (array_key_exists('categoryId', $fields)) {
            $categoryId = $this->nullableIntField($fields['categoryId']);
            if ($categoryId !== null) {
                $this->getCategory($categoryId);
            }
        }
        if (array_key_exists('counterpartyId', $fields)) {
            $counterpartyId = $this->nullableIntField($fields['counterpartyId']);
        }
        if (array_key_exists('contractId', $fields)) {
            $contractId = $this->nullableIntField($fields['contractId']);
        }
        if (array_key_exists('invoiceId', $fields)) {
            $invoiceId = $this->nullableIntField($fields['invoiceId']);
        }
        if (array_key_exists('description', $fields)) {
            $description = $fields['description'] !== null && $fields['description'] !== ''
                ? (string) $fields['description']
                : null;
        }

        $projectId = $payment->getProjectId();
        if (array_key_exists('projectId', $fields)) {
            $projectId = $this->nullableIntField($fields['projectId']);
            if ($projectId !== null && $this->projectRepository->findById($projectId) === null) {
                throw ProjectNotFoundException::forId($projectId);
            }
        }

        if ($amount < $payment->getPaidAmount()) {
            throw ScheduledPaymentStateException::forMessage(
                'Amount must not be less than already paid amount.',
            );
        }

        $payment->changeDetails(
            $dueDate,
            $amount,
            $direction,
            $currency,
            $counterpartyId,
            $contractId,
            $invoiceId,
            $walletId,
            $categoryId,
            $description,
            $projectId,
        );
        $this->scheduledPayments->save($payment);

        return $payment;
    }

    public function markPaid(int $scheduledId, int $transactionId, int $amount): ScheduledPayment
    {
        // FOR UPDATE внутри транзакции: два параллельных POST не превысят
        // outstanding — второй увидит уже обновлённую строку.
        $automationBefore = [];
        $automationAfter = [];
        $payment = $this->database->transaction(function () use ($scheduledId, $transactionId, $amount, &$automationBefore, &$automationAfter): ScheduledPayment {
            $payment = $this->scheduledPayments->findByIdForUpdate($scheduledId);

            if ($payment === null) {
                throw ScheduledPaymentNotFoundException::forId($scheduledId);
            }

            if ($payment->getStatus() === ScheduledPaymentStatus::CANCELLED->value) {
                throw ScheduledPaymentStateException::forMessage('Cannot pay a cancelled scheduled payment.');
            }
            if ($payment->getStatus() === ScheduledPaymentStatus::PAID->value) {
                throw ScheduledPaymentStateException::forMessage('Scheduled payment is already paid.');
            }
            if ($amount <= 0) {
                throw new InvalidArgumentException('Payment amount must be positive.');
            }

            $transaction = $this->transactions->findById($transactionId);
            if ($transaction === null) {
                throw TransactionNotFoundException::forId($transactionId);
            }

            $expectedType = $payment->getDirection() === ScheduledPaymentDirection::IN->value
                ? Transaction::TYPE_INCOME
                : Transaction::TYPE_EXPENSE;
            if ($transaction->getType() !== $expectedType) {
                throw ScheduledPaymentStateException::forMessage(sprintf(
                    'Transaction type must be "%s" for this payment direction.',
                    $expectedType,
                ));
            }

            if ($amount > $payment->getOutstanding()) {
                throw ScheduledPaymentStateException::forMessage(
                    'Payment amount exceeds outstanding balance.',
                );
            }

            $automationBefore = $this->automationSnapshot($payment);
            $payment->registerPayment($amount);
            $this->scheduledPayments->save($payment);
            $automationAfter = $this->automationSnapshot($payment);

            return $payment;
        });

        if (($automationAfter['status'] ?? null) === ScheduledPaymentStatus::PAID->value) {
            $this->publishAutomation('scheduled_payment.paid', $payment, $automationBefore, $automationAfter);
        }

        return $payment;
    }

    public function delete(int $id): void
    {
        $this->scheduledPayments->delete($this->getPayment($id));
    }

    public function getForecast(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?string $baseCurrency = null,
    ): array {
        return $this->getPaymentCalendar(
            $from,
            $to,
            $walletId,
            $projectId,
            $legalEntityFilter,
            $baseCurrency,
        )['rows'];
    }

    /**
     * Прогноз платёжного календаря с метаданными остатка и состава кошельков.
     *
     * @return array{
     *     rows: list<CashFlowForecastDay>,
     *     meta: array{
     *         openingBalanceDate: string,
     *         actualBalance: int,
     *         actualBalanceDate: string,
     *         baseCurrency: string,
     *         wallets: list<array{id: int, name: string, currency: string, balance: int, balanceBase: int, isActive: bool}>,
     *         warnings: list<string>
     *     }
     * }
     */
    public function getPaymentCalendar(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?string $baseCurrency = null,
    ): array {
        if ($from > $to) {
            throw new InvalidArgumentException('From must be less than or equal to to.');
        }
        if ($walletId !== null) {
            $this->getWallet($walletId);
        }

        $today = new DateTimeImmutable('today');
        $this->overdueDetection($today);

        $base = strtoupper($baseCurrency ?? $this->settingsService->getDefaultCurrency());
        $warnings = [];

        if ($walletId !== null) {
            $wallets = [$this->getWallet($walletId)];
        } else {
            $wallets = array_values(array_filter(
                $this->wallets->findActive(),
                static fn (Wallet $wallet): bool => $wallet->getId() !== null,
            ));
        }

        $openingDate = $from <= $today ? $today : $from->modify('-1 day');
        $walletIds = array_map(static fn (Wallet $wallet): int => (int) $wallet->getId(), $wallets);
        $openingRaw = $this->transactions->sumSignedByWalletsUpTo(
            $openingDate,
            $walletId,
            $projectId,
            $legalEntityFilter,
        );
        $actualRaw = $this->transactions->sumSignedByWalletsUpTo(
            $today,
            $walletId,
            $projectId,
            $legalEntityFilter,
        );

        $openingBalance = 0;
        $actualBalance = 0;
        $walletMeta = [];
        foreach ($wallets as $wallet) {
            $id = (int) $wallet->getId();
            $rawOpening = (int) ($openingRaw[$id] ?? 0);
            $rawActual = (int) ($actualRaw[$id] ?? 0);
            $currency = strtoupper($wallet->getCurrency());
            $openingBase = $this->convertBalance($rawOpening, $currency, $base, $openingDate, $warnings);
            $actualBase = $this->convertBalance($rawActual, $currency, $base, $today, $warnings);
            $openingBalance += $openingBase;
            $actualBalance += $actualBase;
            $walletMeta[] = [
                'id' => $id,
                'name' => $wallet->getName(),
                'currency' => $currency,
                'balance' => $rawOpening,
                'balanceBase' => $openingBase,
                'isActive' => $wallet->isActive(),
            ];
        }

        $activeWalletIds = array_fill_keys($walletIds, true);
        $payments = $this->scheduledPayments->findForForecast($from, $to, $walletId, $projectId);

        /** @var array<string, list<array{amount: int, direction: string}>> $byDate */
        $byDate = [];
        foreach ($payments as $payment) {
            if ($payment->isClosed()) {
                continue;
            }
            $paymentWalletId = $payment->getWalletId();
            if ($paymentWalletId !== null && !isset($activeWalletIds[$paymentWalletId])) {
                continue;
            }
            $outstanding = $this->convertBalance(
                $payment->getOutstanding(),
                strtoupper($payment->getCurrency()),
                $base,
                $payment->getDueDate(),
                $warnings,
            );
            $byDate[$payment->getDueDate()->format('Y-m-d')][] = [
                'amount' => $outstanding,
                'direction' => $payment->getDirection(),
            ];
        }

        $rows = [];
        $cursor = $from;
        $balance = $openingBalance;

        while ($cursor <= $to) {
            $key = $cursor->format('Y-m-d');
            $inflow = 0;
            $outflow = 0;
            foreach ($byDate[$key] ?? [] as $payment) {
                if ($payment['direction'] === ScheduledPaymentDirection::IN->value) {
                    $inflow += $payment['amount'];
                } else {
                    $outflow += $payment['amount'];
                }
            }

            $rows[] = new CashFlowForecastDay($key, $balance, $inflow, $outflow, $balance + $inflow - $outflow);
            $balance = $balance + $inflow - $outflow;
            $cursor = $cursor->modify('+1 day');
        }

        return [
            'rows' => $rows,
            'meta' => [
                'openingBalanceDate' => $openingDate->format('Y-m-d'),
                'actualBalance' => $actualBalance,
                'actualBalanceDate' => $today->format('Y-m-d'),
                'baseCurrency' => $base,
                'wallets' => $walletMeta,
                'warnings' => array_values(array_unique($warnings)),
            ],
        ];
    }

    /**
     * @param list<string> $warnings
     */
    private function convertBalance(
        int $amount,
        string $fromCurrency,
        string $toCurrency,
        DateTimeImmutable $date,
        array &$warnings,
    ): int {
        if (strtoupper($fromCurrency) === strtoupper($toCurrency) || $amount === 0) {
            return $amount;
        }

        try {
            return $this->currencyService->convert($amount, $fromCurrency, $toCurrency, $date);
        } catch (CurrencyRateNotAvailableException) {
            $warnings[] = sprintf('currency_rate_unavailable:%s:%s', strtoupper($fromCurrency), strtoupper($toCurrency));

            return 0;
        }
    }

    public function overdueDetection(DateTimeImmutable $asOf): int
    {
        $count = 0;

        foreach ($this->scheduledPayments->findAll() as $payment) {
            $status = $payment->getStatus();
            if ($status !== ScheduledPaymentStatus::PLANNED->value
                && $status !== ScheduledPaymentStatus::PARTIALLY_PAID->value
                && $status !== ScheduledPaymentStatus::OVERDUE->value
            ) {
                continue;
            }
            if ($payment->getDueDate() >= $asOf) {
                continue;
            }

            $automationBefore = $this->automationSnapshot($payment);
            $payment->markOverdue();
            $this->scheduledPayments->save($payment);
            $count++;

            // Событие только при переходе в overdue (planned/partially_paid),
            // иначе повторный прог cron рассылал бы одно и то же уведомление.
            if ($status !== ScheduledPaymentStatus::OVERDUE->value) {
                $this->eventDispatcher->dispatch(new BusinessEvent(
                    'scheduled.due',
                    [
                        'paymentId' => $payment->getId(),
                        'description' => $payment->getDescription(),
                        'direction' => $payment->getDirection(),
                        'amount' => $payment->getAmount(),
                        'outstanding' => $payment->getOutstanding(),
                        'currency' => $payment->getCurrency(),
                        'dueAt' => $payment->getDueDate()->format('Y-m-d'),
                        'walletId' => $payment->getWalletId(),
                        'counterpartyId' => $payment->getCounterpartyId(),
                        'invoiceId' => $payment->getInvoiceId(),
                        'overdue' => '1',
                    ],
                    'payment:' . (string) $payment->getId(),
                ));
                $this->publishAutomation(
                    'scheduled_payment.overdue',
                    $payment,
                    $automationBefore,
                    $this->automationSnapshot($payment),
                );
            }
        }

        return $count;
    }

    /**
     * @return array<string, mixed>
     */
    private function automationSnapshot(ScheduledPayment $payment): array
    {
        return [
            'id' => $payment->getId(),
            'dueDate' => $payment->getDueDate()->format('Y-m-d'),
            'amount' => $payment->getAmount(),
            'paidAmount' => $payment->getPaidAmount(),
            'outstanding' => $payment->getOutstanding(),
            'currency' => $payment->getCurrency(),
            'direction' => $payment->getDirection(),
            'counterpartyId' => $payment->getCounterpartyId(),
            'contractId' => $payment->getContractId(),
            'invoiceId' => $payment->getInvoiceId(),
            'walletId' => $payment->getWalletId(),
            'categoryId' => $payment->getCategoryId(),
            'description' => $payment->getDescription(),
            'status' => $payment->getStatus(),
            'projectId' => $payment->getProjectId(),
            'departmentId' => $payment->getDepartmentId(),
            'recurringRuleId' => $payment->getRecurringRuleId(),
            'createdAt' => $payment->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $payment->getUpdatedAt()?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    private function publishAutomation(
        string $event,
        ScheduledPayment $payment,
        array $before,
        array $after,
    ): void {
        $id = $payment->getId();
        if ($id === null) {
            return;
        }

        $this->eventDispatcher->dispatch(new AutomationEvent(
            entity: 'scheduled_payment',
            event: $event,
            entityId: $id,
            legalEntityId: null,
            before: $before,
            after: $after,
            eventVersion: AutomationEvent::nextVersion(),
            occurredAt: new DateTimeImmutable(),
            causationChain: AutomationEventContext::chain(),
        ));
    }

    private function getPayment(int $id): ScheduledPayment
    {
        $payment = $this->scheduledPayments->findById($id);

        if ($payment === null) {
            throw ScheduledPaymentNotFoundException::forId($id);
        }

        return $payment;
    }

    private function getWallet(int $id): Wallet
    {
        $wallet = $this->wallets->findById($id);

        if ($wallet === null) {
            throw WalletNotFoundException::forId($id);
        }

        return $wallet;
    }

    private function getCategory(int $id): Category
    {
        $category = $this->categories->findById($id);

        if ($category === null) {
            throw CategoryNotFoundException::forId($id);
        }

        return $category;
    }

    private function assertDirection(string $direction): void
    {
        if (ScheduledPaymentDirection::tryFrom($direction) === null) {
            throw new InvalidArgumentException('Direction must be "in" or "out".');
        }
    }

    private function assertPositiveAmount(int $amount, ?string $currency = null): void
    {
        if (!Money::fromKopecks($amount, $currency)->isPositive()) {
            throw new InvalidArgumentException('Amount must be positive.');
        }
    }

    private function assertCurrency(string $currency): void
    {
        if ($currency === '' || strlen($currency) !== 3) {
            throw new InvalidArgumentException('Currency must be a 3-letter code.');
        }
    }

    private function nullableIntField(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * Остаток по кошельку (или по всем кошелькам) на день перед $from.
     */
    private function assertDepartment(?int $departmentId): void
    {
        if ($departmentId !== null && $this->departmentRepository?->findById($departmentId) === null) {
            throw DepartmentValidationException::invalidField('departmentId');
        }
    }

}