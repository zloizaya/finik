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

namespace App\Module\Invoice\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Contact\Domain\Exception\ContactNotFoundException;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyRequisiteServiceInterface;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Entity\InvoicePayment;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Enum\InvoiceStatus;
use App\Module\Invoice\Domain\Exception\InvoiceAlreadyPaidException;
use App\Module\Invoice\Domain\Exception\InvoiceCannotBeCancelledException;
use App\Module\Invoice\Domain\Exception\InvoiceNotFoundException;
use App\Module\Invoice\Domain\Exception\InvoiceNumberAlreadyExistsException;
use App\Module\Invoice\Domain\Exception\InvoicePaymentExceedsAmountException;
use App\Module\Invoice\Domain\Repository\InvoiceItemRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoicePaymentRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\Invoice\Domain\Service\InvoiceTotalsCalculator;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityRequisiteServiceInterface;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Cycle\Database\DatabaseInterface;
use App\Shared\Event\AutomationEvent;
use App\Shared\Event\AutomationEventContext;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\InvoiceEvent;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;
use function is_int;
use function is_string;
use function preg_match;

final readonly class InvoiceService implements InvoiceServiceInterface
{
    private const ENTITY_TYPE = 'invoice';

    public function __construct(
        private InvoiceRepositoryInterface $invoices,
        private InvoicePaymentRepositoryInterface $payments,
        private TransactionServiceInterface $transactions,
        private AuditServiceInterface $auditService,
        private CounterpartyRepositoryInterface $counterparties,
        private EventDispatcherInterface $eventDispatcher,
        private ProjectRepositoryInterface $projectRepository,
        private LegalEntityRepositoryInterface $legalEntityRepository,
        private DatabaseInterface $database,
        private ContactRepositoryInterface $contacts,
        private InvoiceItemRepositoryInterface $items,
        private InvoiceTotalsCalculator $calculator,
        private readonly ?DepartmentRepositoryInterface $departmentRepository = null,
        private readonly ?LegalEntityRequisiteServiceInterface $requisites = null,
        private readonly ?CounterpartyRequisiteServiceInterface $counterpartyRequisites = null,
    ) {
    }

    public function findById(int $id): ?Invoice
    {
        return $this->invoices->findById($id);
    }

    public function findAll(
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?int $contractId = null,
        bool $overdue = false,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
        ?int $departmentId = null,
    ): array {
        if ($overdue) {
            $this->overdueDetection(new DateTimeImmutable('today'));
        }

        return $this->invoices->findAll($kind, $status, $counterpartyId, $contractId, $from, $to, $includeDeleted, $departmentId);
    }

    /**
     * @param list<int>|null $allowedProjectIds
     * @return PaginatedResult<Invoice>
     */
    public function findPage(
        PaginationParams $params,
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?int $contractId = null,
        bool $overdue = false,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
        ?array $legalEntityFilter = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
        ?string $q = null,
        array $counterpartyIds = [],
        array $contactIds = [],
        ?string $sort = null,
        ?string $order = null,
    ): PaginatedResult {
        if ($overdue) {
            $this->overdueDetection(new DateTimeImmutable('today'));
        }

        return $this->invoices->findPage(
            $params,
            $kind,
            $status,
            $counterpartyId,
            $contractId,
            $from,
            $to,
            $includeDeleted,
            $legalEntityFilter,
            $allowedProjectIds,
            $departmentId,
            $q,
            $counterpartyIds,
            $contactIds,
            $sort,
            $order,
        );
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        return $this->invoices->findByCounterparty($counterpartyId);
    }

    public function findByContract(int $contractId): array
    {
        return $this->invoices->findByContract($contractId);
    }

    public function create(
        string $number,
        ?int $counterpartyId,
        string $kind,
        DateTimeImmutable $issuedAt,
        int $amount,
        ?DateTimeImmutable $dueAt = null,
        ?int $contractId = null,
        string $currency = 'RUB',
        ?string $description = null,
        ?int $projectId = null,
        ?int $legalEntityId = null,
        ?int $departmentId = null,
        ?int $dealId = null,
        ?int $contactId = null,
        int $discountPercent = 0,
        ?int $legalEntityRequisiteId = null,
        ?int $counterpartyRequisiteId = null,
    ): Invoice {
        $kindEnum = InvoiceKind::from($kind);

        if ($dealId !== null && $dealId < 1) {
            throw new \InvalidArgumentException('Invoice deal id must be positive.');
        }

        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('Invoice requires counterparty or contact.');
        }

        if ($contactId !== null) {
            $contact = $this->contacts->findById($contactId);
            if ($contact === null) {
                throw ContactNotFoundException::forId($contactId);
            }
            if ($counterpartyId !== null && $contact->getCounterpartyId() !== $counterpartyId) {
                throw new \InvalidArgumentException('Contact does not belong to counterparty.');
            }
        }

        // Договор существует только в контексте контрагента.
        if ($counterpartyId === null) {
            $contractId = null;
        }

        if ($this->invoices->existsNumber($counterpartyId, $number, null, $contactId)) {
            throw InvoiceNumberAlreadyExistsException::forNumber($number);
        }

        if ($projectId !== null && $this->projectRepository->findById($projectId) === null) {
            throw ProjectNotFoundException::forId($projectId);
        }

        if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
            throw LegalEntityNotFoundException::forId($legalEntityId);
        }
        // Юрлицо наследуется от контрагента, если не задано явно.
        if ($counterpartyId !== null) {
            $legalEntityId ??= $this->counterparties->findById($counterpartyId)?->getLegalEntityId();
        }

        $this->assertRequisite($legalEntityId, $legalEntityRequisiteId);
        $this->assertCounterpartyRequisite($counterpartyId, $counterpartyRequisiteId);
        $this->assertDepartment($departmentId);

        $invoice = new Invoice(
            $number,
            $counterpartyId,
            $kindEnum,
            $issuedAt,
            $amount,
            $dueAt,
            $contractId,
            $currency,
            $description,
            $projectId,
            $legalEntityId,
            $dealId,
            $contactId,
            $discountPercent,
            $legalEntityRequisiteId,
            $counterpartyRequisiteId,
        );
        $invoice->changeDepartment($departmentId);

        $this->invoices->save($invoice);

        $this->auditService->log(self::ENTITY_TYPE, (string) $invoice->getId(), AuditAction::Create);
        $this->auditDeal($invoice, 'deal.invoice_created');

        $this->publishCreated($invoice);
        $this->publishAutomation('invoice.created', $invoice, [], $this->automationSnapshot($invoice));

        return $invoice;
    }

    /**
     * Публикация регистрации платежа после успешного commit.
     *
     * Контекст — плоские скаляры: подписчики (Accounting, DealAutomation)
     * не зависят от модуля Invoice напрямую.
     */
    private function publishPaymentRegistered(InvoicePayment $payment): void
    {
        $paymentId = $payment->getId();
        if ($paymentId === null) {
            return;
        }

        $invoice = $this->invoices->findById($payment->getInvoiceId());
        if ($invoice === null) {
            return;
        }

        $this->eventDispatcher->dispatch(
            new BusinessEvent(
                InvoiceEvent::PAYMENT_REGISTERED,
                [
                    'invoiceId' => $invoice->getId(),
                    'dealId' => $invoice->getDealId(),
                    'paymentId' => $paymentId,
                    'amount' => $payment->getAmount(),
                    'paidAmount' => $invoice->getPaidAmount(),
                    'outstanding' => $invoice->getOutstanding(),
                    'fullyPaid' => $invoice->isPaid(),
                    'paidAt' => $payment->getPaidAt()->format('Y-m-d'),
                ],
                'invoice-payment:' . $paymentId,
            ),
        );
    }

    /**
     * Публикация создания счёта: модуль Approval на неё подписывается и заводит
     * заявку на согласование, если сумма превышает порог правила.
     */
    private function publishCreated(Invoice $invoice): void
    {
        $id = $invoice->getId();
        if ($id === null) {
            return;
        }

        $this->eventDispatcher->dispatch(
            new BusinessEvent(
                InvoiceEvent::CREATED,
                [
                    'invoiceId' => $id,
                    'kind' => $invoice->getKind(),
                    'amount' => abs($invoice->getAmount()),
                ],
                'invoice:' . $id,
            ),
        );
    }

    public function update(int $id, array $fields): Invoice
    {
        $invoice = $this->invoices->findById($id);
        if ($invoice === null) {
            throw InvoiceNotFoundException::forId($id);
        }

        if ($invoice->isSettled()) {
            throw InvoiceCannotBeCancelledException::create();
        }

        $before = $this->snapshot($invoice);
        $previousIssuedAt = $invoice->getIssuedAt();
        if (array_key_exists('departmentId', $fields)) {
            $departmentId = $fields['departmentId'] === null ? null : (int) $fields['departmentId'];
            $this->assertDepartment($departmentId);
            $invoice->changeDepartment($departmentId);
        }

        $issuedAt = $invoice->getIssuedAt();
        $dueAt = $invoice->getDueAt();
        $subtotal = $invoice->getSubtotal();
        $discountPercent = $invoice->getDiscountPercent();
        $currency = $invoice->getCurrency();
        $previousCounterpartyId = $invoice->getCounterpartyId();
        $counterpartyId = $invoice->getCounterpartyId();
        $contactId = $invoice->getContactId();
        $contractId = $invoice->getContractId();
        $description = $invoice->getDescription();

        if (array_key_exists('issuedAt', $fields) && $fields['issuedAt'] !== null && $fields['issuedAt'] !== '') {
            $issuedAt = new DateTimeImmutable((string) $fields['issuedAt']);
        }
        if (array_key_exists('dueAt', $fields) && $fields['dueAt'] !== null && $fields['dueAt'] !== '') {
            $dueAt = new DateTimeImmutable((string) $fields['dueAt']);
        } elseif (array_key_exists('dueAt', $fields)) {
            $dueAt = null;
        }
        if (array_key_exists('discountPercent', $fields)) {
            $rawDiscount = $fields['discountPercent'];
            if (!is_int($rawDiscount)
                && !(is_string($rawDiscount) && preg_match('/^\s*[+-]?\d+\s*$/', $rawDiscount) === 1)
            ) {
                throw new \InvalidArgumentException('Скидка должна быть целым числом от 0 до 100%.');
            }
            $discountPercent = (int) $rawDiscount;
            if ($discountPercent < 0 || $discountPercent > 100) {
                throw new \InvalidArgumentException('Скидка должна быть от 0 до 100%.');
            }
        }
        if (array_key_exists('amount', $fields) && $fields['amount'] !== null && $fields['amount'] !== '') {
            $subtotal = (int) $fields['amount'];
        }
        if (array_key_exists('currency', $fields) && $fields['currency'] !== null && $fields['currency'] !== '') {
            $currency = (string) $fields['currency'];
        }
        if (array_key_exists('counterpartyId', $fields)) {
            $counterpartyId = $fields['counterpartyId'] === null || $fields['counterpartyId'] === ''
                ? null
                : (int) $fields['counterpartyId'];
        }
        if (array_key_exists('contactId', $fields)) {
            $contactId = $fields['contactId'] === null || $fields['contactId'] === ''
                ? null
                : (int) $fields['contactId'];
        }
        if (array_key_exists('contractId', $fields) && ($fields['contractId'] === null || $fields['contractId'] === '')) {
            $contractId = null;
        } elseif (array_key_exists('contractId', $fields)) {
            $contractId = (int) $fields['contractId'];
        }

        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('Invoice requires counterparty or contact.');
        }

        if ($contactId !== null) {
            $contact = $this->contacts->findById($contactId);
            if ($contact === null) {
                throw ContactNotFoundException::forId($contactId);
            }
            if ($counterpartyId !== null && $contact->getCounterpartyId() !== $counterpartyId) {
                throw new \InvalidArgumentException('Contact does not belong to counterparty.');
            }
        }

        // Договор существует только в контексте контрагента.
        if ($counterpartyId === null) {
            $contractId = null;
        }
        if (array_key_exists('description', $fields)) {
            $description = $fields['description'] !== null && $fields['description'] !== ''
                ? (string) $fields['description']
                : null;
        }

        if (array_key_exists('projectId', $fields)) {
            $projectId = $fields['projectId'] === null || $fields['projectId'] === ''
                ? null
                : (int) $fields['projectId'];

            if ($projectId !== null && $this->projectRepository->findById($projectId) === null) {
                throw ProjectNotFoundException::forId($projectId);
            }

            $invoice->changeProject($projectId);
        }

        if (array_key_exists('legalEntityId', $fields)) {
            $legalEntityId = $fields['legalEntityId'] === null || $fields['legalEntityId'] === ''
                ? null
                : (int) $fields['legalEntityId'];

            if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
                throw LegalEntityNotFoundException::forId($legalEntityId);
            }

            $invoice->changeLegalEntity($legalEntityId);
            if (!array_key_exists('legalEntityRequisiteId', $fields)) {
                $invoice->changeLegalEntityRequisiteId(null);
            }
        }

        if (array_key_exists('legalEntityRequisiteId', $fields)) {
            $legalEntityRequisiteId = $fields['legalEntityRequisiteId'] === null || $fields['legalEntityRequisiteId'] === ''
                ? null
                : (int) $fields['legalEntityRequisiteId'];
            $this->assertRequisite($invoice->getLegalEntityId(), $legalEntityRequisiteId);
            $invoice->changeLegalEntityRequisiteId($legalEntityRequisiteId);
        }

        if ($counterpartyId !== $previousCounterpartyId && !array_key_exists('counterpartyRequisiteId', $fields)) {
            $invoice->changeCounterpartyRequisiteId(null);
        }
        if (array_key_exists('counterpartyRequisiteId', $fields)) {
            $counterpartyRequisiteId = $fields['counterpartyRequisiteId'] === null || $fields['counterpartyRequisiteId'] === ''
                ? null
                : (int) $fields['counterpartyRequisiteId'];
            $this->assertCounterpartyRequisite($counterpartyId, $counterpartyRequisiteId);
            $invoice->changeCounterpartyRequisiteId($counterpartyRequisiteId);
        }

        if (array_key_exists('dealId', $fields) || array_key_exists('deal_id', $fields)) {
            $rawDealId = array_key_exists('dealId', $fields) ? $fields['dealId'] : $fields['deal_id'];
            $dealId = $rawDealId === null || $rawDealId === '' ? null : (int) $rawDealId;
            if ($dealId !== null && $dealId < 1) {
                throw new \InvalidArgumentException('Invoice deal id must be positive.');
            }
            $invoice->changeDealId($dealId);
        }

        $newNumber = null;
        if (array_key_exists('number', $fields) && $fields['number'] !== null && $fields['number'] !== '') {
            $newNumber = (string) $fields['number'];
            if ($this->invoices->existsNumber($counterpartyId, $newNumber, $id, $contactId)) {
                throw InvoiceNumberAlreadyExistsException::forNumber($newNumber);
            }
        }

        $items = $this->items->findByInvoice($id);
        $hasItems = $items !== [];
        if ($hasItems) {
            if (array_key_exists('amount', $fields)
                && $fields['amount'] !== null
                && $fields['amount'] !== ''
                && (int) $fields['amount'] < $invoice->getPaidAmount()
            ) {
                throw new \InvalidArgumentException('Сумма счёта не может быть меньше оплаченной суммы.');
            }
            $totals = $this->calculator->calculate($items, $discountPercent);
        } else {
            $totals = $this->calculator->calculateManual($subtotal, $discountPercent);
        }
        if ($totals->amount < $invoice->getPaidAmount()) {
            throw new \InvalidArgumentException('Сумма счёта не может быть меньше оплаченной суммы.');
        }

        $this->database->transaction(function () use (
            $invoice,
            $previousIssuedAt,
            $issuedAt,
            $dueAt,
            $subtotal,
            $currency,
            $counterpartyId,
            $contractId,
            $description,
            $contactId,
            $discountPercent,
            $newNumber,
            $items,
            $hasItems,
            $totals,
        ): void {
            $invoice->changeDetails(
                $issuedAt,
                $dueAt,
                $hasItems ? $totals->subtotal : $subtotal,
                $currency,
                $counterpartyId,
                $contractId,
                $description,
                $contactId,
                $discountPercent,
            );
            if ($newNumber !== null) {
                $invoice->changeNumber($newNumber);
            }

            $invoice->applyCalculatedTotals($totals);
            if ($hasItems) {
                foreach ($totals->lines as $line) {
                    $item = $items[$line->index] ?? null;
                    if ($item === null) {
                        continue;
                    }
                    if ($item->applyCalculatedAmounts($line->amount, $line->vatAmount)) {
                        $this->items->save($item);
                    }
                }
            }

            $this->invoices->save($invoice);
            $this->publishUpdated($invoice, $previousIssuedAt);
        });
        $this->auditUpdateWithDiff($invoice, $before);

        return $invoice;
    }

    private function publishUpdated(Invoice $invoice, DateTimeImmutable $previousIssuedAt): void
    {
        $id = $invoice->getId();
        if ($id === null) {
            return;
        }

        $issuedAt = $invoice->getIssuedAt();
        if ($previousIssuedAt->format('Y-m-d') === $issuedAt->format('Y-m-d')) {
            return;
        }

        $this->eventDispatcher->dispatch(
            new BusinessEvent(
                InvoiceEvent::UPDATED,
                [
                    'invoiceId' => $id,
                    'issuedAt' => $issuedAt->format('Y-m-d'),
                    'previousIssuedAt' => $previousIssuedAt->format('Y-m-d'),
                ],
                'invoice:' . $id . ':updated',
            ),
        );
    }

    public function send(int $id): Invoice
    {
        $invoice = $this->invoices->findById($id);
        if ($invoice === null) {
            throw InvoiceNotFoundException::forId($id);
        }
        if ($invoice->isCancelled()) {
            throw InvoiceCannotBeCancelledException::create();
        }

        $statusBefore = $invoice->getStatus();
        $automationBefore = $this->automationSnapshot($invoice);
        $invoice->send();
        $this->invoices->save($invoice);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $invoice->getId(),
            AuditAction::Update,
            null,
            ['status' => ['from' => $statusBefore, 'to' => $invoice->getStatus()]],
        );
        $this->auditDeal($invoice, 'deal.invoice_sent');
        $this->publishAutomation('invoice.sent', $invoice, $automationBefore, $this->automationSnapshot($invoice));

        return $invoice;
    }

    public function cancel(int $id): Invoice
    {
        $invoice = $this->invoices->findById($id);
        if ($invoice === null) {
            throw InvoiceNotFoundException::forId($id);
        }

        if ($invoice->isSettled() || $invoice->getPaidAmount() > 0) {
            throw InvoiceCannotBeCancelledException::create();
        }

        $statusBefore = $invoice->getStatus();
        $automationBefore = $this->automationSnapshot($invoice);
        $invoice->cancel();
        $this->invoices->save($invoice);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $invoice->getId(),
            AuditAction::Update,
            null,
            ['status' => ['from' => $statusBefore, 'to' => $invoice->getStatus()]],
        );
        $this->auditDeal($invoice, 'deal.invoice_cancelled');
        $this->publishAutomation('invoice.cancelled', $invoice, $automationBefore, $this->automationSnapshot($invoice));

        return $invoice;
    }

    public function registerPayment(
        int $invoiceId,
        int $amount,
        DateTimeImmutable $date,
        int $walletId,
        ?int $transactionId = null,
        ?string $method = null,
        ?string $source = null,
    ): InvoicePayment {
        // FOR UPDATE внутри транзакции: два параллельных платежа по одному счёту
        // не превысят outstanding — второй увидит уже обновлённую строку.
        $automationBefore = [];
        $automationAfter = [];
        $payment = $this->database->transaction(function () use ($invoiceId, $amount, $date, $walletId, $transactionId, $method, $source, &$automationBefore, &$automationAfter): InvoicePayment {
            $invoice = $this->invoices->findByIdForUpdate($invoiceId);
            if ($invoice === null) {
                throw InvoiceNotFoundException::forId($invoiceId);
            }
            if ($invoice->isCancelled()) {
                throw InvoiceCannotBeCancelledException::create();
            }

            $outstanding = $invoice->getOutstanding();
            if ($outstanding <= 0) {
                throw InvoiceAlreadyPaidException::create();
            }
            if ($amount > $outstanding) {
                throw InvoicePaymentExceedsAmountException::create();
            }

            if ($transactionId === null) {
                $description = 'Оплата счёта ' . $invoice->getNumber();
                if ($invoice->getKind() === InvoiceKind::RECEIVABLE->value) {
                    $transaction = $this->transactions->createIncome(
                        $walletId,
                        $amount,
                        $date,
                        description: $description,
                        counterpartyId: $invoice->getCounterpartyId(),
                        projectId: $invoice->getProjectId(),
                    );
                } else {
                    $transaction = $this->transactions->createExpense(
                        $walletId,
                        $amount,
                        $date,
                        description: $description,
                        counterpartyId: $invoice->getCounterpartyId(),
                        projectId: $invoice->getProjectId(),
                    );
                }
                $transactionId = $transaction->getId();
            }

            if ($transactionId === null) {
                throw new \RuntimeException('Failed to create payment transaction.');
            }

            $payment = new InvoicePayment($invoiceId, $transactionId, $amount, $date, $source, $method);
            $this->payments->save($payment);

            $paidBefore = $invoice->getPaidAmount();
            $statusBefore = $invoice->getStatus();
            $automationBefore = $this->automationSnapshot($invoice);
            $invoice->registerPayment($amount);
            $this->invoices->save($invoice);
            $automationAfter = $this->automationSnapshot($invoice);

            $this->auditService->log(
                self::ENTITY_TYPE,
                (string) $invoice->getId(),
                AuditAction::Update,
                null,
                [
                    'paidAmount' => ['from' => $paidBefore, 'to' => $invoice->getPaidAmount()],
                    'status' => ['from' => $statusBefore, 'to' => $invoice->getStatus()],
                ],
            );
            $this->auditDeal($invoice, 'deal.payment_registered', [
                'paymentId' => $payment->getId(),
                'paidAmount' => $amount,
            ]);

            return $payment;
        });

        // Событие публикуется ПОСЛЕ commit: обработчик (проводки, авто-успех)
        // не должен откатывать уже зафиксированный платёж.
        $this->publishPaymentRegistered($payment);

        $invoice = $this->invoices->findById($invoiceId);
        if ($invoice !== null && ($automationAfter['status'] ?? null) === 'paid') {
            $this->publishAutomation('invoice.paid', $invoice, $automationBefore, $automationAfter);
        }

        return $payment;
    }

    public function getPayments(int $invoiceId): array
    {
        return $this->payments->findByInvoice($invoiceId);
    }

    public function getOutstanding(int $invoiceId): int
    {
        $invoice = $this->invoices->findById($invoiceId);
        if ($invoice === null) {
            throw InvoiceNotFoundException::forId($invoiceId);
        }

        return $invoice->getOutstanding();
    }

    public function detachPaymentsByTransaction(int $transactionId): void
    {
        foreach ($this->payments->findByTransaction($transactionId) as $payment) {
            $invoice = $this->invoices->findById($payment->getInvoiceId());
            $this->payments->delete($payment);

            if ($invoice === null) {
                continue;
            }

            $paidBefore = $invoice->getPaidAmount();
            $statusBefore = $invoice->getStatus();
            $invoice->reversePayment($payment->getAmount());
            $this->invoices->save($invoice);

            $this->auditService->log(
                self::ENTITY_TYPE,
                (string) $invoice->getId(),
                AuditAction::Update,
                null,
                [
                    'paidAmount' => ['from' => $paidBefore, 'to' => $invoice->getPaidAmount()],
                    'status' => ['from' => $statusBefore, 'to' => $invoice->getStatus()],
                ],
            );
        }
    }

    public function overdueDetection(DateTimeImmutable $asOf): int
    {
        $count = 0;

        foreach ($this->invoices->findUnpaid() as $invoice) {
            $status = $invoice->getStatus();
            if ($status !== InvoiceStatus::SENT->value
                && $status !== InvoiceStatus::PARTIALLY_PAID->value
                && $status !== InvoiceStatus::OVERDUE->value
            ) {
                continue;
            }

            $dueAt = $invoice->getDueAt();
            if ($dueAt === null || $dueAt >= $asOf) {
                continue;
            }

            $automationBefore = $this->automationSnapshot($invoice);
            $invoice->markOverdue();
            $this->invoices->save($invoice);
            $count++;

            // Событие только при фактическом переходе в overdue: статус OVERDUE
            // тоже попадает в выборку, повторно уведомлять о нём не нужно.
            if ($status !== InvoiceStatus::OVERDUE->value) {
                $counterpartyId = $invoice->getCounterpartyId();
                $this->eventDispatcher->dispatch(new BusinessEvent(
                    'invoice.overdue',
                    [
                        'invoiceId' => $invoice->getId(),
                        'invoiceNumber' => $invoice->getNumber(),
                        'kind' => $invoice->getKind(),
                        'status' => $invoice->getStatus(),
                        'dueAt' => $dueAt->format('Y-m-d'),
                        'outstanding' => $invoice->getOutstanding(),
                        'amount' => $invoice->getAmount(),
                        'currency' => $invoice->getCurrency(),
                        'counterpartyId' => $counterpartyId,
                        'counterpartyName' => $counterpartyId === null
                            ? null
                            : $this->counterparties->findById($counterpartyId)?->getName(),
                    ],
                    'invoice:' . (string) $invoice->getId(),
                ));
                $this->publishAutomation(
                    'invoice.overdue',
                    $invoice,
                    $automationBefore,
                    $this->automationSnapshot($invoice),
                );
            }
        }

        return $count;
    }

    /** @param list<int> $ids
     *  @return array{applied:int,skipped:int,errors:list<array{id:int,message:string}>} */
    public function bulkStatus(array $ids, string $targetStatus): array
    {
        $applied = 0;
        $skipped = 0;
        $errors = [];
        foreach (array_values(array_unique($ids)) as $id) {
            try {
                $invoice = $this->invoices->findById($id);
                if ($invoice === null) {
                    $skipped++;
                    $errors[] = ['id' => $id, 'message' => 'Счёт не найден.'];
                    continue;
                }
                if ($targetStatus === 'sent') {
                    $this->send($id);
                    $applied++;
                } elseif ($targetStatus === 'cancelled') {
                    $this->cancel($id);
                    $applied++;
                } else {
                    $skipped++;
                    $errors[] = ['id' => $id, 'message' => 'Недопустимый целевой статус.'];
                }
            } catch (\Throwable $exception) {
                $skipped++;
                $errors[] = ['id' => $id, 'message' => $exception->getMessage()];
            }
        }

        return ['applied' => $applied, 'skipped' => $skipped, 'errors' => $errors];
    }

    /** @param list<int> $ids
     *  @return array{deleted:int,skipped:int,errors:list<array{id:int,message:string}>} */
    public function bulkDelete(array $ids): array
    {
        $deleted = 0;
        $skipped = 0;
        $errors = [];
        foreach (array_values(array_unique($ids)) as $id) {
            try {
                $this->delete($id);
                $deleted++;
            } catch (\Throwable $exception) {
                $skipped++;
                $errors[] = ['id' => $id, 'message' => $exception->getMessage()];
            }
        }

        return ['deleted' => $deleted, 'skipped' => $skipped, 'errors' => $errors];
    }

    public function delete(int $id): void
    {
        $invoice = $this->invoices->findById($id);
        if ($invoice === null) {
            throw InvoiceNotFoundException::forId($id);
        }

        if ($this->payments->findByInvoice($id) !== []) {
            throw InvoiceCannotBeCancelledException::create();
        }

        $this->invoices->delete($invoice);

        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
        $this->eventDispatcher->dispatch(new BusinessEvent(
            InvoiceEvent::DELETED,
            ['invoiceId' => $id],
            'invoice:' . $id,
        ));
    }

    public function restore(int $id): void
    {
        $invoice = $this->invoices->findWithDeleted($id);

        if ($invoice === null) {
            throw InvoiceNotFoundException::forId($id);
        }

        $this->invoices->restore($invoice);

        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore);
    }

    /**
     * Полный снимок для условий/действий автоматизации.
     *
     * @return array<string, mixed>
     */
    private function automationSnapshot(Invoice $invoice): array
    {
        return [
            'id' => $invoice->getId(),
            'number' => $invoice->getNumber(),
            'issuedAt' => $invoice->getIssuedAt()->format('Y-m-d'),
            'dueAt' => $invoice->getDueAt()?->format('Y-m-d'),
            'amount' => $invoice->getAmount(),
            'paidAmount' => $invoice->getPaidAmount(),
            'outstanding' => $invoice->getOutstanding(),
            'currency' => $invoice->getCurrency(),
            'status' => $invoice->getStatus(),
            'kind' => $invoice->getKind(),
            'counterpartyId' => $invoice->getCounterpartyId(),
            'contactId' => $invoice->getContactId(),
            'contractId' => $invoice->getContractId(),
            'projectId' => $invoice->getProjectId(),
            'legalEntityId' => $invoice->getLegalEntityId(),
            'legalEntityRequisiteId' => $invoice->getLegalEntityRequisiteId(),
            'counterpartyRequisiteId' => $invoice->getCounterpartyRequisiteId(),
            'dealId' => $invoice->getDealId(),
            'departmentId' => $invoice->getDepartmentId(),
            'description' => $invoice->getDescription(),
            'createdAt' => $invoice->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $invoice->getUpdatedAt()?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    private function publishAutomation(string $event, Invoice $invoice, array $before, array $after): void
    {
        $id = $invoice->getId();
        if ($id === null) {
            return;
        }

        $this->eventDispatcher->dispatch(new AutomationEvent(
            entity: 'invoice',
            event: $event,
            entityId: $id,
            legalEntityId: $invoice->getLegalEntityId(),
            before: $before,
            after: $after,
            eventVersion: AutomationEvent::nextVersion(),
            occurredAt: new DateTimeImmutable(),
            causationChain: AutomationEventContext::chain(),
        ));
    }

    /**
     * @return array<string, scalar|null>
     */
    private function snapshot(Invoice $invoice): array
    {
        return [
            'number' => $invoice->getNumber(),
            'issuedAt' => $invoice->getIssuedAt()->format('Y-m-d'),
            'dueAt' => $invoice->getDueAt()?->format('Y-m-d'),
            'amount' => $invoice->getAmount(),
            'currency' => $invoice->getCurrency(),
            'counterpartyId' => $invoice->getCounterpartyId(),
            'contractId' => $invoice->getContractId(),
            'dealId' => $invoice->getDealId(),
            'description' => $invoice->getDescription(),
        ];
    }

    /**
     * @param array<string, mixed> $before
     */
    private function auditUpdateWithDiff(Invoice $invoice, array $before): void
    {
        $changes = $this->auditService->diff($before, $this->snapshot($invoice));

        if ($changes === []) {
            return;
        }

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $invoice->getId(),
            AuditAction::Update,
            null,
            $changes,
        );
    }

    /**
     * Событие счёта в истории сделки: создание, выставление, отмена, оплата.
     *
     * @param array<string, mixed> $extra
     */
    private function auditDeal(Invoice $invoice, string $event, array $extra = []): void
    {
        $dealId = $invoice->getDealId();
        if ($dealId === null) {
            return;
        }

        $this->auditService->log(
            'deal',
            (string) $dealId,
            AuditAction::Update,
            null,
            [
                'event' => $event,
                'invoiceId' => $invoice->getId(),
                'invoiceNumber' => $invoice->getNumber(),
                'amount' => $invoice->getAmount(),
                'currency' => $invoice->getCurrency(),
            ] + $extra,
        );
    }
    private function assertRequisite(?int $legalEntityId, ?int $requisiteId): void
    {
        if ($requisiteId === null) {
            return;
        }
        if ($legalEntityId === null || $this->requisites?->resolve($legalEntityId, $requisiteId) === null) {
            throw new \InvalidArgumentException('Legal entity requisite does not belong to legal entity.');
        }
    }

    private function assertCounterpartyRequisite(?int $counterpartyId, ?int $requisiteId): void
    {
        if ($requisiteId === null) {
            return;
        }
        if ($counterpartyId === null || $this->counterpartyRequisites?->resolve($counterpartyId, $requisiteId) === null) {
            throw new \InvalidArgumentException('Counterparty requisite does not belong to counterparty.');
        }
    }

    private function assertDepartment(?int $departmentId): void
    {
        if ($departmentId !== null && $this->departmentRepository?->findById($departmentId) === null) {
            throw DepartmentValidationException::invalidField('departmentId');
        }
    }

}