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

namespace App\Module\Attachment\Application\Service;

use App\Module\Attachment\Domain\Entity\Attachment;
use App\Module\Attachment\Domain\Exception\AttachmentEntityNotFoundException;
use App\Module\Attachment\Domain\Service\AttachmentTargetResolverInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockReceiptRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollReportExportRepositoryInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Vat\Domain\Repository\VatInvoiceRepositoryInterface;

use function ctype_digit;

/**
 * Резолвер привязки вложений к сущностям других модулей — через их доменные
 * контракты (модули не зависят друг от друга напрямую).
 */
final readonly class RepositoryAttachmentTargetResolver implements AttachmentTargetResolverInterface
{
    public function __construct(
        private TransactionRepositoryInterface $transactionRepository,
        private InvoiceRepositoryInterface $invoiceRepository,
        private VatInvoiceRepositoryInterface $vatInvoiceRepository,
        private ContractRepositoryInterface $contractRepository,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private DocumentRepositoryInterface $documentRepository,
        private ContactRepositoryInterface $contactRepository,
        private EmployeeRepositoryInterface $employeeRepository,
        private StockReceiptRepositoryInterface $stockReceiptRepository,
        private ?PayrollReportExportRepositoryInterface $payrollReportExports = null,
    ) {
    }

    public function assertExists(string $entityType, string $entityId): void
    {
        $exists = match ($entityType) {
            Attachment::ENTITY_TYPE_TRANSACTION => $this->transactionRepository->findById($this->toId($entityId)) !== null,
            Attachment::ENTITY_TYPE_INVOICE => $this->invoiceRepository->findById($this->toId($entityId)) !== null,
            Attachment::ENTITY_TYPE_VAT_INVOICE => $this->vatInvoiceRepository->findById($this->toId($entityId)) !== null,
            Attachment::ENTITY_TYPE_CONTRACT => $this->contractRepository->findById($this->toId($entityId)) !== null,
            Attachment::ENTITY_TYPE_COUNTERPARTY => $this->counterpartyRepository->findById($this->toId($entityId)) !== null,
            Attachment::ENTITY_TYPE_DOCUMENT => $this->documentRepository->findById($this->toId($entityId)) !== null,
            Attachment::ENTITY_TYPE_CONTACT => $this->contactRepository->findById($this->toId($entityId)) !== null,
            Attachment::ENTITY_TYPE_EMPLOYEE => $this->employeeRepository->findById($this->toId($entityId)) !== null,
            Attachment::ENTITY_TYPE_PAYROLL_REPORT => $this->payrollReportExports?->findById($this->toId($entityId)) !== null,
            Attachment::ENTITY_TYPE_STOCK_RECEIPT => $this->stockReceiptRepository->findById($this->toId($entityId)) !== null,
            default => false,
        };

        if (!$exists) {
            throw AttachmentEntityNotFoundException::forReference($entityType, $entityId);
        }
    }

    private function toId(string $entityId): int
    {
        return ctype_digit($entityId) ? (int) $entityId : 0;
    }
}
