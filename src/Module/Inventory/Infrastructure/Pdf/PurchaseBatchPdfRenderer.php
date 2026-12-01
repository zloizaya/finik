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

namespace App\Module\Inventory\Infrastructure\Pdf;

use App\Module\Inventory\Application\Service\PurchaseBatchPdfRendererInterface;
use App\Module\Inventory\Domain\ValueObject\PurchaseBatchDocument;
use App\Module\Inventory\Domain\ValueObject\PurchaseBatchDocumentItem;
use App\Shared\Domain\Money\MoneyFormatter;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

use function array_map;
use function count;
use function htmlspecialchars;
use function implode;
use function is_string;
use function nl2br;

/**
 * Системный бланк партии закупки: mPDF + встроенный HTML.
 *
 * Пользовательские шаблоны DocumentTemplate здесь не применяются: для партии
 * не заведён тип документа, а печать должна работать без предварительной
 * загрузки DOCX/XLSX.
 */
final readonly class PurchaseBatchPdfRenderer implements PurchaseBatchPdfRendererInterface
{
    public function render(PurchaseBatchDocument $document): string
    {
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'tempDir' => sys_get_temp_dir(),
            'default_font' => 'dejavusans',
            'default_font_size' => 9,
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 10,
            'margin_bottom' => 12,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);
        $mpdf->showImageErrors = false;
        $mpdf->WriteHTML($this->html($document));

        $pdf = $mpdf->Output('', Destination::STRING_RETURN);

        return is_string($pdf) ? $pdf : '';
    }

    private function html(PurchaseBatchDocument $document): string
    {
        $rows = [];
        $index = 1;
        foreach ($document->items as $item) {
            $rows[] = $this->itemRow($item, $index, $document->currency);
            $index++;
        }

        $supplier = $this->supplierBlock($document);
        $requests = $document->requestNumbers === []
            ? '—'
            : implode(', ', array_map(fn (string $number): string => $this->e($number), $document->requestNumbers));

        $notes = $document->notes === null
            ? ''
            : '<div class="notes"><strong>Примечание:</strong> ' . nl2br(self::e($document->notes)) . '</div>';

        $total = MoneyFormatter::format($document->totalAmount, $document->currency);

        return <<<HTML
            <style>
                body { font-family: dejavusans, sans-serif; color: #1f1f1f; }
                h1 { font-size: 16pt; margin: 0 0 2mm; }
                .subtitle { color: #555; font-size: 9pt; margin-bottom: 5mm; }
                .meta { width: 100%; border-collapse: collapse; margin-bottom: 5mm; }
                .meta td { padding: 1.2mm 2mm; vertical-align: top; border-bottom: 0.2mm solid #e3e3e3; }
                .meta .label { width: 42mm; color: #666; }
                table.items { width: 100%; border-collapse: collapse; }
                table.items th, table.items td { border: 0.2mm solid #bdbdbd; padding: 1.4mm; vertical-align: top; }
                table.items th { background: #f2f2f2; font-weight: bold; text-align: left; }
                table.items td.num, table.items th.num { text-align: right; white-space: nowrap; }
                tr.total td { font-weight: bold; border-top: 0.4mm solid #333; }
                .notes { margin-top: 5mm; padding: 2.5mm; background: #f7f7f7; }
                .muted { color: #777; }
            </style>
            <h1>Партия закупки № {$this->e($document->number)}</h1>
            <div class="subtitle">Создана {$this->e($document->createdAt->format('d.m.Y H:i'))}</div>
            <table class="meta">
                <tr><td class="label">Закупщик</td><td>{$this->e($document->buyerName ?? '—')}</td></tr>
                <tr><td class="label">Склад</td><td>{$this->e($document->warehouseName ?? 'Не указан')}</td></tr>
                <tr><td class="label">Желаемая дата поставки</td><td>{$this->e($document->desiredDate?->format('d.m.Y') ?? 'Не указана')}</td></tr>
                <tr><td class="label">Поставщик</td><td>{$supplier}</td></tr>
                <tr><td class="label">Исходные заявки</td><td>{$requests}</td></tr>
            </table>
            <table class="items">
                <thead>
                    <tr>
                        <th class="num" style="width: 8mm;">№</th>
                        <th style="width: 22mm;">Артикул</th>
                        <th>Наименование</th>
                        <th style="width: 12mm;">Ед.</th>
                        <th class="num" style="width: 16mm;">Кол-во</th>
                        <th class="num" style="width: 24mm;">Цена</th>
                        <th class="num" style="width: 16mm;">НДС</th>
                        <th class="num" style="width: 26mm;">Сумма</th>
                    </tr>
                </thead>
                <tbody>
                    {$this->rows($rows)}
                    <tr class="total">
                        <td colspan="7">Итого</td>
                        <td class="num">{$this->e($total)}</td>
                    </tr>
                </tbody>
            </table>
            {$notes}
            HTML;
    }

    /**
     * @param list<string> $rows
     */
    private function rows(array $rows): string
    {
        return count($rows) === 0
            ? '<tr><td colspan="8" class="muted">Позиции не указаны</td></tr>'
            : implode('', $rows);
    }

    private function itemRow(PurchaseBatchDocumentItem $item, int $index, string $currency): string
    {
        $vat = $item->vatRate === null ? 'Без НДС' : $item->vatRate . '%';
        $price = MoneyFormatter::format($item->unitPrice, $currency);
        $total = MoneyFormatter::format($item->totalAmount, $currency);
        $note = $item->note === null
            ? ''
            : '<div class="muted">' . $this->e($item->note) . '</div>';

        return '<tr>'
            . '<td class="num">' . $index . '</td>'
            . '<td>' . $this->e($item->sku ?? '—') . '</td>'
            . '<td>' . $this->e($item->name) . $note . '</td>'
            . '<td>' . $this->e($item->unit) . '</td>'
            . '<td class="num">' . $item->quantity . '</td>'
            . '<td class="num">' . $this->e($price) . '</td>'
            . '<td class="num">' . $this->e($vat) . '</td>'
            . '<td class="num">' . $this->e($total) . '</td>'
            . '</tr>';
    }

    private function supplierBlock(PurchaseBatchDocument $document): string
    {
        if ($document->supplierName === null) {
            return '<span class="muted">Поставщик не указан</span>';
        }

        $requisites = [];
        if ($document->supplierInn !== null) {
            $requisites[] = 'ИНН ' . $this->e($document->supplierInn);
        }
        if ($document->supplierKpp !== null) {
            $requisites[] = 'КПП ' . $this->e($document->supplierKpp);
        }

        $html = $this->e($document->supplierName);
        if ($requisites !== []) {
            $html .= '<div class="muted">' . implode(', ', $requisites) . '</div>';
        }

        return $html;
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
