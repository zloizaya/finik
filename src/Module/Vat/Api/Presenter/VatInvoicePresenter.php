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

namespace App\Module\Vat\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Vat\Domain\Entity\VatInvoice;

/**
 * @implements PresenterInterface<VatInvoice>
 */
final readonly class VatInvoicePresenter implements PresenterInterface
{
    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private ?ContactRepositoryInterface $contactRepository = null,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof VatInvoice) {
            return [];
        }

        $counterpartyId = $value->getCounterpartyId();
        $contactId = $value->getContactId();
        $counterparty = $counterpartyId === null ? null : $this->counterpartyRepository->findById($counterpartyId);
        $contact = $contactId === null ? null : $this->contactRepository?->findById($contactId);

        return [
            'id' => $value->getId(),
            'number' => $value->getNumber(),
            'kind' => $value->getKind(),
            'status' => $value->getStatus(),
            'issuedAt' => $value->getIssuedAt()->format('Y-m-d'),
            'counterpartyId' => $counterpartyId,
            'counterpartyName' => $counterparty?->getName(),
            'contactId' => $contactId,
            'contactName' => $contact?->getFullName(),
            'contractId' => $value->getContractId(),
            'invoiceId' => $value->getInvoiceId(),
            'netAmount' => $value->getNetAmount(),
            'vatAmount' => $value->getVatAmount(),
            'grossAmount' => $value->getGrossAmount(),
            'vatRate' => $value->getVatRate(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
