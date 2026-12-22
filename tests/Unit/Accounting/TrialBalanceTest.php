<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Module\Accounting\Application\Service\TrialBalanceService;
use App\Module\Accounting\Domain\Enum\AccountType;
use App\Module\Accounting\Domain\Exception\AccountingValidationException;
use App\Module\Accounting\Domain\Repository\TrialBalanceRepositoryInterface;
use App\Module\Accounting\Domain\ValueObject\TrialBalanceRow;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class TrialBalanceTest extends Unit
{
    public function testDelegatesPeriodAndNormalizedCurrencyToRepository(): void
    {
        $row = new TrialBalanceRow(
            accountId: 1,
            code: '51',
            name: 'Расчётные счета',
            accountType: AccountType::Asset,
            currency: 'USD',
            openingDebit: 1_000_00,
            openingCredit: 0,
            turnoverDebit: 500_00,
            turnoverCredit: 200_00,
            closingDebit: 1_300_00,
            closingCredit: 0,
        );
        $from = new DateTimeImmutable('2026-11-01');
        $to = new DateTimeImmutable('2026-11-30');

        $repository = $this->createMock(TrialBalanceRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('findByPeriod')
            ->with($from, $to, 'USD')
            ->willReturn([$row]);

        $service = new TrialBalanceService($repository);
        $result = $service->getTrialBalance($from, $to, ' usd ');

        $this->assertSame([$row], $result);
    }

    public function testPassesNullCurrencyWhenEmpty(): void
    {
        $from = new DateTimeImmutable('2026-11-01');
        $to = new DateTimeImmutable('2026-11-30');

        $repository = $this->createMock(TrialBalanceRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('findByPeriod')
            ->with($from, $to, null)
            ->willReturn([]);

        $service = new TrialBalanceService($repository);
        $this->assertSame([], $service->getTrialBalance($from, $to, ' '));
    }

    public function testRejectsInvertedPeriod(): void
    {
        $repository = $this->createMock(TrialBalanceRepositoryInterface::class);
        $repository->expects($this->never())->method('findByPeriod');
        $service = new TrialBalanceService($repository);

        $this->expectException(AccountingValidationException::class);
        $service->getTrialBalance(
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-11-01'),
        );
    }

    public function testRejectsInvalidCurrency(): void
    {
        $repository = $this->createMock(TrialBalanceRepositoryInterface::class);
        $repository->expects($this->never())->method('findByPeriod');
        $service = new TrialBalanceService($repository);

        $this->expectException(AccountingValidationException::class);
        $service->getTrialBalance(
            new DateTimeImmutable('2026-11-01'),
            new DateTimeImmutable('2026-11-30'),
            'RUBLE',
        );
    }
}
