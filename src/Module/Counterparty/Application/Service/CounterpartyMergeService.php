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

namespace App\Module\Counterparty\Application\Service;

use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\CounterpartyMergeLog;
use App\Module\Counterparty\Domain\Exception\CounterpartyConflictException;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyValidationException;
use App\Module\Counterparty\Domain\Repository\CounterpartyMergeLogRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRequisiteRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyMergeServiceInterface;
use App\Module\Crm\Domain\Repository\CrmEventRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestRepositoryInterface;
use App\Module\PaymentSchedule\Domain\Repository\ScheduledPaymentRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Vat\Domain\Repository\VatInvoiceRepositoryInterface;
use Cycle\Database\DatabaseInterface;

use function count;

/**
 * Слияние дублирующихся контрагентов с переносом всех связей.
 */
final readonly class CounterpartyMergeService implements CounterpartyMergeServiceInterface
{
    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private CounterpartyMergeLogRepositoryInterface $mergeLogRepository,
        private TransactionRepositoryInterface $transactionRepository,
        private ContractRepositoryInterface $contractRepository,
        private InvoiceRepositoryInterface $invoiceRepository,
        private VatInvoiceRepositoryInterface $vatInvoiceRepository,
        private ScheduledPaymentRepositoryInterface $scheduledPaymentRepository,
        private PaymentRequestRepositoryInterface $paymentRequestRepository,
        private ProjectRepositoryInterface $projectRepository,
        private AttachmentRepositoryInterface $attachmentRepository,
        private CrmEventRepositoryInterface $crmEventRepository,
        private AuditServiceInterface $auditService,
        private DatabaseInterface $database,
        private CounterpartyRequisiteRepositoryInterface $requisiteRepository,
    ) {
    }

    public function merge(int $canonicalId, int $mergedId, ?int $actorId = null): array
    {
        if ($canonicalId === $mergedId) {
            throw CounterpartyValidationException::sameCounterparty();
        }

        $canonical = $this->counterpartyRepository->findById($canonicalId);
        if ($canonical === null) {
            throw CounterpartyNotFoundException::forId($canonicalId);
        }
        if ($canonical->isMerged()) {
            throw CounterpartyConflictException::canonicalMerged($canonicalId);
        }

        $merged = $this->counterpartyRepository->findWithDeleted($mergedId);
        if ($merged === null) {
            throw CounterpartyNotFoundException::forId($mergedId);
        }
        if ($merged->isDeleted()) {
            throw CounterpartyValidationException::mergedCounterpartyIsDeleted();
        }
        if ($merged->isMerged()) {
            throw CounterpartyConflictException::alreadyMerged($mergedId);
        }

        $moved = $this->database->transaction(function () use ($canonicalId, $mergedId, $merged, $actorId): array {
            $moved = [
                'transactions' => 0,
                'contracts' => 0,
                'invoices' => 0,
                'vatInvoices' => 0,
                'scheduledPayments' => 0,
                'paymentRequests' => 0,
                'projects' => 0,
                'attachments' => 0,
                'crmEvents' => 0,
                'counterpartyRequisites' => 0,
            ];

            foreach ($this->transactionRepository->findByCounterparty($mergedId) as $transaction) {
                $transaction->changeCounterparty($canonicalId);
                $this->transactionRepository->save($transaction);
                $moved['transactions']++;
            }

            foreach ($this->contractRepository->findByCounterparty($mergedId) as $contract) {
                $contract->changeRecipient($canonicalId, $contract->getContactId());
                $this->contractRepository->save($contract);
                $moved['contracts']++;
            }

            foreach ($this->invoiceRepository->findByCounterparty($mergedId) as $invoice) {
                $invoice->changeCounterparty($canonicalId);
                $this->invoiceRepository->save($invoice);
                $moved['invoices']++;
            }

            foreach ($this->vatInvoiceRepository->findByCounterparty($mergedId) as $vatInvoice) {
                $vatInvoice->changeRecipient($canonicalId, $vatInvoice->getContactId());
                $this->vatInvoiceRepository->save($vatInvoice);
                $moved['vatInvoices']++;
            }

            foreach ($this->scheduledPaymentRepository->findAll() as $payment) {
                if ($payment->getCounterpartyId() !== $mergedId) {
                    continue;
                }
                $payment->changeCounterparty($canonicalId);
                $this->scheduledPaymentRepository->save($payment);
                $moved['scheduledPayments']++;
            }

            foreach ($this->paymentRequestRepository->findByCounterparty($mergedId) as $paymentRequest) {
                $paymentRequest->changeCounterparty($canonicalId);
                $this->paymentRequestRepository->save($paymentRequest);
                $moved['paymentRequests']++;
            }

            foreach ($this->projectRepository->findAll() as $project) {
                if ($project->getCustomerId() !== $mergedId) {
                    continue;
                }
                $project->changeCustomer($canonicalId);
                $this->projectRepository->save($project);
                $moved['projects']++;
            }

            foreach ($this->attachmentRepository->findByEntity('counterparty', (string) $mergedId) as $attachment) {
                $attachment->changeEntity('counterparty', (string) $canonicalId);
                $this->attachmentRepository->save($attachment);
                $moved['attachments']++;
            }

            foreach ($this->crmEventRepository->findByCounterparty($mergedId, PHP_INT_MAX) as $event) {
                $event->changeCounterparty($canonicalId);
                $this->crmEventRepository->save($event);
                $moved['crmEvents']++;
            }

            $targetRequisites = $this->requisiteRepository->findByCounterpartyId($canonicalId);
            $hasDefault = false;
            $targetSignatures = [];
            foreach ($targetRequisites as $targetRequisite) {
                if ($targetRequisite->isDefault()) {
                    $hasDefault = true;
                }
                $signature = self::requisiteSignature(
                    $targetRequisite->getBankBik(),
                    $targetRequisite->getBankAccount(),
                );
                if ($signature !== null) {
                    $targetSignatures[$signature] = true;
                }
            }

            foreach ($this->requisiteRepository->findByCounterpartyId($mergedId) as $requisite) {
                $signature = self::requisiteSignature($requisite->getBankBik(), $requisite->getBankAccount());
                if ($signature !== null && isset($targetSignatures[$signature])) {
                    $this->requisiteRepository->delete($requisite);

                    continue;
                }

                if ($requisite->isDefault()) {
                    if ($hasDefault) {
                        $requisite->setDefault(false);
                    } else {
                        $hasDefault = true;
                    }
                }
                $requisite->changeCounterparty($canonicalId);
                $this->requisiteRepository->save($requisite);
                if ($signature !== null) {
                    $targetSignatures[$signature] = true;
                }
                $moved['counterpartyRequisites']++;
            }

            $merged->markMergedInto($canonicalId);
            $this->counterpartyRepository->delete($merged);

            $log = new CounterpartyMergeLog(
                $canonicalId,
                $mergedId,
                [
                    'name' => $merged->getName(),
                    'inn' => $merged->getInn(),
                    'ogrn' => $merged->getOgrn(),
                    'moved' => $moved,
                ],
                $actorId,
            );
            $this->mergeLogRepository->save($log);

            return ['moved' => $moved, 'mergeLogId' => (int) $log->getId()];
        });

        $this->auditService->log(
            'counterparty',
            (string) $canonicalId,
            AuditAction::Update,
            $actorId,
            ['action' => 'merge', 'mergedId' => $mergedId, 'moved' => $moved],
        );

        return [
            'canonicalId' => $canonicalId,
            'mergedId' => $mergedId,
            'moved' => $moved['moved'],
            'mergeLogId' => $moved['mergeLogId'],
        ];
    }

    private static function requisiteSignature(?string $bik, ?string $account): ?string
    {
        if ($bik === null || $account === null) {
            return null;
        }

        return $bik . ':' . $account;
    }
}
