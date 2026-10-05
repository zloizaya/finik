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
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Vat\Domain\Entity\VatInvoice;
use App\Shared\Domain\Money\MoneyFormatter;
use App\Shared\Domain\Money\MoneyInWords;
use DateTimeImmutable;

use function date;

/**
 * Сборка значений для подстановки в пользовательский шаблон.
 *
 * Ключи обязаны совпадать с `DocumentPlaceholderCatalog` — иначе пользователь
 * получит пустые места там, где ждал номер счёта. Значения отдаются строками:
 * подстановка идёт в текстовые узлы документа, а не в вычисляемые поля.
 */
final readonly class PlaceholderValuesBuilder
{
    /** Та же разметка, что `DompdfPdfGenerator::STATUS_LABELS`. */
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

    public function __construct(
        private ContractRepositoryInterface $contracts,
        private InvoiceRepositoryInterface $invoices,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function forInvoice(DocumentType $documentType, Invoice $invoice, ?string $counterpartyName): array
    {
        $currency = $invoice->getCurrency();
        $outstanding = $invoice->getOutstanding();
        // Psalm не сужает тип повторным вызовом геттера — держим значение в переменной.
        $dueAt = $invoice->getDueAt();

        $values = [
            'generated_at' => $this->generatedAt(),
            'counterparty.name' => $counterpartyName ?? self::EMPTY,
            'document.number' => $invoice->getNumber(),
            'document.issued_at' => $this->formatDate($invoice->getIssuedAt()),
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
            'amount.paid' => MoneyFormatter::format($invoice->getPaidAmount(), $currency),
            'amount.paid_raw' => MoneyFormatter::format($invoice->getPaidAmount(), $currency, false),
            'amount.outstanding' => MoneyFormatter::format($outstanding, $currency),
            'amount.outstanding_raw' => MoneyFormatter::format($outstanding, $currency, false),
        ];

        // У акта нет суммы оплаты и остатка — платёжная часть относится к счёту.
        if ($documentType === DocumentType::ACT) {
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
     * @return array<string, string>
     */
    public function forVatInvoice(VatInvoice $invoice, ?string $counterpartyName): array
    {
        $net = $invoice->getNetAmount();
        $vat = $invoice->getVatAmount();
        $gross = $invoice->getGrossAmount();

        return [
            'generated_at' => $this->generatedAt(),
            'counterparty.name' => $counterpartyName ?? self::EMPTY,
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

        return [
            'generated_at' => $this->generatedAt(),
            'counterparty.name' => $counterpartyName ?? self::EMPTY,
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
}