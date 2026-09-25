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
use App\Module\Audit\Application\Service\AuditService;
use App\Module\Audit\Domain\Repository\AuditRepositoryInterface;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Audit\Infrastructure\Repository\CycleAuditRepository;
use App\Module\Auth\Application\Service\AuthService;
use App\Module\Auth\Application\Service\UserManagementService;
use App\Module\Auth\Domain\Repository\ApiTokenRepositoryInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Auth\Domain\Service\AuthServiceInterface;
use App\Module\Auth\Domain\Service\UserManagementServiceInterface;
use App\Module\Auth\Infrastructure\Repository\CycleApiTokenRepository;
use App\Module\Auth\Infrastructure\Repository\CycleUserRepository;
use App\Module\Budget\Application\Service\BudgetService;
use App\Module\Budget\Domain\Repository\BudgetPlanRepositoryInterface;
use App\Module\Budget\Domain\Repository\BudgetRepositoryInterface;
use App\Module\Budget\Domain\Service\BudgetServiceInterface;
use App\Module\Budget\Infrastructure\Repository\CycleBudgetPlanRepository;
use App\Module\Budget\Infrastructure\Repository\CycleBudgetRepository;
use App\Module\Category\Application\Service\CategoryService;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Category\Domain\Service\CategoryServiceInterface;
use App\Module\Category\Infrastructure\Repository\CycleCategoryRepository;
use App\Module\Export\Application\Service\ExportService;
use App\Module\Currency\Application\Service\CurrencyService;
use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Currency\Infrastructure\Cbr\CbrHttpRatesClient;
use App\Module\Currency\Infrastructure\Cbr\CbrRatesClientInterface;
use App\Module\Currency\Infrastructure\Repository\CycleCurrencyRateRepository;
use App\Module\Export\Domain\Service\ExportServiceInterface;
use App\Module\Health\Application\Service\HealthService;
use App\Module\Health\Domain\Service\HealthServiceInterface;
use App\Module\Pdf\Application\Service\DompdfPdfGenerator;
use App\Module\Pdf\Domain\Service\PdfGeneratorInterface;
use App\Module\PaymentSchedule\Application\Service\ScheduledPaymentService;
use App\Module\PaymentSchedule\Domain\Repository\ScheduledPaymentRepositoryInterface;
use App\Module\PaymentSchedule\Domain\Service\ScheduledPaymentServiceInterface;
use App\Module\PaymentSchedule\Infrastructure\Repository\CycleScheduledPaymentRepository;
use App\Module\Recurring\Application\Service\RecurringService;
use App\Module\Recurring\Domain\Repository\RecurringRuleRepositoryInterface;
use App\Module\Recurring\Domain\Service\RecurringServiceInterface;
use App\Module\Recurring\Infrastructure\Repository\CycleRecurringRuleRepository;
use App\Module\Rbac\Application\Service\RbacService;
use App\Module\Rbac\Domain\Repository\RoleObjectScopeRepositoryInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Module\Rbac\Infrastructure\Repository\CycleRoleObjectScopeRepository;
use App\Module\Report\Application\Service\ReportService;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use App\Module\Counterparty\Application\Service\CounterpartyService;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\Counterparty\Infrastructure\Repository\CycleCounterpartyRepository;
use App\Module\Contract\Application\Service\ContractService;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Invoice\Application\Service\InvoiceService;
use App\Module\Invoice\Domain\Repository\InvoicePaymentRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\Invoice\Infrastructure\Repository\CycleInvoicePaymentRepository;
use App\Module\Invoice\Infrastructure\Repository\CycleInvoiceRepository;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Contract\Infrastructure\Repository\CycleContractRepository;
use App\Module\Attachment\Application\Service\AttachmentService;
use App\Module\Attachment\Application\Service\RepositoryAttachmentTargetResolver;
use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use App\Module\Attachment\Domain\Service\AttachmentServiceInterface;
use App\Module\Attachment\Domain\Service\AttachmentTargetResolverInterface;
use App\Module\Attachment\Domain\Service\StorageInterface;
use App\Module\Attachment\Infrastructure\Repository\CycleAttachmentRepository;
use App\Module\Attachment\Infrastructure\Storage\LocalStorage;
use App\Module\Bank\Application\Service\BankConnectionService;
use App\Module\Bank\Application\Service\BankCorrespondentSyncService;
use App\Module\Bank\Application\Service\BankCredentialService;
use App\Module\Bank\Application\Service\BankProviderRegistry;
use App\Module\Bank\Application\Service\BankStatementSyncService;
use App\Module\Bank\Domain\Repository\BankConnectionRepositoryInterface;
use App\Module\Bank\Domain\Repository\BankStatementImportRepositoryInterface;
use App\Module\Bank\Domain\Repository\BankSyncLogRepositoryInterface;
use App\Module\Bank\Domain\Service\BankConnectionServiceInterface;
use App\Module\Bank\Domain\Service\BankCorrespondentSyncServiceInterface;
use App\Module\Bank\Domain\Service\BankStatementSyncServiceInterface;
use App\Module\Bank\Infrastructure\Provider\SberBankProvider;
use App\Module\Bank\Infrastructure\Repository\CycleBankConnectionRepository;
use App\Module\Bank\Infrastructure\Repository\CycleBankStatementImportRepository;
use App\Module\Bank\Infrastructure\Repository\CycleBankSyncLogRepository;
use App\Tests\Support\Helper\BankStub;
use App\Tests\Support\Helper\CbrRatesStub;
use App\Module\Settings\Application\Service\SettingsService;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Settings\Infrastructure\Repository\CycleSettingRepository;
use App\Module\Transaction\Application\Service\TransactionService;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Transaction\Infrastructure\Repository\CycleTransactionRepository;
use App\Module\Vat\Application\Service\VatInvoiceService;
use App\Module\Vat\Application\Service\VatService;
use App\Module\Vat\Domain\Repository\VatInvoiceRepositoryInterface;
use App\Module\Vat\Domain\Service\VatInvoiceServiceInterface;
use App\Module\Vat\Domain\Service\VatServiceInterface;
use App\Module\Vat\Infrastructure\Repository\CycleVatInvoiceRepository;
use App\Module\Wallet\Application\Service\WalletService;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Module\Wallet\Domain\Service\WalletServiceInterface;
use App\Module\Wallet\Infrastructure\Repository\CycleWalletRepository;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use App\Shared\Infrastructure\Http\CurlHttpClient;
use Psr\Container\ContainerInterface;
use Psr\Http\Client\ClientInterface;
use Yiisoft\View\View;

