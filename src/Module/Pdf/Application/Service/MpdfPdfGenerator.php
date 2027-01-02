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
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentTemplate\Application\Service\DocumentTemplateServiceInterface;
use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateRenderFailedException;
use App\Module\DocumentTemplate\Domain\Service\TemplateRendererInterface;
use App\Module\DocumentTemplate\Domain\Service\TemplateStorageInterface;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Pdf\Application\Service\PdfGeneratorInterface;
use App\Module\Vat\Domain\Entity\VatInvoice;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Throwable;

/**
 * Генерация PDF из активного шаблона: загруженного DOCX/XLSX/HTML или
 * встроенного HTML-бланка (`builtin://…`).
 *
 * Если для типа документа нет активного шаблона, сервис разрешения шаблона
 * выбрасывает структурированное исключение, которое API возвращает как 422 с
 * предложением выбрать/загрузить шаблон.
 *
 * HTML получается из DOCX/XLSX через {@see TemplateRendererInterface}
 * (PhpWord/PhpSpreadsheet) либо рендерится HTML-рендерером, затем преобразуется
 * в PDF библиотекой mPDF.
 * mPDF выбран как чистый PHP-рендерер без внешних процессов: он поддерживает
 * UTF-8/кириллицу, CSS и table-layout, которые нужны шаблонам офисных документов.
 */
