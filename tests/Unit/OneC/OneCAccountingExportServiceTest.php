<?php

declare(strict_types=1);

namespace App\Tests\Unit\OneC;

use App\Module\Accounting\Domain\Entity\Account;
use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Entity\AccountingEntryLine;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Enum\AccountType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Module\Accounting\Domain\Repository\AccountRepositoryInterface;
use App\Module\Job\OneC\Application\Service\OneCAccountingExportService;
use App\Module\Job\OneC\Infrastructure\Format\AccountingCommerceMlFormatter;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

use function simplexml_load_string;

final class OneCAccountingExportServiceTest extends Unit
{
    public function testExportsOnlyBalancedEntriesWithTotals(): void
    {
        $service = $this->service();

        $xml = $service->export('2026-11-01', '2026-11-30');
        $parsed = simplexml_load_string($xml);

        $this->assertNotFalse($parsed);
        $entries = $parsed->xpath('//Проводки/Проводка');
        $this->assertIsArray($entries);
        $this->assertCount(1, $entries);

        $entry = $entries[0];
        $this->assertSame('1', (string) $entry->Ид);
        $this->assertSame('2026-11-01', (string) $entry->Дата);
        $this->assertSame('Проводка ]]> тест', (string) $entry->Описание);
        $this->assertSame('posted', (string) $entry->Статус);
        $this->assertSame('100', (string) $entry->ИтогоДебет);
        $this->assertSame('100', (string) $entry->ИтогоКредит);

        $lines = $entry->xpath('Строки/Строка');
        $this->assertIsArray($lines);
        $this->assertCount(2, $lines);
        $this->assertSame('62.01', (string) $lines[0]->СчетКод);
        $this->assertSame('100', (string) $lines[0]->Дебет);
        $this->assertSame('90.01', (string) $lines[1]->СчетКод);
        $this->assertSame('100', (string) $lines[1]->Кредит);
    }

    public function testUnbalancedEntryIsSkipped(): void
    {
        $service = $this->service();

        $xml = $service->export('2026-11-01', '2026-11-30');

        $this->assertStringNotContainsString('<Ид><![CDATA[2]]></Ид>', $xml);
        $this->assertStringNotContainsString('Несбалансированная', $xml);
    }

    public function testFilenameContainsPeriod(): void
    {
        $service = $this->service();

        $this->assertSame('finik_accounting_20261101_20261130.xml', $service->filename('2026-11-01', '2026-11-30'));
    }

    private function service(): OneCAccountingExportService
    {
        $debitAccount = new Account('62.01', 'Расчёты с покупателями', AccountType::Asset);
        $this->setId($debitAccount, 10);
        $creditAccount = new Account('90.01', 'Выручка', AccountType::Income);
        $this->setId($creditAccount, 11);

        $balanced = new AccountingEntry(
            new DateTimeImmutable('2026-11-01'),
            'Проводка ]]> тест',
            AccountingEventType::InvoiceCreated,
            'invoice',
            1,
            null,
            null,
            EntryStatus::Posted,
        );
        $this->setId($balanced, 1);

        $unbalanced = new AccountingEntry(
            new DateTimeImmutable('2026-11-02'),
            'Несбалансированная',
            AccountingEventType::Manual,
            null,
            null,
            null,
            null,
            EntryStatus::Posted,
        );
        $this->setId($unbalanced, 2);

        $entries = $this->createMock(AccountingEntryRepositoryInterface::class);
        $entries->method('findByPeriod')->willReturn([$balanced, $unbalanced]);
        $entries->method('findLinesByEntryIds')->willReturn([
            1 => [
                new AccountingEntryLine(1, 10, debit: 100, currency: 'RUB', memo: 'Дебет'),
                new AccountingEntryLine(1, 11, credit: 100, currency: 'RUB', memo: 'Кредит'),
            ],
            2 => [
                new AccountingEntryLine(2, 10, debit: 100, currency: 'RUB'),
                new AccountingEntryLine(2, 11, credit: 90, currency: 'RUB'),
            ],
        ]);

        $accounts = $this->createMock(AccountRepositoryInterface::class);
        $accounts->method('findAll')->willReturn([$debitAccount, $creditAccount]);

        return new OneCAccountingExportService($entries, $accounts, new AccountingCommerceMlFormatter());
    }

    private function setId(object $entity, int $id): void
    {
        $reflection = new ReflectionProperty($entity, 'id');
        $reflection->setValue($entity, $id);
    }
}
