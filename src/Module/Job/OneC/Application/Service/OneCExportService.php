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

use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Job\OneC\Domain\Exception\OneCInvalidDocumentException;
use App\Module\Job\OneC\Domain\Service\OneCExportServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use DateTimeImmutable;

/**
 * Выгрузка в CommerceML 3.1: платёжные документы (операции) и счета-фактуры.
 *
 * Суммы выгружаются в копейках — целыми числами, без округления: так же, как они
 * хранятся в учёте. Переводы между кошельками выгружаются обеими ногами (в 1С это
 * два платёжных документа), что соответствует модели системы.
 */
final readonly class OneCExportService implements OneCExportServiceInterface
{
    private const MAX_PERIOD_DAYS = 1825;

    public function __construct(
        private TransactionRepositoryInterface $transactionRepository,
        private InvoiceRepositoryInterface $invoiceRepository,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private WalletRepositoryInterface $walletRepository,
    ) {
    }

    public function export(string $from, string $to): string
    {
        $start = $this->parseDate($from, 'from');
        $end = $this->parseDate($to, 'to');
        if ($start > $end) {
            throw OneCInvalidDocumentException::malformed('period start is after period end');
        }
        if ($start->diff($end)->days > self::MAX_PERIOD_DAYS) {
            throw OneCInvalidDocumentException::malformed('period is longer than 5 years');
        }

        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;

        $root = $document->createElement('CommerceML');
        $root->setAttribute('version', '3.10');
        $root->setAttribute('generatedAt', $end->format(\DateTimeInterface::ATOM));
        $document->appendChild($root);

        $root->appendChild($this->header($document, 'ПлатёжныеДокументы', $from, $to));
        $root->appendChild($this->payments($document, $start, $end));
        $root->appendChild($this->header($document, 'СчетаФактуры', $from, $to));
        $root->appendChild($this->invoices($document, $start, $end));

        return (string) $document->saveXML();
    }

    public function filename(string $from, string $to): string
    {
        $stamp = static function (string $value): string {
            $parsed = date_create_immutable($value);
            $name = $parsed === false ? 'invalid' : $parsed->format('Ymd');

            return preg_replace('/[^A-Za-z0-9\-_]/', '', $name) ?? 'invalid';
        };

        return "finik_{$stamp($from)}_{$stamp($to)}.xml";
    }

    private function parseDate(string $value, string $field): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
        if ($parsed === false || $parsed->format('Y-m-d') !== trim($value)) {
            throw OneCInvalidDocumentException::malformed("'{$field}' must be a date in Y-m-d");
        }

        return $parsed;
    }

    private function header(\DOMDocument $document, string $type, string $from, string $to): \DOMElement
    {
        $catalog = $document->createElement('Отчет');
        $catalog->appendChild($this->text($document, 'Тип', $type));
        $catalog->appendChild($this->text($document, 'Ид', $type . '-' . $from . '-' . $to));
        $catalog->appendChild($this->text($document, 'ДатаФормирования', (new DateTimeImmutable())->format('Y-m-d')));
        $catalog->appendChild($this->text($document, 'ПериодС', $from));
        $catalog->appendChild($this->text($document, 'ПериодПо', $to));

        return $catalog;
    }

    private function payments(\DOMDocument $document, DateTimeImmutable $start, DateTimeImmutable $end): \DOMElement
    {
        $documents = $document->createElement('Документы');

        foreach ($this->transactionRepository->findByPeriod($start, $end) as $transaction) {
            $node = $document->createElement('ПлатёжныйДокумент');
            $node->appendChild($this->text($document, 'Ид', (string) $transaction->getId()));
            $node->appendChild($this->text($document, 'Номер', (string) $transaction->getId()));
            $node->appendChild($this->text($document, 'Дата', $transaction->getDate()->format('Y-m-d')));
            $node->appendChild(
                $this->text($document, 'Тип', $transaction->getType() === 'income' ? 'Приход' : 'Расход'),
            );
            $node->appendChild($this->text($document, 'Сумма', (string) $transaction->getAmount()));
            $node->appendChild($this->text($document, 'Валюта', ($this->walletRepository->findById($transaction->getWalletId())?->getCurrency() ?? "RUB")));
            $node->appendChild($this->text($document, 'Назначение', $transaction->getDescription() ?? ''));

            $vatRate = $transaction->getVatRate();
            if ($vatRate !== null) {
                $node->appendChild($this->text($document, 'НДС', (string) $vatRate));
            }

            $counterparty = $this->counterpartyName($transaction->getCounterpartyId());
            if ($counterparty !== null) {
                $node->appendChild($this->text($document, 'Контрагент', $counterparty));
            }

            $categoryId = $transaction->getCategoryId();
            $category = $categoryId === null ? null : $this->categoryRepository->findById($categoryId);
            if ($category !== null) {
                $node->appendChild($this->text($document, 'СтатьяДвижения', $category->getName()));
            }

            $documents->appendChild($node);
        }

        return $documents;
    }

    private function invoices(\DOMDocument $document, DateTimeImmutable $start, DateTimeImmutable $end): \DOMElement
    {
        $documents = $document->createElement('Документы');

        foreach ($this->invoiceRepository->findAll(from: $start, to: $end) as $invoice) {
            $node = $document->createElement('СчётФактура');
            $node->appendChild($this->text($document, 'Ид', (string) $invoice->getId()));
            $node->appendChild($this->text($document, 'Номер', $invoice->getNumber()));
            $node->appendChild($this->text($document, 'Дата', $invoice->getIssuedAt()->format('Y-m-d')));
            $node->appendChild(
                $this->text(
                    $document,
                    'Вид',
                    $invoice->getKind() === 'payable' ? 'СчетФактураВыданный' : 'СчетФактураПолученный',
                ),
            );
            $node->appendChild($this->text($document, 'Сумма', (string) $invoice->getAmount()));
            $node->appendChild($this->text($document, 'Оплачено', (string) $invoice->getPaidAmount()));
            $node->appendChild($this->text($document, 'Валюта', $invoice->getCurrency()));
            $node->appendChild($this->text($document, 'Статус', $invoice->getStatus()));

            $counterparty = $this->counterpartyName($invoice->getCounterpartyId());
            if ($counterparty !== null) {
                $node->appendChild($this->text($document, 'Контрагент', $counterparty));
            }

            $documents->appendChild($node);
        }

        return $documents;
    }

    private function counterpartyName(?int $counterpartyId): ?string
    {
        if ($counterpartyId === null) {
            return null;
        }

        return $this->counterpartyRepository->findById($counterpartyId)?->getName();
    }

    private function text(\DOMDocument $document, string $tag, string $value): \DOMElement
    {
        $node = $document->createElement($tag);
        if ($value !== '') {
            // `]]>` внутри значения разрывает CDATA-секцию.
            // Стандартное решение — разбить на несколько CDATA-узлов.
            $value = str_replace(']]>', ']]]]><![CDATA[>', $value);
            $node->appendChild($document->createCDATASection($value));
        }

        return $node;
    }
}
