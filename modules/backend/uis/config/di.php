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
use App\Module\Uis\Application\Service\UisCallMetrics;
use App\Module\Uis\Application\Service\UisCallService;
use App\Module\Uis\Application\Service\UisCallServiceInterface;
use App\Module\Uis\Application\Service\UisClientInterface;
use App\Module\Uis\Application\Service\UisCrmAutomationMetricsProvider;
use App\Module\Uis\Application\Service\UisSettingsService;
use App\Module\Uis\Application\Service\UisSettingsServiceInterface;
use App\Module\Uis\Domain\Repository\UisCallLogRepositoryInterface;
use App\Module\Uis\Domain\Repository\UisSettingsRepositoryInterface;
use App\Module\Uis\Domain\Service\UisCallMetricsInterface;
use App\Module\Uis\Infrastructure\Client\UisCallApiClient;
use App\Module\Uis\Infrastructure\Repository\CycleUisCallLogRepository;
use App\Module\Uis\Infrastructure\Repository\CycleUisSettingsRepository;
use App\Shared\Infrastructure\Http\CurlHttpClient;
use App\Tests\Support\Helper\UisClientStub;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\RequestFactoryInterface;

return [
    // Модуль UIS: виртуальная АТС.
    UisCallLogRepositoryInterface::class => CycleUisCallLogRepository::class,
    UisSettingsRepositoryInterface::class => CycleUisSettingsRepository::class,
    UisSettingsServiceInterface::class => UisSettingsService::class,
    UisClientInterface::class => static function (ContainerInterface $container): UisClientInterface {
        if (Environment::isTest()) {
            /** @var UisClientInterface $stub */
            $stub = $container->get(UisClientStub::class);

            return $stub;
        }

        /** @var RequestFactoryInterface $requestFactory */
        $requestFactory = $container->get(RequestFactoryInterface::class);
        /** @var UisSettingsServiceInterface $settings */
        $settings = $container->get(UisSettingsServiceInterface::class);

        return new UisCallApiClient(
            new CurlHttpClient(timeout: 10),
            $requestFactory,
            $settings,
        );
    },
    UisCallServiceInterface::class => UisCallService::class,
    UisCallMetricsInterface::class => UisCallMetrics::class,
    UisCrmAutomationMetricsProvider::class => [
        'class' => UisCrmAutomationMetricsProvider::class,
        'tags' => ['crm-automation-metrics'],
    ],
];
