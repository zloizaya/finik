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

namespace App\Tests\Unit\Bank;

use App\Module\Bank\Domain\Exception\BankOperationMappingException;
use App\Module\Bank\Domain\Exception\ModulbankAccountNotFoundException;
use App\Module\Bank\Infrastructure\Provider\Modulbank\ModulbankResponseMapper;
use Codeception\Test\Unit;

/**
 * Маппинг ответов API Модульбанка: поиск accountId, фильтр статусов,
 * знак суммы по категории, копейки, валюта и даты.
 */
final class ModulbankResponseMapperTest extends Unit
{
    public function testFindAccountIdReturnsIdForAccountNumber(): void
    {
        $companies = [
            [
                'Inn' => '7736207543',
                'bankAccounts' => [
                    ['id' => 'first-id', 'number' => '40702810000000000001'],
                ],
            ],
            [
                'bankAccounts' => [
                    ['id' => 'target-id', 'number' => '40802810070000000001'],
                ],
            ],
        ];

        $this->assertSame(
            'target-id',
            ModulbankResponseMapper::findAccountId($companies, '40802810070000000001'),
        );
    }

    public function testFindAccountIdTrimsAccountNumber(): void
    {
        $companies = [
            ['bankAccounts' => [['id' => 'acc-1', 'number' => '40802810070000000001']]],
        ];

        $this->assertSame(
            'acc-1',
            ModulbankResponseMapper::findAccountId($companies, '  40802810070000000001  '),
        );
    }

    public function testFindAccountIdThrowsForUnknownAccount(): void
    {
        $companies = [
            ['bankAccounts' => [['id' => 'acc-1', 'number' => '40802810070000000001']]],
        ];

        $this->expectException(ModulbankAccountNotFoundException::class);
        ModulbankResponseMapper::findAccountId($companies, '40702810000000000002');
    }

    public function testFindAccountIdThrowsWhenTokenHasNoAccounts(): void
    {
        $this->expectException(ModulbankAccountNotFoundException::class);
        ModulbankResponseMapper::findAccountId([], '40802810070000000001');
    }

    public function testExecutedStatusesAreAccepted(): void
    {
        foreach (['Received', 'PayReceived', 'Executed'] as $status) {
            $this->assertTrue(ModulbankResponseMapper::isExecuted(['status' => $status]), $status);
        }
    }

    public function testNonExecutedStatusesAreRejected(): void
    {
        foreach (['Draft', 'Canceled', 'Rejected', ''] as $status) {
            $this->assertFalse(ModulbankResponseMapper::isExecuted(['status' => $status]), $status);
        }

        $this->assertFalse(ModulbankResponseMapper::isExecuted([]));
    }

    public function testDebetOperationIsIncomeWithPayer(): void
    {
        $dto = ModulbankResponseMapper::mapOperation([
            'id' => 'op-1',
            'status' => 'Received',
            'category' => 'Debet',
            'contragentName' => 'ООО Ромашка',
            'contragentInn' => '7736207543',
            'currency' => 'RUR',
            'amount' => 100000.0,
            'executed' => '2016-04-01T00:00:00',
            'paymentPurpose' => 'Оплата по договору Д-2026-001',
        ]);

        $this->assertSame('op-1', $dto->getOperationId());
        $this->assertSame(10000000, $dto->getAmount());
        $this->assertSame('ООО Ромашка', $dto->getPayerName());
        $this->assertSame('7736207543', $dto->getPayerInn());
        $this->assertNull($dto->getRecipientName());
        $this->assertNull($dto->getRecipientInn());
        $this->assertSame('Оплата по договору Д-2026-001', $dto->getPaymentPurpose());
        $this->assertSame('RUB', $dto->getCurrency());
        $this->assertSame('2016-04-01', $dto->getDate()->format('Y-m-d'));
    }

    public function testCreditOperationIsExpenseWithRecipient(): void
    {
        $dto = ModulbankResponseMapper::mapOperation([
            'id' => 'op-2',
            'status' => 'Executed',
            'category' => 'Credit',
            'contragentName' => 'ИП Иванов',
            'contragentInn' => '771512345678',
            'currency' => 'USD',
            'amount' => 250.5,
            'executed' => '2026-10-05T14:30:00',
            'paymentPurpose' => 'Аренда офиса',
        ]);

        $this->assertSame(-25050, $dto->getAmount());
        $this->assertNull($dto->getPayerName());
        $this->assertNull($dto->getPayerInn());
        $this->assertSame('ИП Иванов', $dto->getRecipientName());
        $this->assertSame('771512345678', $dto->getRecipientInn());
        $this->assertSame('USD', $dto->getCurrency());
        $this->assertSame('2026-10-05', $dto->getDate()->format('Y-m-d'));
    }

    public function testDateFallsBackToCreatedWhenExecutedMissing(): void
    {
        $dto = ModulbankResponseMapper::mapOperation([
            'id' => 'op-3',
            'category' => 'Debet',
            'amount' => 100,
            'created' => '2026-01-15T09:00:00',
        ]);

        $this->assertSame('2026-01-15', $dto->getDate()->format('Y-m-d'));
        $this->assertNull($dto->getCurrency());
        $this->assertNull($dto->getPayerName());
    }

    public function testOperationWithoutIdThrows(): void
    {
        $this->expectException(BankOperationMappingException::class);
        ModulbankResponseMapper::mapOperation([
            'category' => 'Debet',
            'amount' => 100,
            'executed' => '2026-01-15T09:00:00',
        ]);
    }

    public function testOperationWithUnknownCategoryThrows(): void
    {
        $this->expectException(BankOperationMappingException::class);
        ModulbankResponseMapper::mapOperation([
            'id' => 'op-4',
            'category' => 'SomethingElse',
            'amount' => 100,
            'executed' => '2026-01-15T09:00:00',
        ]);
    }

    public function testOperationWithoutDateThrows(): void
    {
        $this->expectException(BankOperationMappingException::class);
        ModulbankResponseMapper::mapOperation([
            'id' => 'op-5',
            'category' => 'Debet',
            'amount' => 100,
        ]);
    }

    public function testToKopecksConvertsRublesToInt(): void
    {
        $this->assertSame(10000000, ModulbankResponseMapper::toKopecks(100000.0));
        $this->assertSame(1500000, ModulbankResponseMapper::toKopecks('15000.00'));
        $this->assertSame(1500, ModulbankResponseMapper::toKopecks(15));
        $this->assertSame(1050, ModulbankResponseMapper::toKopecks(10.5));
        $this->assertSame(3334, ModulbankResponseMapper::toKopecks(33.335));
    }

    public function testToKopecksThrowsForUnexpectedType(): void
    {
        $this->expectException(BankOperationMappingException::class);
        ModulbankResponseMapper::toKopecks(null);
    }

    public function testToKopecksThrowsForNonNumericString(): void
    {
        $this->expectException(BankOperationMappingException::class);
        ModulbankResponseMapper::toKopecks('abc');
    }

    public function testNormalizeCurrencyMapsRurToRub(): void
    {
        $this->assertSame('RUB', ModulbankResponseMapper::normalizeCurrency('RUR'));
        $this->assertSame('RUB', ModulbankResponseMapper::normalizeCurrency('rur'));
        $this->assertSame('USD', ModulbankResponseMapper::normalizeCurrency('usd'));
        $this->assertNull(ModulbankResponseMapper::normalizeCurrency(null));
        $this->assertNull(ModulbankResponseMapper::normalizeCurrency(''));
        $this->assertNull(ModulbankResponseMapper::normalizeCurrency('   '));
    }
}
