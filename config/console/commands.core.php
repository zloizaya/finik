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

use App\Console;
use App\Module\Accounting\Console\AccountingBalanceCheckCommand;
use App\Module\Accounting\Console\AccountingRetryCommand;
use App\Module\Auth\Console\LoginAttemptsPurgeCommand;
use App\Module\Bank\Console\BankConnectionsListCommand;
use App\Module\Bank\Console\BankCorrespondentSyncCommand;
use App\Module\Bank\Console\BankCredentialsGenerateKeyCommand;
use App\Module\Bank\Console\BankStatementSyncCommand;
use App\Module\Bot\Console\BotUpdatesPurgeCommand;
use App\Module\Bot\Console\BotWebhookDeleteCommand;
use App\Module\Bot\Console\BotWebhookSecretCommand;
use App\Module\Bot\Console\BotWebhookSetupCommand;
use App\Module\Crm\Console\AmoExtractCommand;
use App\Module\Crm\Console\AmoLoadCommand;
use App\Module\Crm\Console\ApplyUserMappingsCommand;
use App\Module\Crm\Console\AmoDealItemsImportCommand;
use App\Module\Crm\Console\AmoProductLinksExportCommand;
use App\Module\Crm\Console\AmoVerifyCommand;
use App\Module\Crm\Console\AmoVerifyLinksCommand;
use App\Module\Crm\Console\CrmEventReplayCommand;
use App\Module\Crm\Console\CrmWebhookGenerateCommand;
use App\Module\CrmAutomation\Console\CrmAutomationPurgeCommand;
use App\Module\Salebot\Console\SalebotSyncClientsCommand;
use App\Module\CrmAutomation\Console\CrmAutomationScheduleCommand;
use App\Module\CrmAutomation\Console\CrmAutomationSeedCommand;
use App\Module\CrmAutomation\Console\CrmAutomationSyncCommand;
use App\Module\Deal\Console\DealAutomationScanCommand;
use App\Module\PaymentExecution\Console\BankWebhookSecretCommand;
use App\Module\PaymentExecution\Console\PaymentStatusPollCommand;
use App\Module\Counterparty\Console\CounterpartyClearCommand;
use App\Module\Currency\Console\CurrencyImportCbrCommand;
use App\Module\Currency\Console\CurrencySeedCommand;
use App\Module\Currency\Console\CurrencyRatesClearCommand;
use App\Module\FixedAsset\Console\AssetDepreciateCommand;
use App\Module\FixedAsset\Console\AssetClearCommand;
use App\Module\Inventory\Console\InventoryClearCommand;
use App\Module\Payroll\Console\PayrollClearCommand;
use App\Module\Idempotency\Console\IdempotencyPurgeCommand;
use App\Module\Import\Console\ImportPurgeCommand;
use App\Module\Imbox\Console\ImboxImportChatsCommand;
use App\Module\Job\Console\QueueListenCommand;
use App\Module\Job\Console\QueuePurgeCommand;
use App\Module\Job\Console\QueueRunCommand;
use App\Module\Module\Console\ModuleDisableCommand;
use App\Module\Module\Console\ModuleDoctorCommand;
use App\Module\Module\Console\ModuleEnableCommand;
use App\Module\Module\Console\ModuleListCommand;
use App\Module\Module\Console\ModuleSyncCommand;
use App\Module\Notification\Console\NotificationProcessCommand;
use App\Module\Notification\Console\NotificationScanCommand;
use App\Module\Tax\Console\TaxCalendarGenerateCommand;
use App\Module\Tax\Console\TaxScanCommand;
use App\Module\Task\Console\TaskScanCommand;
use App\Module\Recurring\Console\RecurringListCommand;
use App\Module\Recurring\Console\RecurringRunCommand;
use App\Module\Report\Console\AnomalyScanCommand;
use App\Module\Report\Console\ForecastScanCommand;
use App\Module\Settings\Console\DatabasePurgeCommand;
use App\Module\Vat\Console\VatRetroAnalyzeCommand;

