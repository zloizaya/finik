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

namespace App\Module\Job\OneC\Application\Service;

use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceItemRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Job\OneC\Domain\Dto\OneCPaymentOrder;
use App\Module\Job\OneC\Domain\Service\OneCBuhExportServiceInterface;
use App\Module\Job\OneC\Domain\ValueObject\GeneratedDocument;
use App\Module\Job\OneC\Infrastructure\File\OneCClientBankExchangeFormatter;
use App\Module\Job\OneC\Infrastructure\Format\EnterpriseDataFormatter;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use DateTimeImmutable;

/**
 * Выгрузка в 1С:Бухгалтерию (EnterpriseData) и клиент-банк (1CClientBankExchange).
 *
 * Суммы в EnterpriseData — рубли с копейками; в клиент-банке — как требует
 * формат 1С (тоже рубли с копейками через OneCPaymentOrder::amount()).
 */
final readonly class OneCBuhExportService implements OneCBuhExportServiceInterface
{
    public function __construct(
        private EnterpriseDataFormatter $formatter,
        private OneCClientBankExchangeFormatter $clientBankFormatter,
        private TransactionRepositoryInterface $transactionRepository,
        private InvoiceRepositoryInterface $invoiceRepository,
        private InvoiceItemRepositoryInterface $invoiceItemRepository,
        private CounterpartyRepositoryInterface $counterpartyRepository,
    ) {}

    public function exportCounterparties(string $from, string $to): GeneratedDocument
    {
        $start = $this->parseDate($from);
        $end = $this->parseDate($to);

        /** @var array<int, int> $ids */
        $ids = [];
        foreach ($this->transactionRepository->findByPeriod($start, $end) as $transaction) {
            $counterpartyId = $transaction->getCounterpartyId();
            if ($counterpartyId !== null) {
                $ids[$counterpartyId] = $counterpartyId;
            }
        }
        foreach ($this->invoiceRepository->findAll(from: $start, to: $end) as $invoice) {
            $ids[$invoice->getCounterpartyId()] = $invoice->getCounterpartyId();
        }

        $rows = [];
        foreach ($ids as $counterpartyId) {
            $counterparty = $this->counterpartyRepository->findById($counterpartyId);
            if ($counterparty === null) {
                continue;
            }
            $rows[] = [
                'name' => $counterparty->getName() ?? '',
                'inn' => $counterparty->getInn() ?? '',
                'kpp' => $counterparty->getKpp() ?? '',
            ];
        }

        return $this->xmlDocument(
            'counterparties',
            $from,
            $to,
            $this->formatter->formatCatalogCounterparties($from, $to, $rows),
        );
    }

    public function exportInvoices(string $from, string $to): GeneratedDocument
    {
        $start = $this->parseDate($from);
        $end = $this->parseDate($to);

        $rows = [];
        // receivable = выставлен контрагенту (income) → Document_СчетФактураВыданный.
        foreach ($this->invoiceRepository->findAll(kind: 'receivable', from: $start, to: $end) as $invoice) {
            $items = [];
            $invoiceId = $invoice->getId();
            if ($invoiceId !== null) {
                foreach ($this->invoiceItemRepository->findByInvoice($invoiceId) as $item) {
                    $items[] = [
                        'name' => $item->getName(),
                        'quantity' => $item->getQuantity(),
                        'unit' => $item->getUnit(),
                        'priceKopecks' => $item->getPrice(),
                        'amountKopecks' => $item->getAmount(),
                        'vatRate' => $item->getVatRate(),
                        'vatAmountKopecks' => $item->getVatAmount(),
                    ];
                }
            }

            $rows[] = [
                'number' => $invoice->getNumber(),
                'date' => $invoice->getIssuedAt(),
                'amountKopecks' => $invoice->getAmount(),
                'counterpartyName' => $this->counterpartyName($invoice->getCounterpartyId()),
                'items' => $items,
            ];
        }

        return $this->xmlDocument(
            'invoices',
            $from,
            $to,
            $this->formatter->formatInvoices($from, $to, $rows),
        );
    }

    public function exportBankDocuments(string $from, string $to): GeneratedDocument
    {
        $start = $this->parseDate($from);
        $end = $this->parseDate($to);

        $rows = [];
        foreach ($this->transactionRepository->findByPeriod($start, $end) as $transaction) {
            // Document_ПоступлениеНаРасчетныйСчет — только поступления:
            // income и входящая нога перевода (amount > 0 по конвенции знаков).
            $type = $transaction->getType();
            $isIncoming = $type === 'income' || ($type === 'transfer' && $transaction->getAmount() > 0);
            if (!$isIncoming) {
                continue;
            }
            $rows[] = [
                'number' => (string) $transaction->getId(),
                'date' => $transaction->getDate(),
                'amountKopecks' => $transaction->getAmount(),
                'purpose' => $transaction->getDescription() ?? '',
                'counterpartyName' => $this->counterpartyName($transaction->getCounterpartyId()),
            ];
        }

        return $this->xmlDocument(
            'bankdocs',
            $from,
            $to,
            $this->formatter->formatBankDocuments($from, $to, $rows),
        );
    }

    public function exportClientBank(string $from, string $to): GeneratedDocument
    {
        $start = $this->parseDate($from);
        $end = $this->parseDate($to);

        $orders = [];
        foreach ($this->transactionRepository->findByPeriod($start, $end) as $transaction) {
            $counterpartyId = $transaction->getCounterpartyId();
            $counterparty = $counterpartyId !== null
                ? $this->counterpartyRepository->findById($counterpartyId)
                : null;
            $orders[] = new OneCPaymentOrder(
                number: (string) $transaction->getId(),
                date: $transaction->getDate(),
                // Нога перевода может быть отрицательной — в клиент-банке
                // обе ноги выгружаются положительными платёжными документами.
                amountKopecks: abs($transaction->getAmount()),
                payerAccount: '40702810000000000000',
                payerName: 'Организация',
                payerInn: '7700000000',
                payerKpp: '770001001',
                payerBankName: 'Банк',
                payerBik: '044525000',
                payerCorrAccount: '30101810400000000000',
                recipientAccount: '40702810000000000001',
                recipientName: $counterparty?->getName() ?? '',
                recipientInn: $counterparty?->getInn() ?? '',
                recipientKpp: $counterparty?->getKpp() ?? '',
                recipientBankName: 'Банк получателя',
                recipientBik: '044525001',
                recipientCorrAccount: '30101810400000000001',
                purpose: $transaction->getDescription() ?? '',
            );
        }

        return new GeneratedDocument(
            fileName: $this->filename('client-bank', $from, $to, 'txt'),
            content: $this->clientBankFormatter->format($orders, 'Организация'),
            contentType: 'text/plain; charset=utf-8',
        );
    }

    public function exportEnterpriseData(string $from, string $to, array $types): GeneratedDocument
    {
        if ($types === []) {
            $types = ['counterparties', 'invoices', 'payments'];
        }

        $parts = [];
        foreach ($types as $type) {
            $document = match ($type) {
                'counterparties' => $this->exportCounterparties($from, $to),
                'invoices' => $this->exportInvoices($from, $to),
                'payments' => $this->exportBankDocuments($from, $to),
                default => null,
            };
            if ($document !== null) {
                $parts[] = $document->content;
            }
        }

        return new GeneratedDocument(
            fileName: $this->filename('enterprise-data', $from, $to),
            content: $this->formatter->combine($parts),
            contentType: 'application/xml; charset=utf-8',
        );
    }

    private function xmlDocument(string $prefix, string $from, string $to, string $content): GeneratedDocument
    {
        return new GeneratedDocument(
            fileName: $this->filename($prefix, $from, $to),
            content: $content,
            contentType: 'application/xml; charset=utf-8',
        );
    }

    private function filename(string $prefix, string $from, string $to, string $extension = 'xml'): string
    {
        $stamp = static function (string $value): string {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
            if ($parsed === false) {
                return 'invalid';
            }

            return preg_replace('/[^A-Za-z0-9\-_]/', '', $parsed->format('Ymd')) ?? 'invalid';
        };

        return sprintf('%s_%s_%s.%s', $prefix, $stamp($from), $stamp($to), $extension);
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));

        return $parsed === false ? new DateTimeImmutable('today') : $parsed;
    }

    private function counterpartyName(?int $counterpartyId): string
    {
        if ($counterpartyId === null) {
            return '';
        }

        return $this->counterpartyRepository->findById($counterpartyId)?->getName() ?? '';
    }
}
