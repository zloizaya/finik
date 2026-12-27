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

namespace App\Tests\Unit\Deal;

use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Deal\Application\Service\DealPayrollKpiProvider;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Shared\Module\ModuleStateInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

final class DealPayrollKpiProviderTest extends Unit
{
    public function testReturnsNullWhenDealModuleDisabled(): void
    {
        $deals = $this->createMock(DealRepositoryInterface::class);
        $deals->expects($this->never())->method('findWonForResponsibleInPeriod');

        $moduleState = $this->createMock(ModuleStateInterface::class);
        $moduleState->method('isEnabled')->with('deal')->willReturn(false);

        $provider = new DealPayrollKpiProvider(
            $deals,
            $this->createMock(CurrencyServiceInterface::class),
            $moduleState,
        );

        self::assertNull($provider->wonDealsForEmployee(
            7,
            'RUB',
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        ));
    }

    public function testConvertsWonDealAtClosedAtDateAndTargetCurrency(): void
    {
        $closedAt = new DateTimeImmutable('2026-09-10 14:00:00');
        $deal = $this->deal(42, 10000, 'USD', $closedAt);

        $deals = $this->createMock(DealRepositoryInterface::class);
        $deals->expects($this->once())
            ->method('findWonForResponsibleInPeriod')
            ->with(
                7,
                new DateTimeImmutable('2026-09-01 00:00:00'),
                new DateTimeImmutable('2026-09-30 23:59:59'),
            )
            ->willReturn([$deal]);

        $currency = $this->createMock(CurrencyServiceInterface::class);
        $currency->expects($this->once())
            ->method('convert')
            ->with(10000, 'USD', 'RUB', $closedAt)
            ->willReturn(900000);

        $moduleState = $this->createMock(ModuleStateInterface::class);
        $moduleState->method('isEnabled')->with('deal')->willReturn(true);

        $provider = new DealPayrollKpiProvider($deals, $currency, $moduleState);
        $result = $provider->wonDealsForEmployee(
            7,
            'RUB',
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        self::assertNotNull($result);
        self::assertCount(1, $result->deals);
        self::assertSame(900000, $result->deals[0]->convertedAmountKopecks);
        self::assertSame(10000, $result->deals[0]->amountKopecks);
        self::assertSame('USD', $result->deals[0]->currency);
        self::assertSame([], $result->warnings);
    }

    public function testSameCurrencySkipsConversion(): void
    {
        $deal = $this->deal(43, 50000, 'RUB', new DateTimeImmutable('2026-09-10'));

        $deals = $this->createMock(DealRepositoryInterface::class);
        $deals->method('findWonForResponsibleInPeriod')->willReturn([$deal]);

        $currency = $this->createMock(CurrencyServiceInterface::class);
        $currency->expects($this->never())->method('convert');

        $moduleState = $this->createMock(ModuleStateInterface::class);
        $moduleState->method('isEnabled')->with('deal')->willReturn(true);

        $result = (new DealPayrollKpiProvider($deals, $currency, $moduleState))->wonDealsForEmployee(
            7,
            'RUB',
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        self::assertNotNull($result);
        self::assertSame(50000, $result->deals[0]->convertedAmountKopecks);
    }

    public function testMissingRateProducesWarningAndNullConvertedAmount(): void
    {
        $closedAt = new DateTimeImmutable('2026-09-10');
        $deal = $this->deal(44, 10000, 'USD', $closedAt);

        $deals = $this->createMock(DealRepositoryInterface::class);
        $deals->method('findWonForResponsibleInPeriod')->willReturn([$deal]);

        $currency = $this->createMock(CurrencyServiceInterface::class);
        $currency->method('convert')
            ->willThrowException(CurrencyRateNotAvailableException::forPair('USD', 'RUB', '2026-09-10'));

        $moduleState = $this->createMock(ModuleStateInterface::class);
        $moduleState->method('isEnabled')->with('deal')->willReturn(true);

        $result = (new DealPayrollKpiProvider($deals, $currency, $moduleState))->wonDealsForEmployee(
            7,
            'RUB',
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        self::assertNotNull($result);
        self::assertNull($result->deals[0]->convertedAmountKopecks);
        self::assertSame(['deal_kpi_missing_currency_rate:44:USD'], $result->warnings);
    }

    private function deal(int $id, int $amount, string $currency, DateTimeImmutable $closedAt): Deal
    {
        $deal = new Deal(
            title: 'Сделка ' . $id,
            pipelineId: 1,
            stageId: 1,
            amount: $amount,
            currency: $currency,
            responsibleId: 7,
        );
        (new ReflectionProperty(Deal::class, 'id'))->setValue($deal, $id);
        (new ReflectionProperty(Deal::class, 'status'))->setValue($deal, DealStatus::Won->value);
        (new ReflectionProperty(Deal::class, 'closedAt'))->setValue($deal, $closedAt);

        return $deal;
    }
}
