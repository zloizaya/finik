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
use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateRenderFailedException;
use App\Module\DocumentTemplate\Domain\Repository\DocumentTemplateRepositoryInterface;
use App\Module\DocumentTemplate\Domain\Service\TemplateRendererInterface;
use App\Module\DocumentTemplate\Domain\Service\TemplateStorageInterface;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Pdf\Domain\Service\PdfGeneratorInterface;
use App\Module\Vat\Domain\Entity\VatInvoice;
use App\Shared\Domain\Money\MoneyFormatter;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;
use Yiisoft\View\ViewInterface;

/**
 * Генерация печатных форм: активный пользовательский шаблон либо встроенный.
 *
 * ### Что происходит
 *
 * Для каждого вида документа сначала ищется активный шаблон пользователя. Если он
 * есть — документ печатается по нему (значения подставляются в копию файла,
 * исходник в хранилище не меняется). Если активного шаблона нет — используется
 * встроенный шаблон из `resources/templates/pdf`.
 *
 * ### Почему ошибка рендера не «проглатывается»
 *
 * Если активный шаблон есть, но не читается или не конвертится, откат на
 * встроенную форму означал бы выдачу документа в чужом бланке — пользователь бы
 * этого не заметил. Поэтому бросается {@see DocumentTemplateRenderFailedException}
 * с названием шаблона: дефект видно сразу.
 */
