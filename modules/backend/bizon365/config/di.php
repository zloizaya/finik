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

use App\Environment;
use App\Module\Bizon365\Application\Service\Bizon365CrmAutomationMetricsProvider;
use App\Module\Bizon365\Application\Service\Bizon365Metrics;
use App\Module\Bizon365\Application\Service\Bizon365SettingsService;
use App\Module\Bizon365\Application\Service\Bizon365SyncService;
use App\Module\Bizon365\Domain\Repository\Bizon365OrderRepositoryInterface;
use App\Module\Bizon365\Domain\Repository\Bizon365SettingsRepositoryInterface;
use App\Module\Bizon365\Domain\Repository\Bizon365ViewerRepositoryInterface;
use App\Module\Bizon365\Domain\Repository\Bizon365WebinarRepositoryInterface;
use App\Module\Bizon365\Domain\Service\Bizon365ClientInterface;
use App\Module\Bizon365\Domain\Service\Bizon365CounterpartyMetricsInterface;
use App\Module\Bizon365\Domain\Service\Bizon365DealMetricsInterface;
use App\Module\Bizon365\Domain\Service\Bizon365SettingsServiceInterface;
use App\Module\Bizon365\Domain\Service\Bizon365SyncServiceInterface;
use App\Module\Bizon365\Infrastructure\Client\Bizon365ApiClient;
use App\Module\Bizon365\Infrastructure\Repository\CycleBizon365OrderRepository;
use App\Module\Bizon365\Infrastructure\Repository\CycleBizon365SettingsRepository;
use App\Module\Bizon365\Infrastructure\Repository\CycleBizon365ViewerRepository;
use App\Module\Bizon365\Infrastructure\Repository\CycleBizon365WebinarRepository;
use App\Tests\Support\Helper\Bizon365Stub;
use Psr\Container\ContainerInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

return [
    // Модуль Bizon365: синхронизация вебинаров, зрителей и заказов.
    Bizon365SettingsRepositoryInterface::class => CycleBizon365SettingsRepository::class,
    Bizon365WebinarRepositoryInterface::class => CycleBizon365WebinarRepository::class,
    Bizon365ViewerRepositoryInterface::class => CycleBizon365ViewerRepository::class,
    Bizon365OrderRepositoryInterface::class => CycleBizon365OrderRepository::class,
    Bizon365SettingsServiceInterface::class => Bizon365SettingsService::class,
    Bizon365ClientInterface::class => static function (ContainerInterface $container): Bizon365ClientInterface {
        if (Environment::isTest()) {
            /** @var Bizon365ClientInterface $stub */
            $stub = $container->get(Bizon365Stub::class);

            return $stub;
        }

        return new Bizon365ApiClient(
            $container->get(ClientInterface::class),
            $container->get(RequestFactoryInterface::class),
            $container->get(Bizon365SettingsServiceInterface::class),
        );
    },
    Bizon365SyncServiceInterface::class => Bizon365SyncService::class,
    Bizon365CounterpartyMetricsInterface::class => Bizon365Metrics::class,
    Bizon365DealMetricsInterface::class => Bizon365Metrics::class,
    Bizon365CrmAutomationMetricsProvider::class => [
        'class' => Bizon365CrmAutomationMetricsProvider::class,
        'tags' => ['crm-automation-metrics'],
    ],
];
