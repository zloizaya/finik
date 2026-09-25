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
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Pdf\Domain\Service\PdfGeneratorInterface;
use App\Module\Vat\Domain\Entity\VatInvoice;
use App\Shared\Domain\Money\MoneyFormatter;
use Dompdf\Dompdf;
use Dompdf\Options;
use Yiisoft\View\ViewInterface;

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
    ) {
    }

    public function invoice(Invoice $invoice, ?string $counterpartyName = null): string
    {
        $title = self::KIND_LABELS[$invoice->getKind()] ?? 'Счёт на оплату';

        return $this->render('invoice', $title, [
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
        return $this->render('act', 'Акт выполненных работ', [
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
        return $this->render('vat-invoice', self::KIND_LABELS[$invoice->getKind()] ?? 'Счёт-фактура', [
            'number' => $invoice->getNumber(),
            'issuedAt' => $invoice->getIssuedAt(),
            'counterparty' => $counterpartyName ?? '—',
            'net' => MoneyFormatter::format($invoice->getNetAmount()),
            'vatRate' => $invoice->getVatRate(),
            'vat' => MoneyFormatter::format($invoice->getVatAmount()),
            'gross' => MoneyFormatter::format($invoice->getGrossAmount()),
            'status' => self::STATUS_LABELS[$invoice->getStatus()] ?? $invoice->getStatus(),
        ]);
    }

    public function contract(Contract $contract, ?string $counterpartyName = null): string
    {
        $amount = $contract->getAmount();

        return $this->render('contract', 'Договор', [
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
     * @param array<string, mixed> $parameters
     */
    private function render(string $template, string $title, array $parameters): string
    {
        $content = $this->view->render('templates/pdf/' . $template, $parameters);
        $html = $this->view->render('templates/pdf/_layout', ['title' => $title, 'content' => $content]);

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