return [
    'hello' => Console\HelloCommand::class,
    'db:seed' => Console\SeedCommand::class,
    'db:seed-perf' => Console\SeedPerfCommand::class,
    'db:purge' => DatabasePurgeCommand::class,
    'admin:sync' => Console\AdminSyncCommand::class,
    'module:list' => ModuleListCommand::class,
    'module:enable' => ModuleEnableCommand::class,
    'module:disable' => ModuleDisableCommand::class,
    'module:sync' => ModuleSyncCommand::class,
    'module:doctor' => ModuleDoctorCommand::class,
    'user:create' => Console\UserCreateCommand::class,
    'user:seed' => Console\UserSeedCommand::class,
    'bank:credentials:generate-key' => BankCredentialsGenerateKeyCommand::class,
    'bank:connections:list' => BankConnectionsListCommand::class,
    'bank:statement:sync' => BankStatementSyncCommand::class,
    'bank:correspondent:sync' => BankCorrespondentSyncCommand::class,
    'counterparty:clear' => CounterpartyClearCommand::class,
    'currency:import-cbr' => CurrencyImportCbrCommand::class,
    'asset:depreciate' => AssetDepreciateCommand::class,
    'asset:clear' => AssetClearCommand::class,
    'payroll:clear' => PayrollClearCommand::class,
    'inventory:clear' => InventoryClearCommand::class,
    'currency:seed' => CurrencySeedCommand::class,
    'currency:rates:clear' => CurrencyRatesClearCommand::class,
    'recurring:run' => RecurringRunCommand::class,
    'recurring:list' => RecurringListCommand::class,
    'forecast:scan' => ForecastScanCommand::class,
    'anomaly:scan' => AnomalyScanCommand::class,
    'vat:retro-analyze' => VatRetroAnalyzeCommand::class,
    'notification:process' => NotificationProcessCommand::class,
    'notification:scan' => NotificationScanCommand::class,
    'tax:calendar:generate' => TaxCalendarGenerateCommand::class,
    'tax:scan' => TaxScanCommand::class,
    'task:scan' => TaskScanCommand::class,
    'queue:listen' => QueueListenCommand::class,
    'queue:run' => QueueRunCommand::class,
    'queue:purge' => QueuePurgeCommand::class,
    'idempotency:purge' => IdempotencyPurgeCommand::class,
    'import:purge' => ImportPurgeCommand::class,
    'login-attempts:purge' => LoginAttemptsPurgeCommand::class,
    // Двойная запись: повтор неудавшихся проводок и проверка баланса.
    'accounting:retry-failed' => AccountingRetryCommand::class,
    'accounting:check-balances' => AccountingBalanceCheckCommand::class,
    // Авто-провал сделок с просроченными счетами (ежедневный cron).
    'deal:automation-scan' => DealAutomationScanCommand::class,
    'bot:webhook:setup' => BotWebhookSetupCommand::class,
    'bot:updates:purge' => BotUpdatesPurgeCommand::class,
    'bot:webhook:delete' => BotWebhookDeleteCommand::class,
    'bot:webhook:secret' => BotWebhookSecretCommand::class,
    'salebot:sync-clients' => SalebotSyncClientsCommand::class,
    // Импорт исторических чатов из CSV-выгрузки amoCRM.
    'imbox:import-chats' => ImboxImportChatsCommand::class,
    // Передача платежей в банк (P3)
    'payment:status:poll' => PaymentStatusPollCommand::class,
    'bank:webhook:secret' => BankWebhookSecretCommand::class,
    // Интеграция с CRM (P2)
    'crm:amocrm:extract' => AmoExtractCommand::class,
    'crm:amocrm:load' => AmoLoadCommand::class,
    'crm:amocrm:apply-user-mappings' => ApplyUserMappingsCommand::class,
    'crm:amocrm:verify' => AmoVerifyCommand::class,
    'crm:amocrm:verify-links' => AmoVerifyLinksCommand::class,
    'crm:amocrm:export-product-links' => AmoProductLinksExportCommand::class,
    'crm:amocrm:import-deal-items' => AmoDealItemsImportCommand::class,
    'crm:webhook:generate' => CrmWebhookGenerateCommand::class,
    'crm:event:replay' => CrmEventReplayCommand::class,
    // Автоматизация CRM: синхронизация справочника действий из кода,
    // периодические запуски и housekeeping черновиков/идемпотентности.
    'crm-automation:sync' => CrmAutomationSyncCommand::class,
    'crm-automation:schedule' => CrmAutomationScheduleCommand::class,
    'crm-automation:purge' => CrmAutomationPurgeCommand::class,
    'crm-automation:seed' => CrmAutomationSeedCommand::class,
];
