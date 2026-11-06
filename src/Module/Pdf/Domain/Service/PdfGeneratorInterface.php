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

namespace App\Module\Pdf\Domain\Service;

use App\Module\Contract\Domain\Entity\Contract;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Vat\Domain\Entity\VatInvoice;

/**
 * Генерация PDF-документов. Методы возвращают бинарное содержимое файла.
 */
interface PdfGeneratorInterface
{
    public function invoice(Invoice $invoice, ?string $counterpartyName = null): string;

    /** Акт выполненных работ по счёту. */
    public function act(Invoice $invoice, ?string $counterpartyName = null): string;

    public function vatInvoice(VatInvoice $invoice, ?string $counterpartyName = null): string;

    public function contract(Contract $contract, ?string $counterpartyName = null): string;

    /**
     * Решение о дивидендах по данным дашборда собственника.
     *
     * @param array<string, mixed> $dashboard результат `OwnerDashboardServiceInterface::dashboard()`
     */
    public function dividendDecision(array $dashboard): string;

    /**
     * Акт сверки с контрагентом.
     *
     * @param array<string, mixed> $statement результат `ReconciliationStatementServiceInterface::statement()`
     */
    public function reconciliationStatement(array $statement): string;

    /** Печать документа документооборота (УПД/ТОРГ-12/ТТН и др.). */
    public function document(Document $document, ?string $counterpartyName = null): string;
}