/** @var array $params */

return [
    CurrentUserIdHolder::class => CurrentUserIdHolder::class,
    AuditRepositoryInterface::class => CycleAuditRepository::class,
    AuditServiceInterface::class => AuditService::class,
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
    BankConnectionRepositoryInterface::class => CycleBankConnectionRepository::class,
    BankStatementImportRepositoryInterface::class => CycleBankStatementImportRepository::class,
    BankSyncLogRepositoryInterface::class => CycleBankSyncLogRepository::class,
    BankConnectionServiceInterface::class => BankConnectionService::class,
    BankStatementSyncServiceInterface::class => BankStatementSyncService::class,
    BankCorrespondentSyncServiceInterface::class => BankCorrespondentSyncService::class,
    CounterpartyRepositoryInterface::class => CycleCounterpartyRepository::class,
    CounterpartyServiceInterface::class => CounterpartyService::class,
    ContractRepositoryInterface::class => CycleContractRepository::class,
    ContractServiceInterface::class => ContractService::class,
    InvoiceRepositoryInterface::class => CycleInvoiceRepository::class,
    InvoicePaymentRepositoryInterface::class => CycleInvoicePaymentRepository::class,
    InvoiceServiceInterface::class => InvoiceService::class,
    ScheduledPaymentRepositoryInterface::class => CycleScheduledPaymentRepository::class,
    ScheduledPaymentServiceInterface::class => ScheduledPaymentService::class,
    RecurringRuleRepositoryInterface::class => CycleRecurringRuleRepository::class,
    RecurringServiceInterface::class => RecurringService::class,
    PdfGeneratorInterface::class => static function (): PdfGeneratorInterface {
        $resources = dirname(__DIR__, 3) . '/resources';

        return new DompdfPdfGenerator(new View($resources), $resources);
    },
    AttachmentRepositoryInterface::class => CycleAttachmentRepository::class,
    AttachmentServiceInterface::class => AttachmentService::class,
    AttachmentTargetResolverInterface::class => RepositoryAttachmentTargetResolver::class,
    StorageInterface::class => static function (): StorageInterface {
        $path = getenv('ATTACHMENT_STORAGE_PATH');

        return new LocalStorage($path === false || trim($path) === '' ? '/data/attachments' : $path);
    },
    BudgetPlanRepositoryInterface::class => CycleBudgetPlanRepository::class,
    CurrencyRateRepositoryInterface::class => CycleCurrencyRateRepository::class,
    CurrencyServiceInterface::class => CurrencyService::class,
    VatServiceInterface::class => VatService::class,
    VatInvoiceRepositoryInterface::class => CycleVatInvoiceRepository::class,
    VatInvoiceServiceInterface::class => VatInvoiceService::class,
    CbrRatesClientInterface::class => static function (ContainerInterface $container): CbrRatesClientInterface {
        if (Environment::isTest()) {
            /** @var CbrRatesClientInterface $stub */
            $stub = $container->get(CbrRatesStub::class);
            return $stub;
        }

        return $container->get(CbrHttpRatesClient::class);
    },
    HealthServiceInterface::class => static function (
        \Cycle\Database\DatabaseProviderInterface $provider,
    ): HealthService {
        return new HealthService(
            $provider->database('default'),
            'migration',
            dirname(__DIR__, 3) . '/migrations',
        );
    },
    ClientInterface::class => CurlHttpClient::class,
    BankCredentialService::class => static function (): BankCredentialService {
        $masterKey = getenv('BANK_CREDENTIALS_MASTER_KEY');
        if ($masterKey === false || trim($masterKey) === '') {
            $masterKey = Environment::isTest() ? 'kZLc9uXZzvIfFQlgcIdezWDYZgcco1L9a0JDPR+LNqU=' : '';
        }

        return new BankCredentialService($masterKey !== '' ? (string) $masterKey : null);
    },
    BankProviderRegistry::class => static function (ContainerInterface $container): BankProviderRegistry {
        $providers = [];
        if (Environment::isTest()) {
            /** @var \App\Module\Bank\Domain\Service\BankProviderInterface $stub */
            $stub = $container->get(BankStub::class);
            $providers[] = $stub;
        } else {
            /** @var \App\Module\Bank\Domain\Service\BankProviderInterface $provider */
            $provider = $container->get(SberBankProvider::class);
            $providers[] = $provider;
        }

        return new BankProviderRegistry(...$providers);
    },
];