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

use App\Module\Salebot\Application\Service\SalebotClientService;
use App\Module\Salebot\Application\Service\SalebotCounterpartyMetrics;
use App\Module\Salebot\Application\Service\SalebotCrmAutomationMetricsProvider;
use App\Module\Salebot\Application\Service\SalebotMessageService;
use App\Module\Salebot\Application\Service\SalebotSettingsService;
use App\Module\Salebot\Application\Service\SalebotStageMappingService;
use App\Module\Salebot\Application\Service\SalebotWebhookService;
use App\Module\Salebot\Domain\Repository\SalebotClientRepositoryInterface;
use App\Module\Salebot\Domain\Repository\SalebotEventRepositoryInterface;
use App\Module\Salebot\Domain\Repository\SalebotMessageRepositoryInterface;
use App\Module\Salebot\Domain\Repository\SalebotStageMappingRepositoryInterface;
use App\Module\Salebot\Domain\Service\SalebotClientInterface;
use App\Module\Salebot\Domain\Service\SalebotClientServiceInterface;
use App\Module\Salebot\Domain\Service\SalebotCounterpartyMetricsInterface;
use App\Module\Salebot\Domain\Service\SalebotMessageServiceInterface;
use App\Module\Salebot\Domain\Service\SalebotSettingsServiceInterface;
use App\Module\Salebot\Domain\Service\SalebotStageMappingServiceInterface;
use App\Module\Salebot\Domain\Service\SalebotWebhookServiceInterface;
use App\Module\Salebot\Infrastructure\Client\SalebotApiClient;
use App\Module\Salebot\Infrastructure\Repository\CycleSalebotClientRepository;
use App\Module\Salebot\Infrastructure\Repository\CycleSalebotEventRepository;
use App\Module\Salebot\Infrastructure\Repository\CycleSalebotMessageRepository;
use App\Module\Salebot\Infrastructure\Repository\CycleSalebotStageMappingRepository;

return [
    // Модуль Salebot: двусторонняя интеграция с чат-ботом.
    SalebotClientRepositoryInterface::class => CycleSalebotClientRepository::class,
    SalebotMessageRepositoryInterface::class => CycleSalebotMessageRepository::class,
    SalebotEventRepositoryInterface::class => CycleSalebotEventRepository::class,
    SalebotStageMappingRepositoryInterface::class => CycleSalebotStageMappingRepository::class,
    SalebotSettingsServiceInterface::class => SalebotSettingsService::class,
    SalebotClientInterface::class => SalebotApiClient::class,
    SalebotClientServiceInterface::class => SalebotClientService::class,
    SalebotMessageServiceInterface::class => SalebotMessageService::class,
    SalebotStageMappingServiceInterface::class => SalebotStageMappingService::class,
    SalebotWebhookServiceInterface::class => SalebotWebhookService::class,
    SalebotCounterpartyMetricsInterface::class => SalebotCounterpartyMetrics::class,
    SalebotCrmAutomationMetricsProvider::class => [
        'class' => SalebotCrmAutomationMetricsProvider::class,
        'tags' => ['crm-automation-metrics'],
    ],
];
