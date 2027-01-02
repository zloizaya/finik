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

namespace App\Module\Pdf\Application\Service;

use App\Module\Contract\Domain\Entity\Contract;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Vat\Domain\Entity\VatInvoice;

/**
 * Печать документов в PDF.
 *
 * Реализация обязана печатать только из загруженного шаблона. Если шаблон не
 * выбран или выбран некорректно, выбрасывается исключение разрешения шаблона;
 * контроллеры преобразуют его в HTTP 422 с данными для выбора шаблона.
 */
interface PdfGeneratorInterface
{
    /**
     * @throws \App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateResolutionException
     * @throws \App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateRenderFailedException
     */
    public function invoice(Invoice $invoice, ?string $counterpartyName = null, ?int $templateId = null): string;

    public function act(Invoice $invoice, ?string $counterpartyName = null, ?int $templateId = null): string;

    public function vatInvoice(
        VatInvoice $invoice,
        ?string $counterpartyName = null,
        ?int $templateId = null,
    ): string;

    public function contract(Contract $contract, ?string $counterpartyName = null, ?int $templateId = null): string;

    /**
     * @param array<string, mixed> $dashboard
     */
    public function dividendDecision(array $dashboard, ?int $templateId = null): string;

    /**
     * @param array<string, mixed> $statement
     */
    public function reconciliationStatement(array $statement, ?int $templateId = null): string;

    public function document(Document $document, ?string $counterpartyName = null, ?int $templateId = null): string;

    /**
     * PDF связанного счёта/акта: бланк и реквизиты счёта, но номер и дата
     * берутся из сохранённого документа (для счёта номер — из счёта).
     */
    public function invoiceLinkedDocument(
        Document $document,
        Invoice $invoice,
        ?string $counterpartyName = null,
        ?int $templateId = null,
    ): string;

    /**
     * @param array<string, string> $values
     */
    public function hrOrder(string $documentType, array $values, ?int $templateId = null): string;
}
