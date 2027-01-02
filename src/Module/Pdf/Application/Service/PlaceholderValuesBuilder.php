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
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Entity\CounterpartyRequisite;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Repository\InvoiceItemRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\Pdf\Infrastructure\Qr\QrCodeGenerator;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Vat\Domain\Entity\VatInvoice;
use App\Shared\Domain\Money\MoneyFormatter;
use App\Shared\Domain\Money\MoneyInWords;
use DateTimeImmutable;

use function array_filter;
use function base64_encode;
use function array_values;
use function date;
use function htmlspecialchars;
use function implode;
use function preg_match;
use function trim;

/**
 * Сборка значений для подстановки в пользовательский шаблон.
 *
 * Ключи обязаны совпадать с `DocumentPlaceholderCatalog` — иначе пользователь
 * получит пустые места там, где ждал номер счёта. Значения отдаются строками:
 * подстановка идёт в текстовые узлы документа, а не в вычисляемые поля.
 */
final readonly class PlaceholderValuesBuilder
{
    /** Та же разметка, что `MpdfPdfGenerator` использует для PDF. */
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

    private const KIND_LABELS = [
        'receivable' => 'Счёт на оплату',
        'payable' => 'Счёт на оплату (поставщику)',
        'sale' => 'Счёт-фактура (продажа)',
        'purchase' => 'Счёт-фактура (покупка)',
    ];

    /** Прочерк для пустых значений — как в встроенных шаблонах. */
    private const EMPTY = '—';

    public const INVOICE_ITEMS_SENTINEL = '@@FINIK_INVOICE_ITEMS@@';

    public const INVOICE_ITEMS_EXTENDED_SENTINEL = '@@FINIK_INVOICE_ITEMS_EXTENDED@@';

    private const SAFE_IMAGE_DATA_URI = '#^data:image/(?:png|jpe?g|gif|webp|bmp);base64,[A-Za-z0-9+/=\s]+$#i';

    public function __construct(
        private ContractRepositoryInterface $contracts,
        private InvoiceRepositoryInterface $invoices,
        private InvoiceItemRepositoryInterface $invoiceItems,
        private ?PartyRequisitesProviderInterface $parties = null,
        private ?ProductRepositoryInterface $products = null,
        private ?QrCodeGenerator $qrCode = null,
        private ?SettingsServiceInterface $settings = null,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function forInvoice(
        DocumentType $documentType,
        Invoice $invoice,
        ?string $counterpartyName,
        ?string $number = null,
        ?DateTimeImmutable $issuedAt = null,
    ): array {
        $currency = $invoice->getCurrency();
        $documentNumber = $number ?? $invoice->getNumber();
        $documentIssuedAt = $issuedAt ?? $invoice->getIssuedAt();
        $outstanding = $invoice->getOutstanding();
        // Держим значение геттера в переменной, чтобы не зависеть от повторного вызова.
        $dueAt = $invoice->getDueAt();
        $legalEntity = $this->parties?->legalEntity($invoice->getLegalEntityId());
        $requisite = $this->parties?->requisite(
            $legalEntity?->getId() ?? $invoice->getLegalEntityId(),
            $invoice->getLegalEntityRequisiteId(),
        );
        $bankName = $requisite?->getBankName() ?? $legalEntity?->getBankName() ?? '';
        $bankBik = $requisite?->getBankBik() ?? $legalEntity?->getBankBik() ?? '';
        $bankAccount = $requisite?->getBankAccount() ?? $legalEntity?->getBankAccount() ?? '';
        $bankCorrespondentAccount = $requisite?->getBankCorrespondentAccount() ?? $legalEntity?->getBankCorrespondentAccount() ?? '';
        $counterparty = $this->parties?->counterparty($invoice->getCounterpartyId());
        $counterpartyRequisite = $this->parties?->counterpartyRequisite(
            $counterparty?->getId() ?? $invoice->getCounterpartyId(),
            $invoice->getCounterpartyRequisiteId(),
        );
        $isAct = $documentType === DocumentType::ACT;
        $stampSignatureEnabled = $this->stampSignatureEnabled();

        $values = [
            'generated_at' => $this->generatedAt(),
            'counterparty.name' => $counterpartyName ?? self::EMPTY,
            'counterparty.inn' => $counterparty?->getInn() ?? '',
            'counterparty.kpp' => $counterparty?->getKpp() ?? '',
            'counterparty.director_name' => $counterparty?->getDirectorName() ?? '',
            'counterparty.director_status' => $counterparty?->getDirectorStatus() ?? '',
            'counterparty.director_basis' => $counterparty?->getDirectorBasis() ?? '',
            ...$this->counterpartyBankValues($counterparty, $counterpartyRequisite),
            'legal_entity.name' => $legalEntity?->getName() ?? '',
            'legal_entity.inn' => $legalEntity?->getInn() ?? '',
            'legal_entity.kpp' => $legalEntity?->getKpp() ?? '',
            'legal_entity.ogrn' => $legalEntity?->getOgrn() ?? '',
            'legal_entity.bank_name' => $bankName,
            'legal_entity.bank_bik' => $bankBik,
            'legal_entity.bank_account' => $bankAccount,
            'legal_entity.bank_correspondent_account' => $bankCorrespondentAccount,
            'legal_entity.director_name' => $legalEntity?->getDirectorName() ?? '',
            'legal_entity.director_status' => $legalEntity?->getDirectorStatus() ?? '',
            'legal_entity.director_basis' => $legalEntity?->getDirectorBasis() ?? '',
            'legal_entity.logo' => $this->safeImageDataUri($legalEntity?->getLogo()),
            'legal_entity.signature' => $stampSignatureEnabled ? $this->safeImageDataUri($legalEntity?->getSignature()) : '',
            'legal_entity.stamp' => $stampSignatureEnabled ? $this->safeImageDataUri($legalEntity?->getStamp()) : '',
            'document.signature' => $stampSignatureEnabled ? $this->safeImageDataUri($legalEntity?->getSignature()) : '',
            'document.stamp' => $stampSignatureEnabled ? $this->safeImageDataUri($legalEntity?->getStamp()) : '',
            'document.number' => $documentNumber,
            'document.issued_at' => $this->formatDate($documentIssuedAt),
            'document.issued_at_label' => $isAct ? 'Дата акта' : 'Дата счёта',
            'document.due_at' => $dueAt === null ? '' : $this->formatDate($dueAt),
            'document.status' => $invoice->getStatus(),
            'document.status_label' => self::STATUS_LABELS[$invoice->getStatus()] ?? $invoice->getStatus(),
            'document.kind' => $invoice->getKind(),
            'document.kind_label' => self::KIND_LABELS[$invoice->getKind()] ?? $invoice->getKind(),
            'document.description' => (string) $invoice->getDescription(),
            'document.currency' => $currency,
            'contract.number' => $this->contractNumber($invoice->getContractId()),
            'amount.total' => MoneyFormatter::format($invoice->getAmount(), $currency),
            'amount.total_raw' => MoneyFormatter::format($invoice->getAmount(), $currency, false),
            'amount.total_in_words' => MoneyInWords::format($invoice->getAmount(), $currency),
            'amount.vat' => MoneyFormatter::format($invoice->getVatAmount(), $currency),
            'amount.vat_raw' => MoneyFormatter::format($invoice->getVatAmount(), $currency, false),
            'tax.vat_title' => 'НДС',
            'tax.vat_label' => 'В том числе НДС',
            'amount.paid' => MoneyFormatter::format($invoice->getPaidAmount(), $currency),
            'amount.paid_raw' => MoneyFormatter::format($invoice->getPaidAmount(), $currency, false),
            'amount.outstanding' => MoneyFormatter::format($outstanding, $currency),
            'amount.outstanding_raw' => MoneyFormatter::format($outstanding, $currency, false),
            'invoice.items_table' => self::INVOICE_ITEMS_SENTINEL,
            'invoice.items_table_extended' => self::INVOICE_ITEMS_EXTENDED_SENTINEL,
        ];

        if (!$isAct) {
            $values['invoice.qr_code'] = $this->invoiceQrCodeDataUri(
                $invoice,
                $documentNumber,
                $documentIssuedAt,
                $legalEntity,
                $counterparty,
                $counterpartyName,
                $currency,
                $bankName,
                $bankBik,
                $bankAccount,
                $bankCorrespondentAccount,
            );
        }

        // У акта нет суммы оплаты и остатка — платёжная часть относится к счёту.
        if ($isAct) {
            unset(
                $values['amount.paid'],
                $values['amount.paid_raw'],
                $values['amount.outstanding'],
                $values['amount.outstanding_raw'],
            );
        }

        return $values;
    }

    /**
     * HTML-таблица позиций для PDF. Вставляется после конвертации DOCX→HTML,
     * потому что плейсхолдеры шаблонизатора — плоские строки.
     */
    public function invoiceItemsTable(Invoice $invoice): string
    {
        $invoiceId = $invoice->getId();
        if ($invoiceId === null) {
            return '';
        }

        $items = $this->invoiceItems->findByInvoice($invoiceId);
        if ($items === []) {
            return '<p style="color:#666">Позиции не указаны.</p>';
        }

        $currency = $invoice->getCurrency();
        $rows = '';
        $index = 1;
        foreach ($items as $item) {
            $name = htmlspecialchars($item->getName(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $unit = htmlspecialchars($item->getUnit(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $vatRate = $item->getVatRate();
            $rows .= '<tr>'
                . '<td style="border:1px solid #999;padding:4px;text-align:center">' . $index++ . '</td>'
                . '<td style="border:1px solid #999;padding:4px">' . $name . '</td>'
                . '<td style="border:1px solid #999;padding:4px;text-align:right">' . $item->getQuantity() . ' ' . $unit . '</td>'
                . '<td style="border:1px solid #999;padding:4px;text-align:right">' . MoneyFormatter::format($item->getPrice(), $currency) . '</td>'
                . '<td style="border:1px solid #999;padding:4px;text-align:right">' . ($vatRate === null ? '—' : $vatRate . '%') . '</td>'
                . '<td style="border:1px solid #999;padding:4px;text-align:right">' . MoneyFormatter::format($item->getAmount(), $currency) . '</td>'
                . '</tr>';
        }

        return '<table style="width:100%;border-collapse:collapse;font-size:11px">'
            . '<thead><tr>'
            . '<th style="border:1px solid #999;padding:4px">№</th>'
            . '<th style="border:1px solid #999;padding:4px">Наименование</th>'
            . '<th style="border:1px solid #999;padding:4px">Кол-во</th>'
            . '<th style="border:1px solid #999;padding:4px">Цена</th>'
            . '<th style="border:1px solid #999;padding:4px">НДС</th>'
            . '<th style="border:1px solid #999;padding:4px">Сумма</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    /**
     * Расширенная HTML-таблица позиций в стиле эталонного бланка:
     * № / Товары (работы, услуги) / Кол. / Ед. / Цена / НДС / Сумма.
     * Артикул выводится рядом с наименованием; колонок «Комментарий»/«Доп.»
     * в модели счёта нет.
     */
    public function invoiceItemsTableExtended(Invoice $invoice): string
    {
        $invoiceId = $invoice->getId();
        if ($invoiceId === null) {
            return '';
        }

        $items = $this->invoiceItems->findByInvoice($invoiceId);
        if ($items === []) {
            return '<p style="margin:0;padding:4px;color:#666">Позиции не указаны.</p>';
        }

        $currency = $invoice->getCurrency();
        $rows = '';
        $index = 1;
        /** @var array<int, string> $skuCache */
        $skuCache = [];
        $cellBorder = 'border:1px solid #333;padding:4px;';
        $headerStyle = $cellBorder . 'background-color:#E9E9E9;font-weight:bold;text-align:center;vertical-align:middle;';

        foreach ($items as $item) {
            $sku = '';
            $productId = $item->getProductId();
            if ($productId !== null) {
                if (!\array_key_exists($productId, $skuCache)) {
                    $skuCache[$productId] = $this->products?->findById($productId)?->getSku() ?? '';
                }
                $sku = $skuCache[$productId];
            }

            $name = self::escape($item->getName());
            $unit = self::escape($item->getUnit());
            $quantity = self::escape($item->getQuantity());
            $vatRate = $item->getVatRate();
            $namePrefix = $sku === '' ? '' : '[' . self::escape($sku) . '] ';

            $rows .= '<tr class="small">'
                . '<td width="20" align="center" valign="middle" class="bt br bb bl" style="' . $cellBorder . 'text-align:center;vertical-align:middle">' . $index++ . '</td>'
                . '<td align="left" valign="middle" class="bb br" style="' . $cellBorder . 'text-align:left;vertical-align:middle">'
                . '<div style="display:block;width:96%;">' . $namePrefix . '<b>' . $name . '</b></div></td>'
                . '<td width="50" align="right" valign="middle" class="bb br" style="' . $cellBorder . 'text-align:right;vertical-align:middle">' . $quantity . '</td>'
                . '<td width="30" align="center" valign="middle" class="bb br" style="' . $cellBorder . 'text-align:center;vertical-align:middle">' . $unit . '</td>'
                . '<td width="70" align="right" valign="middle" class="bb br" style="' . $cellBorder . 'text-align:right;vertical-align:middle">'
                . MoneyFormatter::format($item->getPrice(), $currency) . '</td>'
                . '<td width="70" align="right" valign="middle" class="bb br" style="' . $cellBorder . 'text-align:right;vertical-align:middle">'
                . ($vatRate === null ? '—' : $vatRate . '%') . '</td>'
                . '<td width="80" align="right" valign="middle" class="bb br" style="' . $cellBorder . 'text-align:right;vertical-align:middle">'
                . MoneyFormatter::format($item->getAmount(), $currency) . '</td>'
                . '</tr>';
        }

        return '<table width="100%" border="0" cellpadding="4" cellspacing="0" style="width:100%;border-collapse:collapse">'
            . '<thead><tr>'
            . '<th width="20" align="center" valign="middle" class="bt br bb bl" style="' . $headerStyle . 'height:18pt">№</th>'
            . '<th align="center" valign="middle" class="bt bb br" style="' . $headerStyle . '">Товары (работы, услуги)</th>'
            . '<th width="50" align="center" valign="middle" class="bt bb br" style="' . $headerStyle . '">Кол.</th>'
            . '<th width="30" align="center" valign="middle" class="bt bb br" style="' . $headerStyle . '">Ед.</th>'
            . '<th width="70" align="center" valign="middle" class="bt bb br" style="' . $headerStyle . '">Цена</th>'
            . '<th width="70" align="center" valign="middle" class="bt bb br" style="' . $headerStyle . '">НДС</th>'
            . '<th width="80" align="center" valign="middle" class="bt bb br" style="' . $headerStyle . '">Сумма</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    /**
     * @return array<string, string>
     */
    public function forVatInvoice(VatInvoice $invoice, ?string $counterpartyName): array
    {
        $net = $invoice->getNetAmount();
        $vat = $invoice->getVatAmount();
        $gross = $invoice->getGrossAmount();
        $counterparty = $this->parties?->counterparty($invoice->getCounterpartyId());
        $counterpartyRequisite = $this->parties?->counterpartyRequisite(
            $counterparty?->getId() ?? $invoice->getCounterpartyId(),
            null,
        );

        return [
            'generated_at' => $this->generatedAt(),
            'counterparty.name' => $counterpartyName ?? self::EMPTY,
            'counterparty.inn' => $counterparty?->getInn() ?? '',
            'counterparty.kpp' => $counterparty?->getKpp() ?? '',
            'counterparty.director_name' => $counterparty?->getDirectorName() ?? '',
            'counterparty.director_status' => $counterparty?->getDirectorStatus() ?? '',
            'counterparty.director_basis' => $counterparty?->getDirectorBasis() ?? '',
            ...$this->counterpartyBankValues($counterparty, $counterpartyRequisite),
            'document.number' => $invoice->getNumber(),
            'document.issued_at' => $this->formatDate($invoice->getIssuedAt()),
            'document.status' => $invoice->getStatus(),
            'document.status_label' => self::STATUS_LABELS[$invoice->getStatus()] ?? $invoice->getStatus(),
            'document.kind' => $invoice->getKind(),
            'document.kind_label' => self::KIND_LABELS[$invoice->getKind()] ?? $invoice->getKind(),
            'contract.number' => $this->contractNumber($invoice->getContractId()),
            'invoice.number' => $this->invoiceNumber($invoice->getInvoiceId()),
            'amount.net' => MoneyFormatter::format($net),
            'amount.net_raw' => MoneyFormatter::format($net, 'RUB', false),
            'amount.vat' => MoneyFormatter::format($vat),
            'amount.vat_raw' => MoneyFormatter::format($vat, 'RUB', false),
            'amount.gross' => MoneyFormatter::format($gross),
            'amount.gross_raw' => MoneyFormatter::format($gross, 'RUB', false),
            'amount.vat_rate' => (string) $invoice->getVatRate(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function forContract(Contract $contract, ?string $counterpartyName): array
    {
        $amount = $contract->getAmount();
        $currency = $contract->getCurrency();
        $validTo = $contract->getValidTo();
        $counterparty = $this->parties?->counterparty($contract->getCounterpartyId());
        $counterpartyRequisite = $this->parties?->counterpartyRequisite(
            $counterparty?->getId() ?? $contract->getCounterpartyId(),
            $contract->getCounterpartyRequisiteId(),
        );

        return [
            'generated_at' => $this->generatedAt(),
            'counterparty.name' => $counterpartyName ?? self::EMPTY,
            'counterparty.inn' => $counterparty?->getInn() ?? '',
            'counterparty.kpp' => $counterparty?->getKpp() ?? '',
            'counterparty.director_name' => $counterparty?->getDirectorName() ?? '',
            'counterparty.director_status' => $counterparty?->getDirectorStatus() ?? '',
            'counterparty.director_basis' => $counterparty?->getDirectorBasis() ?? '',
            ...$this->counterpartyBankValues($counterparty, $counterpartyRequisite),
            'document.number' => $contract->getNumber(),
            'document.signed_at' => $this->formatDate($contract->getSignedAt()),
            'document.valid_from' => $this->formatDate($contract->getValidFrom()),
            'document.valid_to' => $validTo === null ? '' : $this->formatDate($validTo),
            'document.subject' => $contract->getSubject(),
            'document.description' => (string) $contract->getDescription(),
            'document.status' => $contract->getStatus(),
            'document.status_label' => self::STATUS_LABELS[$contract->getStatus()] ?? $contract->getStatus(),
            'document.currency' => $currency,
            'amount.total' => $amount === null ? self::EMPTY : MoneyFormatter::format($amount, $currency),
            'amount.total_raw' => $amount === null
                ? self::EMPTY
                : MoneyFormatter::format($amount, $currency, false),
        ];
    }

    /**
     * Значения плейсхолдеров решения о дивидендах по дашборду собственника.
     * Ключи обязаны совпадать с `DocumentPlaceholderCatalog` (DIVIDEND_DECISION).
     *
     * @param array<string, mixed> $dashboard результат `OwnerDashboardServiceInterface::dashboard()`
     *
     * @return array<string, string>
     */
    public function forDividendDecision(array $dashboard): array
    {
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
        $ratio = $dividends['safeRatio'] ?? null;

        return [
            'generated_at' => $this->generatedAt(),
            'document.date' => $this->ruDate((string) ($dashboard['asOf'] ?? '')),
            'document.base_currency' => $base,
            'document.period_start' => $this->ruDate((string) ($profit['periodStart'] ?? '')),
            'document.period_end' => $this->ruDate((string) ($profit['periodEnd'] ?? '')),
            'cash.total' => MoneyFormatter::format((int) ($cash['total'] ?? 0), $base),
            'cash.free' => MoneyFormatter::format((int) ($dashboard['freeCash'] ?? 0), $base),
            'reserved.total' => MoneyFormatter::format((int) ($reserved['totalReserved'] ?? 0), $base),
            'reserved.vat' => MoneyFormatter::format((int) ($reserved['vat'] ?? 0), $base),
            'reserved.payroll' => MoneyFormatter::format((int) ($reserved['payroll'] ?? 0), $base),
            'reserved.payroll_payable' => MoneyFormatter::format((int) ($reserved['payrollPayable'] ?? 0), $base),
            'reserved.scheduled' => MoneyFormatter::format((int) ($reserved['scheduled'] ?? 0), $base),
            'reserved.approvals' => MoneyFormatter::format((int) ($reserved['approvals'] ?? 0), $base),
            'reserved.payables' => MoneyFormatter::format((int) ($reserved['payables'] ?? 0), $base),
            'profit.window' => MoneyFormatter::format((int) ($profit['netProfit'] ?? 0), $base),
            'profit.ytd' => MoneyFormatter::format((int) ($profit['ytdNetProfit'] ?? 0), $base),
            'dividends.potential' => MoneyFormatter::format((int) ($dividends['potential'] ?? 0), $base),
            'dividends.paid' => MoneyFormatter::format((int) ($dividends['paid'] ?? 0), $base),
            'dividends.declared' => MoneyFormatter::format((int) ($dividends['declared'] ?? 0), $base),
            'dividends.safe_ratio' => is_numeric($ratio)
                ? number_format((float) $ratio, 2, ',', ' ')
                : self::EMPTY,
            'safety_months' => $safetyMonths === null
                ? self::EMPTY
                : (string) (int) $safetyMonths,
        ];
    }

    /** @return array<string, string> */
    public function forDocument(Document $document, ?string $counterpartyName): array
    {
        $amount = $document->getAmount();
        $counterparty = $this->parties?->counterparty($document->getCounterpartyId());
        $counterpartyRequisite = $this->parties?->counterpartyRequisite(
            $counterparty?->getId() ?? $document->getCounterpartyId(),
            $document->getCounterpartyRequisiteId(),
        );

        return [
            'generated_at' => $this->generatedAt(),
            'counterparty.name' => $counterpartyName ?? self::EMPTY,
            'counterparty.inn' => $counterparty?->getInn() ?? '',
            'counterparty.kpp' => $counterparty?->getKpp() ?? '',
            'counterparty.director_name' => $counterparty?->getDirectorName() ?? '',
            'counterparty.director_status' => $counterparty?->getDirectorStatus() ?? '',
            'counterparty.director_basis' => $counterparty?->getDirectorBasis() ?? '',
            ...$this->counterpartyBankValues($counterparty, $counterpartyRequisite),
            'document.number' => $document->getNumber(),
            'document.issued_at' => $document->getIssuedAt()->format('d.m.Y'),
            'document.kind' => $document->getKind()->value,
            'document.kind_label' => $document->getKind()->label(),
            'document.status' => $document->getStatus()->value,
            'document.status_label' => $document->getStatus()->label(),
            'document.title' => $document->getTitle() ?? self::EMPTY,
            'document.description' => $document->getDescription() ?? self::EMPTY,
            'document.currency' => $document->getCurrency(),
            'amount.total' => $amount === null ? self::EMPTY : MoneyFormatter::format($amount, $document->getCurrency()),
            'amount.total_raw' => $amount === null ? self::EMPTY : number_format($amount / 100, 2, ',', ' '),
        ];
    }

    /**
     * @param array<string, mixed> $statement
     * @return array<string, string>
     */
    public function forReconciliationStatement(array $statement): array
    {
        $period = $this->asArray($statement['period'] ?? null);
        $totals = $this->asArray($statement['totals'] ?? null);
        $counterparty = $this->asArray($statement['counterparty'] ?? null);
        $rows = $this->asArray($statement['rows'] ?? null);
        $firstRow = $this->asArray($rows[0] ?? null);
        $currency = (string) ($firstRow['currency'] ?? 'RUB');

        return [
            'generated_at' => $this->generatedAt(),
            'counterparty.name' => (string) ($counterparty['name'] ?? self::EMPTY),
            'document.period_start' => $this->ruDate((string) ($period['from'] ?? '')),
            'document.period_end' => $this->ruDate((string) ($period['to'] ?? '')),
            'document.currency' => $currency,
            'opening_balance' => MoneyFormatter::format((int) ($statement['openingBalance'] ?? 0), $currency),
            'closing_balance' => MoneyFormatter::format((int) ($statement['closingBalance'] ?? 0), $currency),
            'totals.income' => MoneyFormatter::format((int) ($totals['income'] ?? 0), $currency),
            'totals.expense' => MoneyFormatter::format((int) ($totals['expense'] ?? 0), $currency),
            'totals.net' => MoneyFormatter::format((int) ($totals['net'] ?? 0), $currency),
            'rows.count' => (string) \count($rows),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function counterpartyBankValues(
        ?Counterparty $counterparty,
        ?CounterpartyRequisite $requisite,
    ): array {
        return [
            'counterparty.bank_name' => $requisite?->getBankName() ?? $counterparty?->getBankName() ?? '',
            'counterparty.bank_bik' => $requisite?->getBankBik() ?? $counterparty?->getBik() ?? '',
            'counterparty.bank_account' => $requisite?->getBankAccount() ?? $counterparty?->getAccountNumber() ?? '',
            'counterparty.bank_correspondent_account' => $requisite?->getBankCorrespondentAccount()
                ?? $counterparty?->getCorrespondentAccount()
                ?? '',
        ];
    }

    private function invoiceQrCodeDataUri(
        Invoice $invoice,
        string $documentNumber,
        DateTimeImmutable $documentIssuedAt,
        ?LegalEntity $legalEntity,
        ?Counterparty $counterparty,
        ?string $counterpartyName,
        string $currency,
        string $bankName,
        string $bankBik,
        string $bankAccount,
        string $bankCorrespondentAccount,
    ): string {
        $lines = [];
        $lines[] = 'Счёт № ' . $documentNumber . ' от ' . $this->formatDate($documentIssuedAt);

        $providerLine = 'Поставщик: ' . ($legalEntity?->getName() ?? '');
        $providerLine .= $this->requisitesSuffix($legalEntity?->getInn(), $legalEntity?->getKpp());
        $lines[] = $providerLine;

        $buyerName = $counterparty?->getName() ?? $counterpartyName ?? '';
        $buyerLine = 'Покупатель: ' . $buyerName;
        $buyerLine .= $this->requisitesSuffix($counterparty?->getInn(), $counterparty?->getKpp());
        $lines[] = $buyerLine;

        $lines[] = 'Итого: ' . MoneyFormatter::format($invoice->getAmount(), $currency, false) . ' ' . $currency;

        if ($bankName !== '') {
            $lines[] = 'Банк: ' . $bankName;
        }
        $bankDetails = [];
        if ($bankBik !== '') {
            $bankDetails[] = 'БИК ' . $bankBik;
        }
        if ($bankAccount !== '') {
            $bankDetails[] = 'Р/с ' . $bankAccount;
        }
        if ($bankCorrespondentAccount !== '') {
            $bankDetails[] = 'К/с ' . $bankCorrespondentAccount;
        }
        if ($bankDetails !== []) {
            $lines[] = implode(', ', $bankDetails);
        }

        $payload = implode("\n", array_values(array_filter(
            $lines,
            static fn(string $line): bool => trim($line) !== '',
        )));

        return ($this->qrCode ?? new QrCodeGenerator())->pngDataUri($payload, 3, 4);
    }

    private function requisitesSuffix(?string $inn, ?string $kpp): string
    {
        $parts = [];
        if ($inn !== null && $inn !== '') {
            $parts[] = 'ИНН ' . $inn;
        }
        if ($kpp !== null && $kpp !== '') {
            $parts[] = 'КПП ' . $kpp;
        }

        return $parts === [] ? '' : ', ' . implode(', ', $parts);
    }

    private function stampSignatureEnabled(): bool
    {
        $value = $this->settings?->get(SettingKey::DocumentStampSignature->value);

        return $value === null || (string) $value !== '0';
    }

    private function safeImageDataUri(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $value = trim($value);

        return preg_match(self::SAFE_IMAGE_DATA_URI, $value) === 1 ? $value : '';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** '2026-10-13' → '13.10.2026'; пустое — прочерк. */
    private function ruDate(string $value): string
    {
        if ($value === '') {
            return self::EMPTY;
        }
        $formatted = preg_replace('/^(\d{4})-(\d{2})-(\d{2})$/', '$3.$2.$1', $value);

        return $formatted === null || $formatted === '' ? $value : $formatted;
    }

    private function contractNumber(?int $contractId): string
    {
        if ($contractId === null) {
            return '';
        }

        return $this->contracts->findById($contractId)?->getNumber() ?? '';
    }

    private function invoiceNumber(?int $invoiceId): string
    {
        if ($invoiceId === null) {
            return '';
        }

        return $this->invoices->findById($invoiceId)?->getNumber() ?? '';
    }

    private function formatDate(DateTimeImmutable $date): string
    {
        return $date->format('d.m.Y');
    }

    private function generatedAt(): string
    {
        return date('d.m.Y H:i');
    }

    /**
     * @return array<array-key, mixed>
     */
    private function asArray(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