final readonly class MpdfPdfGenerator implements PdfGeneratorInterface
{
    public function __construct(
        private DocumentTemplateServiceInterface $templates,
        private TemplateStorageInterface $templateStorage,
        private TemplateRendererInterface $templateRenderer,
        private PlaceholderValuesBuilder $placeholderValues,
    ) {
    }

    public function invoice(Invoice $invoice, ?string $counterpartyName = null, ?int $templateId = null): string
    {
        return $this->render(
            DocumentType::INVOICE,
            $this->placeholderValues->forInvoice(DocumentType::INVOICE, $invoice, $counterpartyName),
            $templateId,
            [
                PlaceholderValuesBuilder::INVOICE_ITEMS_SENTINEL => $this->placeholderValues->invoiceItemsTable($invoice),
                PlaceholderValuesBuilder::INVOICE_ITEMS_EXTENDED_SENTINEL => $this->placeholderValues->invoiceItemsTableExtended($invoice),
            ],
        );
    }

    public function act(Invoice $invoice, ?string $counterpartyName = null, ?int $templateId = null): string
    {
        return $this->render(
            DocumentType::ACT,
            $this->placeholderValues->forInvoice(DocumentType::ACT, $invoice, $counterpartyName),
            $templateId,
            [
                PlaceholderValuesBuilder::INVOICE_ITEMS_SENTINEL => $this->placeholderValues->invoiceItemsTable($invoice),
                PlaceholderValuesBuilder::INVOICE_ITEMS_EXTENDED_SENTINEL => $this->placeholderValues->invoiceItemsTableExtended($invoice),
            ],
        );
    }

    public function vatInvoice(VatInvoice $invoice, ?string $counterpartyName = null, ?int $templateId = null): string
    {
        return $this->render(
            DocumentType::VAT_INVOICE,
            $this->placeholderValues->forVatInvoice($invoice, $counterpartyName),
            $templateId,
        );
    }

    public function contract(Contract $contract, ?string $counterpartyName = null, ?int $templateId = null): string
    {
        return $this->render(
            DocumentType::CONTRACT,
            $this->placeholderValues->forContract($contract, $counterpartyName),
            $templateId,
        );
    }

    public function dividendDecision(array $dashboard, ?int $templateId = null): string
    {
        return $this->render(
            DocumentType::DIVIDEND_DECISION,
            $this->placeholderValues->forDividendDecision($dashboard),
            $templateId,
        );
    }

    public function document(Document $document, ?string $counterpartyName = null, ?int $templateId = null): string
    {
        $type = match ($document->getKind()->value) {
            'upd' => DocumentType::UPD,
            'torg12' => DocumentType::TORG12,
            'ttn' => DocumentType::TTN,
            default => DocumentType::OTHER,
        };

        return $this->render(
            $type,
            $this->placeholderValues->forDocument($document, $counterpartyName),
            $templateId,
        );
    }

    public function invoiceLinkedDocument(
        Document $document,
        Invoice $invoice,
        ?string $counterpartyName = null,
        ?int $templateId = null,
    ): string {
        $isInvoice = $document->getKind() === DocumentKind::Invoice;
        $type = $isInvoice ? DocumentType::INVOICE : DocumentType::ACT;
        $number = $isInvoice ? $invoice->getNumber() : $document->getNumber();

        return $this->render(
            $type,
            $this->placeholderValues->forInvoice(
                $type,
                $invoice,
                $counterpartyName,
                $number,
                $document->getIssuedAt(),
            ),
            $templateId,
            [
                PlaceholderValuesBuilder::INVOICE_ITEMS_SENTINEL => $this->placeholderValues->invoiceItemsTable($invoice),
                PlaceholderValuesBuilder::INVOICE_ITEMS_EXTENDED_SENTINEL => $this->placeholderValues->invoiceItemsTableExtended($invoice),
            ],
        );
    }

    public function reconciliationStatement(array $statement, ?int $templateId = null): string
    {
        return $this->render(
            DocumentType::RECONCILIATION_STATEMENT,
            $this->placeholderValues->forReconciliationStatement($statement),
            $templateId,
        );
    }

    public function hrOrder(string $documentType, array $values, ?int $templateId = null): string
    {
        return $this->render(DocumentType::from($documentType), $values, $templateId);
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $rawReplacements
     *
     * @throws DocumentTemplateRenderFailedException
     */
    private function render(
        DocumentType $documentType,
        array $values,
        ?int $templateId,
        array $rawReplacements = [],
    ): string {
        $template = $this->templates->resolveTemplate($documentType->value, $templateId);

        // Режимные флаги доступны HTML-шаблонам как булевы условия.
        $values['forPDF'] = true;
        $values['forPRINT'] = false;

        try {
            $html = $this->renderTemplateHtml($template, $values);
            if ($rawReplacements !== []) {
                $html = str_replace(
                    array_keys($rawReplacements),
                    array_values($rawReplacements),
                    $html,
                );
            }

            return $this->htmlToPdf($html);
        } catch (DocumentTemplateRenderFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw DocumentTemplateRenderFailedException::forTemplate(
                $template->getName(),
                $exception->getMessage(),
            );
        }
    }

    /**
     * @param array<string, mixed> $values
     *
     * @throws DocumentTemplateRenderFailedException
     */
    private function renderTemplateHtml(DocumentTemplate $template, array $values): string
    {
        try {
            return $this->templateRenderer->renderToHtml(
                $this->templateStorage->read($template->getStoragePath()),
                $template->getMimeType(),
                $values,
            );
        } catch (Throwable $exception) {
            throw DocumentTemplateRenderFailedException::forTemplate(
                $template->getName(),
                $exception->getMessage(),
            );
        }
    }

    private function htmlToPdf(string $html): string
    {
        $fontDirs = (new ConfigVariables())->getDefaults()['fontDir'];
        $fontData = (new FontVariables())->getDefaults()['fontdata'];
        $ptSansDir = dirname(__DIR__, 3) . '/DocumentTemplate/Resources/defaults/fonts/ptsansweb';

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'tempDir' => sys_get_temp_dir(),
            'fontDir' => [...$fontDirs, $ptSansDir],
            'fontdata' => $fontData + [
                'ptsans' => [
                    'R' => 'PTS55F_W.ttf',
                    'B' => 'PTS75F_W.ttf',
                    'I' => 'PTS56F_W.ttf',
                    'BI' => 'PTS75F_W.ttf',
                ],
            ],
            'default_font' => 'dejavusans',
            'default_font_size' => 10,
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 10,
            'margin_bottom' => 10,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);
        $mpdf->showImageErrors = false;
        $mpdf->WriteHTML($html);

        $pdf = $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);

        return \is_string($pdf) ? $pdf : '';
    }
}
