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

use App\Module\Crm\Application\Service\CrmEventProcessor;
use App\Module\Crm\Application\Service\CrmProviderRegistry;
use App\Module\Crm\Application\Service\CrmSettingsService;
use App\Module\Crm\Domain\Repository\AmoEntityMappingRepositoryInterface;
use App\Module\Crm\Domain\Repository\CrmEventRepositoryInterface;
use App\Module\Crm\Domain\Repository\CrmUserMappingRepositoryInterface;
use App\Module\Crm\Domain\Service\CrmEventProcessorInterface;
use App\Module\Crm\Domain\Service\CrmSettingsServiceInterface;
use App\Module\Crm\Infrastructure\Repository\CycleAmoEntityMappingRepository;
use App\Module\Crm\Infrastructure\Repository\CycleCrmEventRepository;
use App\Module\Crm\Infrastructure\Repository\CycleCrmUserMappingRepository;
use Yiisoft\Di\Reference\TagReference;

return [
    // Модуль Crm: интеграция со сделками amoCRM/Битрикс24 (этап P2).
    CrmEventRepositoryInterface::class => CycleCrmEventRepository::class,
    CrmSettingsServiceInterface::class => CrmSettingsService::class,
    CrmEventProcessorInterface::class => CrmEventProcessor::class,
    // Контракты и хранилища, нужные Imbox и ядру CRM.
    AmoEntityMappingRepositoryInterface::class => CycleAmoEntityMappingRepository::class,
    CrmUserMappingRepositoryInterface::class => CycleCrmUserMappingRepository::class,
    CrmProviderRegistry::class => [
        '__construct()' => [TagReference::to('crm-provider')],
    ],
];
