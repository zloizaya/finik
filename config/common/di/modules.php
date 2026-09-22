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
use App\Module\Auth\Application\Service\AuthService;
use App\Module\Auth\Application\Service\UserManagementService;
use App\Module\Auth\Domain\Repository\ApiTokenRepositoryInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Auth\Domain\Service\AuthServiceInterface;
use App\Module\Auth\Domain\Service\UserManagementServiceInterface;
use App\Module\Auth\Infrastructure\Repository\CycleApiTokenRepository;
use App\Module\Auth\Infrastructure\Repository\CycleUserRepository;
use App\Module\Budget\Application\Service\BudgetService;
use App\Module\Budget\Domain\Repository\BudgetRepositoryInterface;
use App\Module\Budget\Domain\Service\BudgetServiceInterface;
use App\Module\Budget\Infrastructure\Repository\CycleBudgetRepository;
use App\Module\Category\Application\Service\CategoryService;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Category\Domain\Service\CategoryServiceInterface;
use App\Module\Category\Infrastructure\Repository\CycleCategoryRepository;
use App\Module\Export\Application\Service\ExportService;
use App\Module\Export\Domain\Service\ExportServiceInterface;
use App\Module\Rbac\Application\Service\RbacService;
use App\Module\Rbac\Domain\Repository\RoleObjectScopeRepositoryInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Module\Rbac\Infrastructure\Repository\CycleRoleObjectScopeRepository;
use App\Module\Report\Application\Service\ReportService;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use App\Module\Counterparty\Application\Service\CounterpartyMappingService;
use App\Module\Counterparty\Application\Service\CounterpartyService;
use App\Module\Counterparty\Application\Service\CounterpartySyncService;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyFetcherInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\Counterparty\Domain\Service\CounterpartySyncServiceInterface;
use App\Module\Counterparty\Infrastructure\Repository\CycleCounterpartyRepository;
use App\Module\SberStatement\Application\Service\SberStatementAccountService;
use App\Module\SberStatement\Application\Service\SberStatementMappingService;
use App\Module\SberStatement\Application\Service\SberStatementSyncService;
use App\Module\SberStatement\Domain\Repository\SberAccountRepositoryInterface;
use App\Module\SberStatement\Domain\Repository\SberStatementImportRepositoryInterface;
use App\Module\SberStatement\Domain\Repository\SberSyncLogRepositoryInterface;
use App\Module\SberStatement\Domain\Service\SberAccessTokenProviderInterface;
use App\Module\SberStatement\Domain\Service\SberStatementAccountServiceInterface;
use App\Module\SberStatement\Domain\Service\SberStatementFetcherInterface;
use App\Module\SberStatement\Domain\Service\SberStatementSyncServiceInterface;
use App\Module\SberStatement\Infrastructure\Repository\CycleSberAccountRepository;
use App\Module\SberStatement\Infrastructure\Repository\CycleSberStatementImportRepository;
use App\Module\SberStatement\Infrastructure\Repository\CycleSberSyncLogRepository;
use App\Module\Settings\Application\Service\SettingsService;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Settings\Infrastructure\Repository\CycleSettingRepository;
use App\Module\Transaction\Application\Service\TransactionService;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Transaction\Infrastructure\Repository\CycleTransactionRepository;
use App\Module\Wallet\Application\Service\WalletService;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Module\Wallet\Domain\Service\WalletServiceInterface;
use App\Module\Wallet\Infrastructure\Repository\CycleWalletRepository;
use App\Shared\Infrastructure\Http\SberApiClient;
use App\Tests\Support\Helper\SberStub;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** @var array $params */

return [
    WalletRepositoryInterface::class => CycleWalletRepository::class,
    WalletServiceInterface::class => WalletService::class,
    CategoryRepositoryInterface::class => CycleCategoryRepository::class,
    CategoryServiceInterface::class => CategoryService::class,
    TransactionRepositoryInterface::class => CycleTransactionRepository::class,
    TransactionServiceInterface::class => TransactionService::class,
    BudgetRepositoryInterface::class => CycleBudgetRepository::class,
    BudgetServiceInterface::class => BudgetService::class,
    ReportServiceInterface::class => ReportService::class,
    ExportServiceInterface::class => ExportService::class,
    SettingRepositoryInterface::class => CycleSettingRepository::class,
    SettingsServiceInterface::class => SettingsService::class,
    RbacServiceInterface::class => RbacService::class,
    RoleObjectScopeRepositoryInterface::class => CycleRoleObjectScopeRepository::class,
    UserRepositoryInterface::class => CycleUserRepository::class,
    ApiTokenRepositoryInterface::class => CycleApiTokenRepository::class,
    AuthServiceInterface::class => AuthService::class,
    UserManagementServiceInterface::class => UserManagementService::class,
    SberAccountRepositoryInterface::class => CycleSberAccountRepository::class,
    SberStatementImportRepositoryInterface::class => CycleSberStatementImportRepository::class,
    SberSyncLogRepositoryInterface::class => CycleSberSyncLogRepository::class,
    SberStatementAccountServiceInterface::class => SberStatementAccountService::class,
    SberStatementMappingService::class => SberStatementMappingService::class,
    SberStatementSyncServiceInterface::class => SberStatementSyncService::class,
    CounterpartyRepositoryInterface::class => CycleCounterpartyRepository::class,
    CounterpartyMappingService::class => CounterpartyMappingService::class,
    CounterpartyServiceInterface::class => CounterpartyService::class,
    CounterpartySyncServiceInterface::class => CounterpartySyncService::class,
    SberApiClient::class => static function (
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
    ): SberApiClient {
        return new SberApiClient(
            $requestFactory,
            $streamFactory,
            getenv('SBER_BASE_URL') ?: 'https://fintech.sberbank.ru:9443',
            getenv('SBER_OAUTH_URL') ?: 'https://api.sberbank.ru:8443/prod/tokens/v2/oauth',
            getenv('SBER_CLIENT_ID') ?: '',
            getenv('SBER_CLIENT_SECRET') ?: '',
            getenv('SBER_REFRESH_TOKEN') ?: '',
            getenv('SBER_ACCESS_TOKEN') ?: null,
            getenv('SBER_CERT_PATH') ?: null,
            getenv('SBER_KEY_PATH') ?: null,
            getenv('SBER_CA_PATH') ?: null,
        );
    },
    SberStatementFetcherInterface::class => static function (ContainerInterface $container): SberStatementFetcherInterface {
        if (Environment::isTest()) {
            return new SberStub();
        }
        /** @var SberStatementFetcherInterface $client */
        $client = $container->get(SberApiClient::class);
        return $client;
    },
    CounterpartyFetcherInterface::class => static function (ContainerInterface $container): CounterpartyFetcherInterface {
        if (Environment::isTest()) {
            return new SberStub();
        }
        /** @var CounterpartyFetcherInterface $client */
        $client = $container->get(SberApiClient::class);
        return $client;
    },
    SberAccessTokenProviderInterface::class => static function (ContainerInterface $container): SberAccessTokenProviderInterface {
        if (Environment::isTest()) {
            return new SberStub();
        }
        /** @var SberAccessTokenProviderInterface $client */
        $client = $container->get(SberApiClient::class);
        return $client;
    },
];