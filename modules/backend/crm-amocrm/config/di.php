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
use App\Module\Crm\Application\Service\AmoConnectionService;
use App\Module\Crm\Application\Service\AmoExtractService;
use App\Module\Crm\Application\Service\AmoImportRunner;
use App\Module\Crm\Application\Service\AmoLoadService;
use App\Module\Crm\Application\Service\CrmUserMappingService;
use App\Module\Crm\Domain\Repository\AmoCallRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoCatalogElementRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoCredentialRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoCustomerCatalogRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoEntityProductRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoEventRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoImportRunRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoPipelineMappingRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoRawEntityRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoUnsortedRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoAccountGatewayInterface;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Crm\Domain\Service\AmoRawStorageInterface;
use App\Module\Crm\Domain\Service\CrmUserMappingServiceInterface;
use App\Module\Crm\Infrastructure\Amo\AmoSdkAccountGateway;
use App\Module\Crm\Infrastructure\Amo\AmoSdkReadApiFactory;
use App\Module\Crm\Infrastructure\Amo\LocalAmoRawStorage;
use App\Module\Crm\Infrastructure\Provider\AmoCrmProvider;
use App\Module\Crm\Infrastructure\Repository\CycleAmoCallRepository;
use App\Module\Crm\Infrastructure\Repository\CycleAmoCatalogElementRepository;
use App\Module\Crm\Infrastructure\Repository\CycleAmoCredentialRepository;
use App\Module\Crm\Infrastructure\Repository\CycleAmoCustomerCatalogRepository;
use App\Module\Crm\Infrastructure\Repository\CycleAmoEntityProductRepository;
use App\Module\Crm\Infrastructure\Repository\CycleAmoEventRepository;
use App\Module\Crm\Infrastructure\Repository\CycleAmoImportRunRepository;
use App\Module\Crm\Infrastructure\Repository\CycleAmoPipelineMappingRepository;
use App\Module\Crm\Infrastructure\Repository\CycleAmoRawEntityRepository;
use App\Module\Crm\Infrastructure\Repository\CycleAmoUnsortedRepository;
use App\Shared\Amo\Domain\Service\AmoReadApiFactoryInterface;
use App\Tests\Support\Helper\ImboxAmoConnectionStub;
use Psr\Container\ContainerInterface;

return [
    // Одноразовая миграция из amoCRM: подключение по долгоживущему токену.
    AmoCredentialRepositoryInterface::class => CycleAmoCredentialRepository::class,
    AmoImportRunRepositoryInterface::class => CycleAmoImportRunRepository::class,
    AmoCallRepositoryInterface::class => CycleAmoCallRepository::class,
    AmoEntityProductRepositoryInterface::class => CycleAmoEntityProductRepository::class,
    AmoEventRepositoryInterface::class => CycleAmoEventRepository::class,
    AmoPipelineMappingRepositoryInterface::class => CycleAmoPipelineMappingRepository::class,
    AmoRawEntityRepositoryInterface::class => CycleAmoRawEntityRepository::class,
    AmoUnsortedRepositoryInterface::class => CycleAmoUnsortedRepository::class,
    AmoCustomerCatalogRepositoryInterface::class => CycleAmoCustomerCatalogRepository::class,
    AmoCatalogElementRepositoryInterface::class => CycleAmoCatalogElementRepository::class,
    CrmUserMappingServiceInterface::class => CrmUserMappingService::class,
    AmoAccountGatewayInterface::class => AmoSdkAccountGateway::class,
    AmoConnectionServiceInterface::class => static function (ContainerInterface $container): AmoConnectionServiceInterface {
        /** @var AmoConnectionServiceInterface $service */
        $service = $container->get(AmoConnectionService::class);
        if (Environment::isTest()) {
            return new ImboxAmoConnectionStub($service);
        }

        return $service;
    },
    AmoReadApiFactoryInterface::class => AmoSdkReadApiFactory::class,
    AmoExtractService::class => AmoExtractService::class,
    AmoImportRunner::class => AmoImportRunner::class,
    AmoLoadService::class => AmoLoadService::class,
    AmoRawStorageInterface::class => static function (): AmoRawStorageInterface {
        $path = getenv('AMOCRM_RAW_STORAGE_PATH');
        $default = '/app/runtime/amocrm-raw';

        return new LocalAmoRawStorage($path === false || trim($path) === '' ? $default : $path);
    },
    AmoCrmProvider::class => [
        'class' => AmoCrmProvider::class,
        'tags' => ['crm-provider'],
    ],
];
