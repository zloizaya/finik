<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Module\Accounting\Domain\Enum\AccountType;
use App\Module\Accounting\Infrastructure\Repository\CycleTrialBalanceRepository;
use Codeception\Test\Unit;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\StatementInterface;
use DateTimeImmutable;

final class CycleTrialBalanceRepositoryTest extends Unit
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

        $capturedParams = [];
        $statement = $this->createMock(StatementInterface::class);
        $statement->method('fetchAll')->willReturn($rows);

        $database = $this->createMock(DatabaseInterface::class);
        $database->expects($this->once())
            ->method('query')
            ->with(
                $this->callback(static fn(string $sql): bool => str_contains($sql, ':reversedStatus')
                    && str_contains($sql, 'ORDER BY a.code ASC')
                    && !str_contains($sql, ':currency')),
                $this->callback(static function (array $params) use (&$capturedParams): bool {
                    $capturedParams = $params;

                    return true;
                }),
            )
            ->willReturn($statement);

        $repository = new CycleTrialBalanceRepository($database);
        $result = $repository->findByPeriod(
            new DateTimeImmutable('2026-11-01'),
            new DateTimeImmutable('2026-11-30'),
        );

        $this->assertCount(2, $result);
        $this->assertArrayNotHasKey('currency', $capturedParams);

        $this->assertSame(1, $result[0]->accountId);
        $this->assertSame(AccountType::Asset, $result[0]->accountType);
        $this->assertSame(1_000_00, $result[0]->openingDebit);
        $this->assertSame(500_00, $result[0]->turnoverDebit);
        $this->assertSame(1_300_00, $result[0]->closingDebit);
        $this->assertSame(0, $result[0]->closingCredit);

        $this->assertSame(0, $result[1]->closingDebit);
        $this->assertSame(1_000_00, $result[1]->closingCredit);
    }

    public function testFiltersByCurrencyWhenProvided(): void
    {
        $statement = $this->createMock(StatementInterface::class);
        $statement->method('fetchAll')->willReturn([]);

        $database = $this->createMock(DatabaseInterface::class);
        $database->expects($this->once())
            ->method('query')
            ->with(
                $this->callback(static fn(string $sql): bool => str_contains($sql, 'AND l.currency = :currency')),
                $this->callback(static fn(array $params): bool => ($params['currency'] ?? null) === 'USD'),
            )
            ->willReturn($statement);

        $repository = new CycleTrialBalanceRepository($database);
        $repository->findByPeriod(
            new DateTimeImmutable('2026-11-01'),
            new DateTimeImmutable('2026-11-30'),
            'USD',
        );
    }
}
