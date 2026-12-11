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

namespace App\Tests\Unit\CrmAutomation;

use App\Module\CrmAutomation\Application\Service\CrmAutomationMetricsRegistry;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationMetricsProviderInterface;
use Codeception\Test\Unit;

final class CrmAutomationMetricsRegistryTest extends Unit
{
    public function testReturnsEmptySnapshotWithoutProviders(): void
    {
        $registry = new CrmAutomationMetricsRegistry();

        self::assertSame([], $registry->dealMetrics(10));
        self::assertSame([], $registry->counterpartyMetrics(20));
    }

    public function testMergesAllProvidersForDealAndCounterparty(): void
    {
        $first = new class implements CrmAutomationMetricsProviderInterface {
            public function dealMetrics(int $dealId): array
            {
                return ['first.deal' => $dealId];
            }

            public function counterpartyMetrics(int $counterpartyId): array
            {
                return ['first.counterparty' => $counterpartyId];
            }
        };
        $second = new class implements CrmAutomationMetricsProviderInterface {
            public function dealMetrics(int $dealId): array
            {
                return ['second.deal' => $dealId * 2];
            }

            public function counterpartyMetrics(int $counterpartyId): array
            {
                return ['second.counterparty' => $counterpartyId * 2];
            }
        };

        $registry = new CrmAutomationMetricsRegistry([$first, $second]);

        self::assertSame(
            ['first.deal' => 10, 'second.deal' => 20],
            $registry->dealMetrics(10),
        );
        self::assertSame(
            ['first.counterparty' => 20, 'second.counterparty' => 40],
            $registry->counterpartyMetrics(20),
        );
    }

    public function testLaterProviderOverridesDuplicateKey(): void
    {
        $first = new class implements CrmAutomationMetricsProviderInterface {
            public function dealMetrics(int $dealId): array
            {
                return ['same.key' => 'first'];
            }

            public function counterpartyMetrics(int $counterpartyId): array
            {
                return ['same.key' => 'first'];
            }
        };
        $second = new class implements CrmAutomationMetricsProviderInterface {
            public function dealMetrics(int $dealId): array
            {
                return ['same.key' => 'second'];
            }

            public function counterpartyMetrics(int $counterpartyId): array
            {
                return ['same.key' => 'second'];
            }
        };

        $registry = new CrmAutomationMetricsRegistry([$first, $second]);

        self::assertSame(['same.key' => 'second'], $registry->dealMetrics(1));
        self::assertSame(['same.key' => 'second'], $registry->counterpartyMetrics(1));
    }
}
