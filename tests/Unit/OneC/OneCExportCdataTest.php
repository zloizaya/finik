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

namespace App\Tests\Unit\OneC;

use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Job\OneC\Application\Service\OneCExportService;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

use function simplexml_load_string;

/**
 * `]]>` внутри значения разрывает CDATA-секцию в XML.
 * OneCExportService::text() экранирует его стандартным приёмом —
 * разбивкой на несколько CDATA-узлов.
 */
final class OneCExportCdataTest extends TestCase
{
    public function testCdataBreakSequenceInCounterpartyIsEscaped(): void
    {
        $xml = $this->exportXml(counterpartyName: 'ООО ]]> Тест');

        // Если ]]> не экранирован, XML станет невалидным.
        $parsed = simplexml_load_string($xml);
        self::assertNotFalse($parsed, 'Export XML must be well-formed');
    }

    public function testCdataBreakSequenceInDescriptionIsEscaped(): void
    {
        $xml = $this->exportXml(description: 'Оплата ]]> по договору');

        $parsed = simplexml_load_string($xml);
        self::assertNotFalse($parsed, 'Export XML must be well-formed');
    }

    public function testPlainValueIsUnchanged(): void
    {
        $xml = $this->exportXml(counterpartyName: 'ООО Ромашка');

        self::assertStringContainsString('ООО Ромашка', $xml);
        $parsed = simplexml_load_string($xml);
        self::assertNotFalse($parsed);
    }

    private function exportXml(
        ?string $counterpartyName = null,
        ?string $description = null,
    ): string {
        $counterpartyId = $counterpartyName === null ? null : 1;

        $transaction = $this->createTransaction($description, $counterpartyId);

        $transactionRepository = $this->createMock(TransactionRepositoryInterface::class);
        $transactionRepository->method('findByPeriod')->willReturn([$transaction]);

        $counterparty = null;
        if ($counterpartyName !== null) {
            $counterparty = new Counterparty(name: $counterpartyName);
        }

        $counterpartyRepository = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterpartyRepository->method('findById')->willReturn($counterparty);

        $invoiceRepository = $this->createMock(InvoiceRepositoryInterface::class);
        $invoiceRepository->method('findAll')->willReturn([]);

        $categoryRepository = $this->createMock(CategoryRepositoryInterface::class);

        $service = new OneCExportService(
            $transactionRepository,
            $invoiceRepository,
            $counterpartyRepository,
            $categoryRepository,
            $this->createMock(\App\Module\Wallet\Domain\Repository\WalletRepositoryInterface::class),
        );

        return $service->export('2026-01-01', '2026-01-31');
    }

    private function createTransaction(?string $description, ?int $counterpartyId): Transaction
    {
        $transaction = new Transaction(
            type: Transaction::TYPE_INCOME,
            amount: 100000,
            date: new DateTimeImmutable('2026-01-15'),
            walletId: 1,
            description: $description,
            counterpartyId: $counterpartyId,
        );

        $reflection = new \ReflectionProperty(Transaction::class, 'id');
        $reflection->setAccessible(true);
        $reflection->setValue($transaction, 1);

        return $transaction;
    }
}
