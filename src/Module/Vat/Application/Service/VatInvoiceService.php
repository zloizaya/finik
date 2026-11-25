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

namespace App\Module\Vat\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Contact\Domain\Exception\ContactNotFoundException;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Vat\Domain\Entity\VatInvoice;
use App\Module\Vat\Domain\Enum\VatInvoiceKind;
use App\Module\Vat\Domain\Exception\VatInvoiceInvalidAmountsException;
use App\Module\Vat\Domain\Exception\VatInvoiceInvalidTransitionException;
use App\Module\Vat\Domain\Exception\VatInvoiceNotFoundException;
use App\Module\Vat\Domain\Exception\VatInvoiceNumberAlreadyExistsException;
use App\Module\Vat\Domain\Repository\VatInvoiceRepositoryInterface;
use App\Module\Vat\Domain\Service\VatInvoiceServiceInterface;
use App\Module\Vat\Domain\Service\VatServiceInterface;
use App\Module\Vat\Domain\ValueObject\VatBreakdown;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\VatInvoiceEvent;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;

final readonly class VatInvoiceService implements VatInvoiceServiceInterface
{
    private const ENTITY_TYPE = 'vat_invoice';

    public function __construct(
        private VatInvoiceRepositoryInterface $vatInvoices,
        private ContactRepositoryInterface $contactRepository,
        private VatServiceInterface $vatService,
        private AuditServiceInterface $auditService,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function findById(int $id): ?VatInvoice
    {
        return $this->vatInvoices->findById($id);
    }

    public function findPage(
        PaginationParams $params,
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
    ): PaginatedResult {
        return $this->vatInvoices->findPage($params, $kind, $status, $counterpartyId, $from, $to, $includeDeleted);
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        return $this->vatInvoices->findByCounterparty($counterpartyId);
    }

    public function create(
        string $number,
        ?int $counterpartyId,
        string $kind,
        DateTimeImmutable $issuedAt,
        int $netAmount,
        int $vatRate,
        ?int $contractId = null,
        ?int $invoiceId = null,
        ?int $givenVatAmount = null,
        ?int $givenGrossAmount = null,
        ?int $contactId = null,
    ): VatInvoice {
        $this->assertRecipient($counterpartyId, $contactId);

        $kindEnum = VatInvoiceKind::from($kind);
        $breakdown = $this->breakdown($netAmount, $vatRate, $givenVatAmount, $givenGrossAmount);

        if ($this->vatInvoices->existsNumber($number)) {
            throw VatInvoiceNumberAlreadyExistsException::forNumber($number);
        }

        $invoice = new VatInvoice(
            $number,
            $issuedAt,
            $kindEnum,
            $counterpartyId,
            $breakdown->getNet(),
            $breakdown->getVat(),
            $breakdown->getGross(),
            $vatRate,
            $contractId,
            $invoiceId,
            $contactId,
        );

        $this->vatInvoices->save($invoice);

        $this->auditService->log(self::ENTITY_TYPE, (string) $invoice->getId(), AuditAction::Create);

        return $invoice;
    }

    public function update(int $id, array $fields): VatInvoice
    {
        $invoice = $this->getInvoice($id);

        if ($invoice->isPaid() || $invoice->isCancelled()) {
            throw VatInvoiceInvalidTransitionException::forAction('edited', $invoice->getStatus());
        }

        $before = $this->snapshot($invoice);

        $issuedAt = $invoice->getIssuedAt();
        $kind = VatInvoiceKind::from($invoice->getKind());
        $counterpartyId = $invoice->getCounterpartyId();
        $contactId = $invoice->getContactId();
        $contractId = $invoice->getContractId();
        $invoiceId = $invoice->getInvoiceId();
        $netAmount = $invoice->getNetAmount();
        $vatRate = $invoice->getVatRate();

        if (array_key_exists('issuedAt', $fields) && $fields['issuedAt'] !== null && $fields['issuedAt'] !== '') {
            $issuedAt = new DateTimeImmutable((string) $fields['issuedAt']);
        }
        if (array_key_exists('kind', $fields) && $fields['kind'] !== null && $fields['kind'] !== '') {
            $kind = VatInvoiceKind::from((string) $fields['kind']);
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
        if (array_key_exists('counterpartyId', $fields) || array_key_exists('contactId', $fields)) {
            $this->assertRecipient($counterpartyId, $contactId);
            $invoice->changeRecipient($counterpartyId, $contactId);
        }
        if (array_key_exists('contractId', $fields)) {
            $contractId = $fields['contractId'] === null || $fields['contractId'] === ''
                ? null
                : (int) $fields['contractId'];
        }
        if (array_key_exists('invoiceId', $fields)) {
            $invoiceId = $fields['invoiceId'] === null || $fields['invoiceId'] === ''
                ? null
                : (int) $fields['invoiceId'];
        }
        if (array_key_exists('netAmount', $fields) && $fields['netAmount'] !== null && $fields['netAmount'] !== '') {
            $netAmount = (int) $fields['netAmount'];
        }
        if (array_key_exists('vatRate', $fields) && $fields['vatRate'] !== null && $fields['vatRate'] !== '') {
            $vatRate = (int) $fields['vatRate'];
        }

        $givenVatAmount = array_key_exists('vatAmount', $fields) && $fields['vatAmount'] !== null
            && $fields['vatAmount'] !== ''
            ? (int) $fields['vatAmount']
            : null;
        $givenGrossAmount = array_key_exists('grossAmount', $fields) && $fields['grossAmount'] !== null
            && $fields['grossAmount'] !== ''
            ? (int) $fields['grossAmount']
            : null;

        $breakdown = $this->breakdown($netAmount, $vatRate, $givenVatAmount, $givenGrossAmount);

        $invoice->changeDetails(
            $issuedAt,
            $kind,
            $counterpartyId,
            $contractId,
            $invoiceId,
            $breakdown->getNet(),
            $breakdown->getVat(),
            $breakdown->getGross(),
            $vatRate,
            $contactId,
        );

        if (array_key_exists('number', $fields) && $fields['number'] !== null && $fields['number'] !== '') {
            $number = (string) $fields['number'];
            if ($this->vatInvoices->existsNumber($number, $id)) {
                throw VatInvoiceNumberAlreadyExistsException::forNumber($number);
            }
            $invoice->changeNumber($number);
        }

        $this->vatInvoices->save($invoice);
        $this->auditUpdateWithDiff($invoice, $before);

        return $invoice;
    }

    public function issue(int $id): VatInvoice
    {
        $invoice = $this->getInvoice($id);

        if (!$invoice->isDraft()) {
            throw VatInvoiceInvalidTransitionException::forAction('issued', $invoice->getStatus());
        }

        $invoice->issue();

        return $this->saveStatus($invoice);
    }

    public function cancel(int $id): VatInvoice
    {
        $invoice = $this->getInvoice($id);

        if ($invoice->isPaid() || $invoice->isCancelled()) {
            throw VatInvoiceInvalidTransitionException::forAction('cancelled', $invoice->getStatus());
        }

        $invoice->cancel();

        return $this->saveStatus($invoice);
    }

    public function pay(int $id): VatInvoice
    {
        $invoice = $this->getInvoice($id);

        if (!$invoice->isIssued()) {
            throw VatInvoiceInvalidTransitionException::forAction('paid', $invoice->getStatus());
        }

        $invoice->markPaid();

        return $this->saveStatus($invoice);
    }

    /**
     * Мягкое удаление доступно из любого статуса: действие фиксируется в журнале
     * аудита, а счёт остаётся в базе для налогового учёта.
     */
    public function delete(int $id): void
    {
        $invoice = $this->getInvoice($id);

        $this->vatInvoices->delete($invoice);

        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
        $this->eventDispatcher->dispatch(new BusinessEvent(
            VatInvoiceEvent::DELETED,
            ['vatInvoiceId' => $id],
            'vat-invoice:' . $id,
        ));
    }

    public function restore(int $id): void
    {
        $invoice = $this->vatInvoices->findWithDeleted($id);

        if ($invoice === null) {
            throw VatInvoiceNotFoundException::forId($id);
        }

        $this->vatInvoices->restore($invoice);

        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore);
    }

    private function assertRecipient(?int $counterpartyId, ?int $contactId): void
    {
        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('VAT invoice requires a counterparty or a contact.');
        }

        if ($contactId !== null) {
            $contact = $this->contactRepository->findById($contactId);
            if ($contact === null) {
                throw ContactNotFoundException::forId($contactId);
            }
            if ($counterpartyId !== null && $contact->getCounterpartyId() !== $counterpartyId) {
                throw new \InvalidArgumentException('Contact does not belong to counterparty.');
            }
        }
    }

    private function getInvoice(int $id): VatInvoice
    {
        $invoice = $this->vatInvoices->findById($id);
        if ($invoice === null) {
            throw VatInvoiceNotFoundException::forId($id);
        }

        return $invoice;
    }

    /**
     * Расчёт сумм счёта-фактуры: НДС начисляется сверх суммы без НДС.
     * Если клиент передал суммы НДС/итога — они должны совпадать с расчётными.
     */
    private function breakdown(
        int $netAmount,
        int $vatRate,
        ?int $givenVatAmount,
        ?int $givenGrossAmount,
    ): VatBreakdown {
        $breakdown = $this->vatService->extractVat($netAmount, $vatRate, false);

        if ($givenVatAmount !== null && $givenVatAmount !== $breakdown->getVat()) {
            throw VatInvoiceInvalidAmountsException::forField('vatAmount');
        }

        if ($givenGrossAmount !== null && $givenGrossAmount !== $breakdown->getGross()) {
            throw VatInvoiceInvalidAmountsException::forField('grossAmount');
        }

        return $breakdown;
    }

    private function saveStatus(VatInvoice $invoice): VatInvoice
    {
        $statusBefore = $invoice->getStatus();

        $this->vatInvoices->save($invoice);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $invoice->getId(),
            AuditAction::Update,
            null,
            ['status' => ['from' => $statusBefore, 'to' => $invoice->getStatus()]],
        );

        return $invoice;
    }

    /**
     * @return array<string, scalar|null>
     */
    private function snapshot(VatInvoice $invoice): array
    {
        return [
            'number' => $invoice->getNumber(),
            'issuedAt' => $invoice->getIssuedAt()->format('Y-m-d'),
            'kind' => $invoice->getKind(),
            'counterpartyId' => $invoice->getCounterpartyId(),
            'contactId' => $invoice->getContactId(),
            'contractId' => $invoice->getContractId(),
            'invoiceId' => $invoice->getInvoiceId(),
            'netAmount' => $invoice->getNetAmount(),
            'vatAmount' => $invoice->getVatAmount(),
            'grossAmount' => $invoice->getGrossAmount(),
            'vatRate' => $invoice->getVatRate(),
        ];
    }

    /**
     * @param array<string, mixed> $before
     */
    private function auditUpdateWithDiff(VatInvoice $invoice, array $before): void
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
}
