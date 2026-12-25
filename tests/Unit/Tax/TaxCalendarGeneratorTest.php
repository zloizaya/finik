<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tax;

use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Tax\Application\Service\TaxCalendarService;
use App\Module\Tax\Application\Service\TaxServiceInterface;
use App\Module\Tax\Domain\Entity\TaxCalendarRule;
use App\Module\Tax\Domain\Entity\TaxObligation;
use App\Module\Tax\Domain\Enum\TaxObligationKind;
use App\Module\Tax\Domain\Enum\TaxPeriodicity;
use App\Shared\Domain\Tax\TaxRegime;
use App\Module\Tax\Domain\Repository\TaxCalendarRuleRepositoryInterface;
use App\Module\Tax\Domain\Repository\TaxObligationRepositoryInterface;
use App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface;
use App\Module\Tax\Domain\ValueObject\TaxCalendarRuleDefaults;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use Codeception\Test\Unit;
use Psr\EventDispatcher\EventDispatcherInterface;

final class TaxCalendarGeneratorTest extends Unit
{
    public function testGeneratesQuarterlyPeriodsAndSkipsExisting(): void
    {
        $obligations = $this->createMock(TaxObligationRepositoryInterface::class);
        $rules = $this->createMock(TaxCalendarRuleRepositoryInterface::class);
        $rules->method('findByRegime')->with(TaxRegime::USN_INCOME)->willReturn([
            new TaxCalendarRule(TaxRegime::USN_INCOME, TaxObligationKind::UsnAdvance, TaxPeriodicity::Quarterly, 1, 28),
        ]);
        $obligations->method('findExisting')->willReturnOnConsecutiveCalls(null, null, null, null);
        $obligations->expects($this->exactly(4))->method('save');

        $service = new TaxCalendarService(
            $obligations,
            $rules,
            $this->createMock(TaxProfileRepositoryInterface::class),
            $this->createMock(TaxServiceInterface::class),
            $this->createMock(TransactionRepositoryInterface::class),
            $this->createMock(\App\Module\Wallet\Domain\Repository\WalletRepositoryInterface::class),
            $this->createMock(AuditServiceInterface::class),
            $this->createMock(EventDispatcherInterface::class),
        );

        $result = $service->generateForYear(2026);

        $this->assertSame(4, $result['created']);
        $this->assertSame(0, $result['skipped']);
    }

    public function testReturnsZeroWhenThereAreNoRules(): void
    {
        $obligations = $this->createMock(TaxObligationRepositoryInterface::class);
        $rules = $this->createMock(TaxCalendarRuleRepositoryInterface::class);
        $rules->method('findByRegime')->willReturn([]);
        $obligations->expects($this->never())->method('save');

        $service = new TaxCalendarService(
            $obligations,
            $rules,
            $this->createMock(TaxProfileRepositoryInterface::class),
            $this->createMock(TaxServiceInterface::class),
            $this->createMock(TransactionRepositoryInterface::class),
            $this->createMock(\App\Module\Wallet\Domain\Repository\WalletRepositoryInterface::class),
            $this->createMock(AuditServiceInterface::class),
            $this->createMock(EventDispatcherInterface::class),
        );

        $result = $service->generateForYear(2026);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $result['skipped']);
    }

    public function testSkipsAllExistingPeriods(): void
    {
        $obligations = $this->createMock(TaxObligationRepositoryInterface::class);
        $rules = $this->createMock(TaxCalendarRuleRepositoryInterface::class);
        $rules->method('findByRegime')->with(TaxRegime::USN_INCOME)->willReturn([
            new TaxCalendarRule(TaxRegime::USN_INCOME, TaxObligationKind::UsnAdvance, TaxPeriodicity::Quarterly, 1, 28),
        ]);
        $existing = $this->createMock(TaxObligation::class);
        $obligations->method('findExisting')->willReturn($existing);
        $obligations->expects($this->never())->method('save');

        $service = new TaxCalendarService(
            $obligations,
            $rules,
            $this->createMock(TaxProfileRepositoryInterface::class),
            $this->createMock(TaxServiceInterface::class),
            $this->createMock(TransactionRepositoryInterface::class),
            $this->createMock(\App\Module\Wallet\Domain\Repository\WalletRepositoryInterface::class),
            $this->createMock(AuditServiceInterface::class),
            $this->createMock(EventDispatcherInterface::class),
        );

        $result = $service->generateForYear(2026);

        $this->assertSame(0, $result['created']);
        $this->assertSame(4, $result['skipped']);
    }

    public function testDefaultsCoverAllTaxRegimes(): void
    {
        $definitions = TaxCalendarRuleDefaults::definitions();

        $this->assertCount(19, $definitions);
        foreach (TaxRegime::cases() as $regime) {
            $this->assertNotEmpty(array_filter(
                $definitions,
                static fn(array $definition): bool => $definition['regime'] === $regime,
            ));
        }
    }
}
