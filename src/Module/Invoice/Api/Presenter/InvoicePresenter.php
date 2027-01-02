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

namespace App\Module\Invoice\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Domain\Entity\Invoice;

/**
 * @implements PresenterInterface<Invoice>
 */
final readonly class InvoicePresenter implements PresenterInterface
{
    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private ?ContactRepositoryInterface $contactRepository = null,
        private ?DepartmentRepositoryInterface $departmentRepository = null,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Invoice) {
            return [];
        }

        $counterpartyId = $value->getCounterpartyId();
        $counterparty = $counterpartyId === null
            ? null
            : $this->counterpartyRepository->findById($counterpartyId);
        $contactId = $value->getContactId();
        $contact = $contactId === null
            ? null
            : $this->contactRepository?->findById($contactId);

        return [
            'id' => $value->getId(),
            'number' => $value->getNumber(),
            'counterpartyId' => $counterpartyId,
            'counterpartyName' => $counterparty?->getName(),
            'contactId' => $contactId,
            'contactName' => $contact?->getFullName(),
            'contractId' => $value->getContractId(),
            'dealId' => $value->getDealId(),
            'projectId' => $value->getProjectId(),
            'departmentId' => $value->getDepartmentId(),
            'departmentName' => ($departmentId = $value->getDepartmentId()) === null ? null : $this->departmentRepository?->findById($departmentId)?->getName(),
            'legalEntityId' => $value->getLegalEntityId(),
            'legalEntityRequisiteId' => $value->getLegalEntityRequisiteId(),
            'counterpartyRequisiteId' => $value->getCounterpartyRequisiteId(),
            'kind' => $value->getKind(),
            'status' => $value->getStatus(),
            'issuedAt' => $value->getIssuedAt()->format('Y-m-d'),
            'dueAt' => $value->getDueAt()?->format('Y-m-d'),
            'discountPercent' => $value->getDiscountPercent(),
            'subtotal' => $value->getSubtotal(),
            'lineDiscountAmount' => $value->getLineDiscountAmount(),
            'invoiceDiscountAmount' => $value->getInvoiceDiscountAmount(),
            'amount' => $value->getAmount(),
            'totalAmount' => $value->getTotalAmount(),
            'vatAmount' => $value->getVatAmount(),
            'paidAmount' => $value->getPaidAmount(),
            'outstanding' => $value->getOutstanding(),
            'currency' => $value->getCurrency(),
            'description' => $value->getDescription(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}