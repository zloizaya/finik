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

use App\Module\Bizon365\Application\Service\Bizon365CrmAutomationMetricsProvider;
use App\Module\Bizon365\Domain\Service\Bizon365CounterpartyMetricsInterface;
use App\Module\Bizon365\Domain\Service\Bizon365DealMetricsInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationMetricsProviderInterface;
use App\Module\Salebot\Application\Service\SalebotCrmAutomationMetricsProvider;
use App\Module\Salebot\Domain\Service\SalebotCounterpartyMetricsInterface;
use App\Module\Uis\Application\Service\UisCrmAutomationMetricsProvider;
use App\Module\Uis\Domain\Service\UisCallMetricsInterface;
use Codeception\Test\Unit;

final class IntegrationMetricsProvidersTest extends Unit
{
    public function testSalebotProvidesOnlyCounterpartyMetrics(): void
    {
        $provider = new SalebotCrmAutomationMetricsProvider(
            new class implements SalebotCounterpartyMetricsInterface {
                public function forCounterparty(int $counterpartyId): array
                {
                    return [
                        'lastMessageAt' => '2026-12-10 10:00:00',
                        'messagesCount' => 7,
                        'currentFunnelStage' => 'Переговоры',
                    ];
                }
            },
        );

        self::assertInstanceOf(CrmAutomationMetricsProviderInterface::class, $provider);
        self::assertSame([], $provider->dealMetrics(15));
        self::assertSame(
            [
                'salebot.last_message_at' => '2026-12-10 10:00:00',
                'salebot.messages_count' => 7,
                'salebot.current_funnel_stage' => 'Переговоры',
            ],
            $provider->counterpartyMetrics(15),
        );
    }

    public function testBizon365ProvidesDealAndCounterpartyMetrics(): void
    {
        $provider = new Bizon365CrmAutomationMetricsProvider(
            new class implements Bizon365CounterpartyMetricsInterface {
                public function forCounterparty(int $counterpartyId): array
                {
                    return [
                        'lastWebinarAt' => '2026-11-01 18:00:00',
                        'webinarsAttendedCount' => 3,
                    ];
                }
            },
            new class implements Bizon365DealMetricsInterface {
                public function forDeal(int $dealId): array
                {
                    return ['relatedOrdersTotal' => 2];
                }
            },
        );

        self::assertSame(
            ['bizon365.related_orders_total' => 2],
            $provider->dealMetrics(10),
        );
        self::assertSame(
            [
                'bizon365.last_webinar_at' => '2026-11-01 18:00:00',
                'bizon365.webinars_attended_count' => 3,
            ],
            $provider->counterpartyMetrics(20),
        );
    }

    public function testUisProvidesDealAndCounterpartyMetrics(): void
    {
        $provider = new UisCrmAutomationMetricsProvider(
            new class implements UisCallMetricsInterface {
                public function forCounterparty(int $counterpartyId): array
                {
                    return [
                        'lastCallAt' => '2026-12-09 12:30:00',
                        'lastCallDuration' => 125,
                    ];
                }

                public function forDeal(int $dealId): array
                {
                    return [
                        'lastCallAt' => '2026-12-09 13:00:00',
                        'lastCallDuration' => 60,
                    ];
                }
            },
        );

        self::assertSame(
            [
                'uis.last_call_at' => '2026-12-09 13:00:00',
                'uis.last_call_duration' => 60,
            ],
            $provider->dealMetrics(30),
        );
        self::assertSame(
            [
                'uis.last_call_at' => '2026-12-09 12:30:00',
                'uis.last_call_duration' => 125,
            ],
            $provider->counterpartyMetrics(40),
        );
    }
}