final readonly class DompdfPdfGenerator implements PdfGeneratorInterface
{
    private const KIND_LABELS = [
        'receivable' => 'Счёт на оплату',
        'payable' => 'Счёт на оплату (поставщику)',
        'sale' => 'Счёт-фактура (продажа)',
        'purchase' => 'Счёт-фактура (покупка)',
    ];

    private const STATUS_LABELS = [
        'draft' => 'Черновик',
        'sent' => 'Отправлен',
        'partially_paid' => 'Частично оплачен',
        'paid' => 'Оплачен',
        'overdue' => 'Просрочен',
        'cancelled' => 'Отменён',
        'issued' => 'Выставлен',
        'active' => 'Действует',
        'expired' => 'Истёк',
        'terminated' => 'Расторгнут',
    ];

    public function __construct(
        private ViewInterface $view,
        private string $resourcePath,
        private DocumentTemplateRepositoryInterface $templates,
        private TemplateStorageInterface $templateStorage,
        private TemplateRendererInterface $templateRenderer,
        private PlaceholderValuesBuilder $placeholderValues,
    ) {
    }

    public function invoice(Invoice $invoice, ?string $counterpartyName = null): string
    {
        $custom = $this->renderCustom(
            DocumentType::INVOICE,
            $this->placeholderValues->forInvoice(DocumentType::INVOICE, $invoice, $counterpartyName),
        );

        if ($custom !== null) {
            return $custom;
        }

        $title = self::KIND_LABELS[$invoice->getKind()] ?? 'Счёт на оплату';

        return $this->renderBuiltin('invoice', $title, [
            'number' => $invoice->getNumber(),
            'issuedAt' => $invoice->getIssuedAt(),
            'dueAt' => $invoice->getDueAt(),
            'counterparty' => $counterpartyName ?? '—',
            'amount' => MoneyFormatter::format($invoice->getAmount(), $invoice->getCurrency()),
            'paid' => MoneyFormatter::format($invoice->getPaidAmount(), $invoice->getCurrency()),
            'outstanding' => MoneyFormatter::format($invoice->getOutstanding(), $invoice->getCurrency()),
            'status' => self::STATUS_LABELS[$invoice->getStatus()] ?? $invoice->getStatus(),
            'description' => $invoice->getDescription(),
        ]);
    }

    public function act(Invoice $invoice, ?string $counterpartyName = null): string
    {
        $custom = $this->renderCustom(
            DocumentType::ACT,
            $this->placeholderValues->forInvoice(DocumentType::ACT, $invoice, $counterpartyName),
        );

        if ($custom !== null) {
            return $custom;
        }

        return $this->renderBuiltin('act', 'Акт выполненных работ', [
            'number' => $invoice->getNumber(),
            'issuedAt' => $invoice->getIssuedAt(),
            'dueAt' => null,
            'counterparty' => $counterpartyName ?? '—',
            'amount' => MoneyFormatter::format($invoice->getAmount(), $invoice->getCurrency()),
            'paid' => MoneyFormatter::format($invoice->getPaidAmount(), $invoice->getCurrency()),
            'outstanding' => MoneyFormatter::format($invoice->getOutstanding(), $invoice->getCurrency()),
            'status' => self::STATUS_LABELS[$invoice->getStatus()] ?? $invoice->getStatus(),
            'description' => $invoice->getDescription(),
        ]);
    }

    public function vatInvoice(VatInvoice $invoice, ?string $counterpartyName = null): string
    {
        $custom = $this->renderCustom(
            DocumentType::VAT_INVOICE,
            $this->placeholderValues->forVatInvoice($invoice, $counterpartyName),
        );

        if ($custom !== null) {
            return $custom;
        }

        return $this->renderBuiltin(
            'vat-invoice',
            self::KIND_LABELS[$invoice->getKind()] ?? 'Счёт-фактура',
            [
                'number' => $invoice->getNumber(),
                'issuedAt' => $invoice->getIssuedAt(),
                'counterparty' => $counterpartyName ?? '—',
                'net' => MoneyFormatter::format($invoice->getNetAmount()),
                'vatRate' => $invoice->getVatRate(),
                'vat' => MoneyFormatter::format($invoice->getVatAmount()),
                'gross' => MoneyFormatter::format($invoice->getGrossAmount()),
                'status' => self::STATUS_LABELS[$invoice->getStatus()] ?? $invoice->getStatus(),
            ],
        );
    }

    public function contract(Contract $contract, ?string $counterpartyName = null): string
    {
        $custom = $this->renderCustom(
            DocumentType::CONTRACT,
            $this->placeholderValues->forContract($contract, $counterpartyName),
        );

        if ($custom !== null) {
            return $custom;
        }

        $amount = $contract->getAmount();

        return $this->renderBuiltin('contract', 'Договор', [
            'number' => $contract->getNumber(),
            'signedAt' => $contract->getSignedAt(),
            'validFrom' => $contract->getValidFrom(),
            'validTo' => $contract->getValidTo(),
            'counterparty' => $counterpartyName ?? '—',
            'subject' => $contract->getSubject(),
            'amount' => $amount === null ? '—' : MoneyFormatter::format($amount, $contract->getCurrency()),
            'status' => self::STATUS_LABELS[$contract->getStatus()] ?? $contract->getStatus(),
            'description' => $contract->getDescription(),
        ]);
    }

    /**
     * @param array<string, string> $values
     * @return string|null null — активного шаблона нет, печатаем встроенный
     */
    private function renderCustom(DocumentType $documentType, array $values): ?string
    {
        $template = $this->templates->findActiveByType($documentType->value);

        if ($template === null) {
            return null;
        }

        return $this->htmlToPdf($this->renderTemplateHtml($template, $values));
    }

    /**
     * @param array<string, string> $values
     *
     * @throws DocumentTemplateRenderFailedException
     */
    private function renderTemplateHtml(DocumentTemplate $template, array $values): string
    {
        try {
            $contents = $this->templateStorage->read($template->getStoragePath());

            return $this->templateRenderer->renderToHtml(
                $contents,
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

    /**
     * @param array<string, mixed> $parameters
     */
    private function renderBuiltin(string $template, string $title, array $parameters): string
    {
        $content = $this->view->render('templates/pdf/' . $template, $parameters);
        $html = $this->view->render('templates/pdf/_layout', ['title' => $title, 'content' => $content]);

        return $this->htmlToPdf($html);
    }

    private function htmlToPdf(string $html): string
    {
        $options = new Options();
        $options->setChroot($this->resourcePath);
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setDefaultPaperSize('a4');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('a4', 'portrait');
        $dompdf->render();

        return $dompdf->output(['defaultMedia' => 'print']);
    }
}