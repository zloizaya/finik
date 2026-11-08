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

    public function dividendDecision(array $dashboard): string
    {
        $custom = $this->renderCustom(
            DocumentType::DIVIDEND_DECISION,
            $this->placeholderValues->forDividendDecision($dashboard),
        );

        if ($custom !== null) {
            return $custom;
        }

        // Встроенный бланк: параметры плоские (PHP-переменные шаблона не
        // умеют в точки), значения — уже отформатированные строки.
        $base = (string) ($dashboard['baseCurrency'] ?? 'RUB');
        /** @var array<string, mixed> $cash */
        $cash = \is_array($dashboard['cash'] ?? null) ? $dashboard['cash'] : [];
        /** @var array<string, mixed> $reserved */
        $reserved = \is_array($cash['reserved'] ?? null) ? $cash['reserved'] : [];
        /** @var array<string, mixed> $profit */
        $profit = \is_array($dashboard['profit'] ?? null) ? $dashboard['profit'] : [];
        /** @var array<string, mixed> $dividends */
        $dividends = \is_array($dashboard['dividends'] ?? null) ? $dashboard['dividends'] : [];
        $safetyMonths = $dashboard['safetyMonths'] ?? null;
        $safeRatio = \is_float($dividends['safeRatio'] ?? null)
            ? number_format((float) $dividends['safeRatio'], 2, ',', ' ')
            : '—';

        return $this->renderBuiltin('dividend-decision', 'Решение о дивидендах', [
            'asOf' => self::ruDate((string) ($dashboard['asOf'] ?? '')),
            'baseCurrency' => $base,
            'period' => self::ruDate((string) ($profit['periodStart'] ?? ''))
                . ' — '
                . self::ruDate((string) ($profit['periodEnd'] ?? '')),
            'cashTotal' => MoneyFormatter::format((int) ($cash['total'] ?? 0), $base),
            'totalReserved' => MoneyFormatter::format((int) ($reserved['totalReserved'] ?? 0), $base),
            'freeCash' => MoneyFormatter::format((int) ($dashboard['freeCash'] ?? 0), $base),
            'ytdProfit' => MoneyFormatter::format((int) ($profit['ytdNetProfit'] ?? 0), $base),
            'windowNet' => MoneyFormatter::format((int) ($profit['netProfit'] ?? 0), $base),
            'potential' => MoneyFormatter::format((int) ($dividends['potential'] ?? 0), $base),
            'paid' => MoneyFormatter::format((int) ($dividends['paid'] ?? 0), $base),
            'declared' => MoneyFormatter::format((int) ($dividends['declared'] ?? 0), $base),
            'safeRatio' => $safeRatio,
            'safetyMonths' => $safetyMonths === null ? '—' : (string) (int) $safetyMonths,
        ]);
    }

    public function document(Document $document, ?string $counterpartyName = null): string
    {
        $type = match ($document->getKind()->value) {
            'upd' => DocumentType::UPD,
            'torg12' => DocumentType::TORG12,
            'ttn' => DocumentType::TTN,
            default => null,
        };
        if ($type !== null) {
            $custom = $this->renderCustom($type, $this->placeholderValues->forDocument($document, $counterpartyName));
            if ($custom !== null) {
                return $custom;
            }
        }

        $amount = $document->getAmount();

        return $this->renderBuiltin('document', $document->getKind()->label(), [
            'number' => $document->getNumber(),
            'issuedAt' => self::ruDate($document->getIssuedAt()->format('Y-m-d')),
            'kind' => $document->getKind()->label(),
            'status' => $document->getStatus()->label(),
            'counterparty' => $counterpartyName ?? '—',
            'amount' => $amount === null ? '—' : MoneyFormatter::format($amount, $document->getCurrency()),
            'title' => $document->getTitle(),
            'description' => $document->getDescription(),
            'extra' => $document->getExtra() === null ? null : json_encode($document->getExtra(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            'signatures' => $document->getSignatures() === null ? null : json_encode($document->getSignatures(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        ]);
    }

    public function reconciliationStatement(array $statement): string
    {
        $custom = $this->renderCustom(
            DocumentType::RECONCILIATION_STATEMENT,
            $this->placeholderValues->forReconciliationStatement($statement),
        );
        if ($custom !== null) {
            return $custom;
        }

        $period = $this->asArray($statement['period'] ?? null);
        $totals = $this->asArray($statement['totals'] ?? null);
        $counterparty = $this->asArray($statement['counterparty'] ?? null);
        $rows = $this->asArray($statement['rows'] ?? null);
        $firstRow = $this->asArray($rows[0] ?? null);
        $currency = (string) ($firstRow['currency'] ?? 'RUB');

        return $this->renderBuiltin('reconciliation-statement', 'Акт сверки', [
            'from' => self::ruDate((string) ($period['from'] ?? '')),
            'to' => self::ruDate((string) ($period['to'] ?? '')),
            'counterparty' => (string) ($counterparty['name'] ?? '—'),
            'openingBalance' => MoneyFormatter::format((int) ($statement['openingBalance'] ?? 0), $currency),
            'closingBalance' => MoneyFormatter::format((int) ($statement['closingBalance'] ?? 0), $currency),
            'income' => MoneyFormatter::format((int) ($totals['income'] ?? 0), $currency),
            'expense' => MoneyFormatter::format((int) ($totals['expense'] ?? 0), $currency),
            'net' => MoneyFormatter::format((int) ($totals['net'] ?? 0), $currency),
            'currency' => $currency,
            'rows' => $rows,
        ]);
    }

    /** '2026-10-13' → '13.10.2026'; иначе — как есть. */
    private static function ruDate(string $value): string
    {
        $formatted = preg_replace('/^(\d{4})-(\d{2})-(\d{2})$/', '$3.$2.$1', $value);

        return $formatted === null || $formatted === '' ? $value : $formatted;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function asArray(mixed $value): array
    {
        return is_array($value) ? $value : [];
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