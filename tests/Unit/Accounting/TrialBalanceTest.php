<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Module\Accounting\Application\Service\TrialBalanceService;
use App\Module\Accounting\Domain\Enum\AccountType;
use App\Module\Accounting\Domain\Exception\AccountingValidationException;
use Codeception\Test\Unit;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\StatementInterface;
use DateTimeImmutable;

final class TrialBalanceTest extends Unit
{
    public function testBuildsOpeningTurnoverAndClosingBalances(): void
    {
        $rows = [
            [
                'account_id' => 1,
                'code' => '51',
                'name' => 'Расчётные счета',
                'account_type' => 'asset',
                'currency' => 'RUB',
                'opening_debit' => 1_000_00,
                'opening_credit' => 0,
                'turnover_debit' => 500_00,
                'turnover_credit' => 200_00,
            ],
            [
                'account_id' => 2,
                'code' => '90.01',
                'name' => 'Выручка',
                'account_type' => 'income',
                'currency' => 'RUB',
                'opening_debit' => 0,
                'opening_credit' => 300_00,
                'turnover_debit' => 0,
                'turnover_credit' => 700_00,
            ],
        ];

        $service = $this->buildService($rows);
        $result = $service->getTrialBalance(
            new DateTimeImmutable('2026-11-01'),
            new DateTimeImmutable('2026-11-30'),
        );

        $this->assertCount(2, $result);

        $this->assertSame(1, $result[0]->accountId);
        $this->assertSame(AccountType::Asset, $result[0]->accountType);
        $this->assertSame(1_000_00, $result[0]->openingDebit);
        $this->assertSame(500_00, $result[0]->turnoverDebit);
        $this->assertSame(1_300_00, $result[0]->closingDebit);
        $this->assertSame(0, $result[0]->closingCredit);

        $this->assertSame(0, $result[1]->closingDebit);
        $this->assertSame(1_000_00, $result[1]->closingCredit);
    }

    public function testRejectsInvertedPeriod(): void
    {
        $service = $this->buildService([]);

        $this->expectException(AccountingValidationException::class);
        $service->getTrialBalance(
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-11-01'),
        );
    }

    public function testRejectsInvalidCurrency(): void
    {
        $service = $this->buildService([]);

        $this->expectException(AccountingValidationException::class);
        $service->getTrialBalance(
            new DateTimeImmutable('2026-11-01'),
            new DateTimeImmutable('2026-11-30'),
            'RUBLE',
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function buildService(array $rows): TrialBalanceService
    {
        $statement = $this->createMock(StatementInterface::class);
        $statement->method('fetchAll')->willReturn($rows);

        $database = $this->createMock(DatabaseInterface::class);
        $database->expects($this->any())
            ->method('query')
            ->with(
                $this->callback(static fn(string $sql): bool => str_contains($sql, ':reversedStatus')
                    && str_contains($sql, 'ORDER BY a.code ASC')),
                $this->anything(),
            )
            ->willReturn($statement);

        return new TrialBalanceService($database);
    }
}
