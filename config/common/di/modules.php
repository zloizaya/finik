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
use App\Module\Absence\Application\Service\AbsenceService;
use App\Module\Absence\Application\Service\AbsenceTypeService;
use App\Module\Absence\Domain\Repository\AbsenceRepositoryInterface;
use App\Module\Absence\Domain\Repository\AbsenceTypeRepositoryInterface;
use App\Module\Absence\Domain\Service\AbsenceServiceInterface;
use App\Module\Absence\Domain\Service\AbsenceTypeServiceInterface;
use App\Module\Absence\Infrastructure\Repository\CycleAbsenceRepository;
use App\Module\Absence\Infrastructure\Repository\CycleAbsenceTypeRepository;
use App\Module\Accounting\Application\Listener\DealAccountingListener;
use App\Module\Accounting\Application\Listener\InvoiceAccountingListener;
use App\Module\Accounting\Application\Service\AccountingPeriodService;
use App\Module\Accounting\Application\Service\AccountingRuleService;
use App\Module\Accounting\Application\Service\AccountService;
use App\Module\Accounting\Application\Service\PostingService;
use App\Module\Accounting\Application\Service\TrialBalanceService;
use App\Module\Accounting\Infrastructure\Repository\CycleTrialBalanceRepository;
use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Module\Accounting\Domain\Repository\AccountingPeriodRepositoryInterface;
use App\Module\Accounting\Domain\Repository\AccountingRuleRepositoryInterface;
use App\Module\Accounting\Domain\Repository\AccountRepositoryInterface;
use App\Module\Accounting\Domain\Service\AccountingPeriodServiceInterface;
use App\Module\Accounting\Domain\Service\AccountingRuleServiceInterface;
use App\Module\Accounting\Domain\Service\AccountServiceInterface;
use App\Module\Accounting\Domain\Service\PostingServiceInterface;
use App\Module\Accounting\Domain\Repository\TrialBalanceRepositoryInterface;
use App\Module\Accounting\Domain\Service\TrialBalanceServiceInterface;
use App\Module\Accounting\Infrastructure\Repository\CycleAccountingEntryRepository;
use App\Module\Accounting\Infrastructure\Repository\CycleAccountingPeriodRepository;
use App\Module\Accounting\Infrastructure\Repository\CycleAccountingRuleRepository;
use App\Module\Accounting\Infrastructure\Repository\CycleAccountRepository;
use App\Module\Department\Application\Service\DepartmentService;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Department\Domain\Service\DepartmentServiceInterface;
use App\Module\Department\Infrastructure\Repository\CycleDepartmentRepository;
use App\Module\Fund\Application\Service\FundService;
use App\Module\Fund\Domain\Repository\FundAllocationRepositoryInterface;
use App\Module\Fund\Domain\Repository\FundRepositoryInterface;
use App\Module\Fund\Domain\Service\FundBalanceCalculator;
use App\Module\Fund\Domain\Service\FundServiceInterface;
use App\Module\Fund\Infrastructure\Repository\CycleFundAllocationRepository;
use App\Module\Fund\Infrastructure\Repository\CycleFundRepository;
use App\Module\Audit\Application\Service\AuditService;
use App\Module\Audit\Application\Service\SupervisorConfig;
use App\Module\Audit\Application\Service\SupervisorLogService;
use App\Module\Audit\Domain\Service\SupervisorLogServiceInterface;
use App\Module\Audit\Infrastructure\Rpc\SupervisorXmlRpcClient;
use App\Module\Audit\Application\Service\SupervisorRpcClientInterface;
use App\Module\Audit\Domain\Repository\AuditRepositoryInterface;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Audit\Infrastructure\Repository\CycleAuditRepository;
use App\Module\Auth\Application\Service\AuthService;
use App\Module\Auth\Application\Service\LoginRateLimitService;
use App\Module\Auth\Application\Service\UserManagementService;
use App\Module\Auth\Domain\Repository\ApiTokenRepositoryInterface;
use App\Api\Shared\ResponseFactory;
use App\Module\Auth\Domain\Repository\LoginAttemptRepositoryInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Auth\Domain\Service\AuthServiceInterface;
use App\Module\Auth\Domain\Service\LoginRateLimitServiceInterface;
use App\Module\Auth\Domain\Service\UserManagementServiceInterface;
use App\Module\Auth\Infrastructure\Repository\CycleApiTokenRepository;
use App\Module\Auth\Infrastructure\Repository\CycleLoginAttemptRepository;
use App\Module\Auth\Infrastructure\Repository\CycleUserRepository;
use App\Module\Assistant\Application\Service\AssistantService;
use App\Module\Assistant\Domain\Service\AssistantServiceInterface;
use App\Module\Budget\Application\Service\BudgetService;
use App\Module\Budget\Domain\Repository\BudgetPlanRepositoryInterface;
use App\Module\Budget\Domain\Repository\BudgetRepositoryInterface;
use App\Module\Budget\Domain\Service\BudgetServiceInterface;
use App\Module\Budget\Infrastructure\Repository\CycleBudgetPlanRepository;
use App\Module\Budget\Infrastructure\Repository\CycleBudgetRepository;
use App\Module\Categorization\Application\Service\AutoCategorizationService;
use App\Module\Categorization\Application\Service\CategorizationService;
use App\Module\Categorization\Domain\Repository\CategorizationRuleRepositoryInterface;
use App\Module\Categorization\Domain\Service\AutoCategorizationServiceInterface;
use App\Module\Categorization\Application\Service\CategorizationServiceInterface;
use App\Module\Categorization\Infrastructure\Repository\CycleCategorizationRuleRepository;
use App\Module\Category\Application\Service\CategoryService;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Category\Domain\Service\CategoryServiceInterface;
use App\Module\Category\Infrastructure\Repository\CycleCategoryRepository;
use App\Module\Export\Application\Service\ExportService;
use App\Module\Currency\Application\Service\CurrencyService;
use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Module\Currency\Domain\Repository\CurrencyRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Currency\Infrastructure\Cbr\CbrHttpRatesClient;
use App\Module\Currency\Infrastructure\Cbr\CbrRatesClientInterface;
use App\Module\Currency\Infrastructure\Repository\CycleCurrencyRateRepository;
use App\Module\Currency\Infrastructure\Repository\CycleCurrencyRepository;
use App\Module\Deal\Application\Listener\DealPaymentListener;
use App\Module\Deal\Application\Service\DealAccessService;
use App\Module\Deal\Application\Service\DealActivityService;
use App\Module\Deal\Application\Service\DealAutomationService;
use App\Module\Deal\Application\Service\DealBulkService;
use App\Module\Deal\Application\Service\DealCurrencyConverter;
use App\Module\Deal\Application\Service\DealPayrollKpiProvider;
use App\Module\Deal\Application\Service\DealCustomFieldService;
use App\Module\Deal\Application\Service\DealDocumentService;
use App\Module\Deal\Application\Service\DealExportService;
use App\Module\Deal\Application\Service\DealImportService;
use App\Module\Deal\Application\Service\DealItemService;
use App\Module\Deal\Application\Service\DealPaymentService;
use App\Module\Deal\Application\Service\DealPipelineService;
use App\Module\Deal\Application\Service\DealService;
use App\Module\Deal\Application\Service\DealStockService;
use App\Module\Deal\Application\Service\DealStageService;
use App\Module\Deal\Application\Service\DealTagService;
use App\Module\Deal\Application\Service\DealTypeService;
use App\Module\Deal\Domain\Repository\DealCommentRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealContactRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealItemRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagLinkRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Deal\Application\Service\DealActivityServiceInterface;
use App\Module\Deal\Domain\Service\DealAccessServiceInterface;
use App\Module\Deal\Domain\Service\DealAutomationServiceInterface;
use App\Module\Deal\Domain\Service\DealBulkServiceInterface;
use App\Module\Deal\Domain\Service\DealCurrencyConverterInterface;
use App\Module\Deal\Domain\Service\DealCustomFieldServiceInterface;
use App\Module\Deal\Application\Service\DealDocumentServiceInterface;
use App\Module\Deal\Domain\Service\DealExportServiceInterface;
use App\Module\Deal\Domain\Service\DealImportServiceInterface;
use App\Module\Deal\Domain\Service\DealPaymentServiceInterface;
use App\Module\Deal\Domain\Service\DealItemServiceInterface;
use App\Module\Deal\Domain\Service\DealPipelineServiceInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\Deal\Domain\Service\DealStockServiceInterface;
use App\Module\Deal\Domain\Service\DealStageServiceInterface;
use App\Module\Deal\Domain\Service\DealTagServiceInterface;
use App\Module\Deal\Domain\Service\DealTypeServiceInterface;
use App\Module\Deal\Infrastructure\Repository\CycleDealCommentRepository;
use App\Module\Deal\Infrastructure\Repository\CycleDealContactRepository;
use App\Module\Deal\Infrastructure\Repository\CycleDealItemRepository;
use App\Module\Deal\Infrastructure\Repository\CycleDealPipelineRepository;
use App\Module\Deal\Infrastructure\Repository\CycleDealRepository;
use App\Module\Deal\Infrastructure\Repository\CycleDealStageRepository;
use App\Module\Deal\Infrastructure\Repository\CycleDealTagLinkRepository;
use App\Module\Deal\Infrastructure\Repository\CycleDealTagRepository;
use App\Module\Deal\Infrastructure\Repository\CycleDealTypeRepository;
use App\Module\Export\Domain\Service\ExportServiceInterface;
use App\Module\Health\Application\Service\HealthService;
use App\Module\Health\Domain\Service\HealthServiceInterface;
use App\Module\FixedAsset\Application\Service\FixedAssetService;
use App\Module\FixedAsset\Domain\Repository\DepreciationEntryRepositoryInterface;
use App\Module\FixedAsset\Domain\Repository\FixedAssetRepositoryInterface;
use App\Module\FixedAsset\Domain\Service\DepreciationCalculator;
use App\Module\FixedAsset\Domain\Service\FixedAssetServiceInterface;
use App\Module\FixedAsset\Infrastructure\Repository\CycleDepreciationEntryRepository;
use App\Module\FixedAsset\Infrastructure\Repository\CycleFixedAssetRepository;
use App\Module\Module\Application\Service\ModuleRegistry;
use App\Module\Module\Application\Service\ModuleService;
use App\Module\Module\Domain\Repository\ModuleInstallationRepositoryInterface;
use App\Module\Module\Domain\Repository\ModuleStateRepositoryInterface;
use App\Module\Module\Infrastructure\Repository\CycleModuleInstallationRepository;
use App\Module\Module\Infrastructure\Repository\CycleModuleStateRepository;
use App\Shared\Module\ModuleRegistryInterface;
use App\Shared\CustomField\Application\Service\CustomFieldService;
use App\Shared\CustomField\Domain\Repository\ContactCustomFieldValueRepositoryInterface;
use App\Shared\CustomField\Domain\Repository\CounterpartyCustomFieldValueRepositoryInterface;
use App\Shared\CustomField\Domain\Repository\CustomFieldDefinitionRepositoryInterface;
use App\Shared\CustomField\Domain\Repository\DealCustomFieldValueRepositoryInterface;
use App\Shared\CustomField\Domain\Service\CustomFieldReferenceValidatorInterface;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;
use App\Shared\CustomField\Infrastructure\Repository\CycleContactCustomFieldValueRepository;
use App\Shared\CustomField\Infrastructure\Repository\CycleCounterpartyCustomFieldValueRepository;
use App\Shared\CustomField\Infrastructure\Repository\CycleCustomFieldDefinitionRepository;
use App\Shared\CustomField\Infrastructure\Repository\CycleDealCustomFieldValueRepository;
use App\Shared\CustomField\Infrastructure\Service\CycleCustomFieldReferenceValidator;
use App\Shared\Module\ModuleStateInterface;
use App\Module\Notification\Application\Channel\EmailChannel;
use App\Module\Notification\Application\Channel\InAppChannel;
use App\Module\Notification\Application\Channel\TelegramChannel;
use App\Module\Notification\Application\Channel\WebhookChannel;
use App\Module\Notification\Application\Service\NotificationMessageFactory;
use App\Module\Notification\Application\Service\NotificationProcessor;
use App\Module\Notification\Application\Service\NotificationRuleService;
use App\Module\Notification\Application\Service\NotificationScanService;
use App\Module\Notification\Application\Service\NotificationService;
use App\Module\Notification\Domain\Repository\NotificationReadRepositoryInterface;
use App\Module\Notification\Domain\Repository\NotificationRepositoryInterface;
use App\Module\Notification\Domain\Repository\NotificationRuleRepositoryInterface;
use App\Module\Notification\Domain\Service\NotificationProcessorInterface;
use App\Module\Notification\Domain\Service\NotificationRuleServiceInterface;
use App\Module\Notification\Domain\Service\NotificationScanServiceInterface;
use App\Module\Notification\Domain\Service\NotificationServiceInterface;
use App\Module\Notification\Infrastructure\Repository\CycleNotificationReadRepository;
use App\Module\Notification\Infrastructure\Repository\CycleNotificationRepository;
use App\Module\Notification\Infrastructure\Repository\CycleNotificationRuleRepository;
use App\Module\Pdf\Application\Service\MpdfPdfGenerator;
use App\Module\Pdf\Application\Service\DocumentPlaceholderCatalog;
use App\Module\Pdf\Application\Service\PartyRequisitesProviderInterface;
use App\Module\Pdf\Application\Service\PlaceholderValuesBuilder;
use App\Module\Pdf\Application\Service\PdfGeneratorInterface;
use App\Module\Pdf\Application\Service\RepositoryPartyRequisitesProvider;
use App\Module\Pdf\Infrastructure\Qr\QrCodeGenerator;
use App\Module\DocumentNumbering\Application\Service\DocumentNumberingService;
use App\Module\DocumentNumbering\Domain\Repository\DocumentNumberingCounterRepositoryInterface;
use App\Module\DocumentNumbering\Domain\Repository\DocumentNumberingSettingRepositoryInterface;
use App\Module\DocumentNumbering\Domain\Service\DocumentNumberingServiceInterface;
use App\Module\DocumentNumbering\Infrastructure\Repository\CycleDocumentNumberingCounterRepository;
use App\Module\DocumentNumbering\Infrastructure\Repository\CycleDocumentNumberingSettingRepository;
use App\Module\DocumentFlow\Application\Service\DocumentControlService;
use App\Module\DocumentFlow\Application\Service\DocumentRegistryService;
use App\Module\DocumentFlow\Application\Service\DocumentService;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Module\DocumentFlow\Domain\Repository\DocumentRequirementRepositoryInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentAttachmentGuardInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentControlServiceInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentRegistryServiceInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentServiceInterface;
use App\Module\DocumentFlow\Infrastructure\Repository\CycleDocumentRepository;
use App\Module\DocumentFlow\Infrastructure\Repository\CycleDocumentRequirementRepository;
use App\Module\Attachment\Application\Service\AttachmentDocumentGuard;
use App\Module\DocumentTemplate\Application\Service\DefaultDocumentTemplateInstaller;
use App\Module\DocumentTemplate\Application\Service\DocumentTemplateService;
use App\Module\DocumentTemplate\Application\Service\DocumentTemplateServiceInterface;
use App\Module\DocumentTemplate\Domain\Repository\DocumentTemplateRepositoryInterface;
use App\Module\DocumentTemplate\Domain\Service\PlaceholderCatalogInterface;
use App\Module\DocumentTemplate\Domain\Service\TemplateInspectorInterface;
use App\Module\DocumentTemplate\Domain\Service\TemplateRendererInterface;
use App\Module\DocumentTemplate\Domain\Service\TemplateStorageInterface;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateInspector;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateRenderer;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateSanitizer;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateInspector;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateRenderer;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeXmlPlaceholderReplacer;
use App\Module\DocumentTemplate\Infrastructure\Repository\CycleDocumentTemplateRepository;
use App\Module\DocumentTemplate\Infrastructure\Storage\LocalTemplateStorage;
use App\Module\DocumentTemplate\Infrastructure\TemplateInspector;
use App\Module\DocumentTemplate\Infrastructure\TemplateRenderer;
use App\Module\LegalEntity\Application\Service\LegalEntityRequisiteService;
use App\Module\LegalEntity\Application\Service\LegalEntityService;
use App\Module\LegalEntity\Domain\Repository\LegalEntityAccessRepositoryInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRequisiteRepositoryInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityAccessServiceInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityRequisiteServiceInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityServiceInterface;
use App\Module\LegalEntity\Infrastructure\Repository\CycleLegalEntityAccessRepository;
use App\Module\LegalEntity\Infrastructure\Repository\CycleLegalEntityRequisiteRepository;
use App\Module\LegalEntity\Infrastructure\Repository\CycleLegalEntityRepository;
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
use App\Module\Report\Application\Service\AnomalyDetectionService;
use App\Module\Report\Application\Service\CashFlowForecastService;
use App\Module\Report\Application\Service\CustomerAnalyticsService;
use App\Module\Report\Application\Service\OwnerDashboardCalculator;
use App\Module\Report\Application\Service\OwnerDashboardService;
use App\Module\Report\Application\Service\ReportService;
use App\Module\Report\Domain\Service\AnomalyDetectionServiceInterface;
use App\Module\Report\Domain\Service\CashFlowForecastServiceInterface;
use App\Module\Report\Domain\Service\CustomerAnalyticsServiceInterface;
use App\Module\Report\Domain\Service\OwnerDashboardServiceInterface;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use App\Module\Contact\Application\Service\ContactActivityService;
use App\Module\Contact\Application\Service\ContactService;
use App\Module\Contact\Domain\Repository\ContactCommentRepositoryInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contact\Domain\Service\ContactActivityServiceInterface;
use App\Module\Contact\Domain\Service\ContactServiceInterface;
use App\Module\Contact\Infrastructure\Repository\CycleContactCommentRepository;
use App\Module\Contact\Infrastructure\Repository\CycleContactRepository;
use App\Module\Counterparty\Application\Service\CounterpartyDeduplicator;
use App\Module\Counterparty\Application\Service\CounterpartyEnrichmentService;
use App\Module\Counterparty\Application\Service\CounterpartyMergeService;
use App\Module\Counterparty\Application\Service\CounterpartyRequisiteService;
use App\Module\Counterparty\Application\Service\CounterpartyRequisiteSynchronizer;
use App\Module\Counterparty\Application\Service\CounterpartyService;
use App\Module\Counterparty\Application\Service\ReconciliationStatementService;
use App\Module\Counterparty\Domain\Repository\CounterpartyMergeLogRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRequisiteRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyDeduplicatorInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyEnrichmentServiceInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyMergeServiceInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyRequisiteServiceInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\Counterparty\Domain\Service\ReconciliationStatementServiceInterface;
use App\Module\Counterparty\Infrastructure\Repository\CycleCounterpartyMergeLogRepository;
use App\Module\Counterparty\Infrastructure\Repository\CycleCounterpartyRepository;
use App\Module\Counterparty\Infrastructure\Repository\CycleCounterpartyRequisiteRepository;
use App\Module\Contract\Application\Service\ContractService;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Invoice\Application\Service\InvoicePaymentLinkNotifier;
use App\Module\Invoice\Application\Service\InvoiceItemService;
use App\Module\Invoice\Application\Service\InvoiceService;
use App\Module\Invoice\Domain\Repository\InvoicePaymentRepositoryInterface;
use App\Module\Import\Application\Service\ImportParserRegistry;
use App\Module\Import\Application\Service\ImportService;
use App\Module\Import\Domain\Repository\ImportRowFingerprintRepositoryInterface;
use App\Module\Import\Domain\Repository\ImportSessionRepositoryInterface;
use App\Module\Import\Domain\Service\ImportParserInterface;
use App\Module\Import\Domain\Service\ImportServiceInterface;
use App\Module\Import\Domain\Service\ImportStorageInterface;
use App\Module\Import\Infrastructure\Parser\BankStatementXlsxParser;
use App\Module\Import\Infrastructure\Parser\ClientBankExchangeParser;
use App\Module\Import\Infrastructure\Parser\CsvParser;
use App\Module\Import\Infrastructure\Parser\XlsxParser;
use App\Module\Import\Infrastructure\Repository\CycleImportRowFingerprintRepository;
use App\Module\Import\Infrastructure\Repository\CycleImportSessionRepository;
use App\Module\Import\Infrastructure\Storage\LocalImportStorage;
use App\Module\Inventory\Application\Service\InventoryService;
use App\Module\Inventory\Application\Service\ProductFolderService;
use App\Module\Inventory\Application\Service\ProductService;
use App\Module\Inventory\Application\Service\PurchaseBatchEmailSenderInterface;
use App\Module\Inventory\Application\Service\PurchaseBatchPdfRendererInterface;
use App\Module\Inventory\Application\Service\PurchaseBatchService;
use App\Module\Inventory\Application\Service\PurchaseRequestService;
use App\Module\Inventory\Application\Service\StockReceiptService;
use App\Module\Inventory\Application\Service\StockService;
use App\Module\Inventory\Application\Service\WarehouseService;
use App\Module\Inventory\Domain\Repository\ProductFolderRepositoryInterface;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseBatchItemRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseBatchRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseBatchRequestRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseRequestApprovalRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseRequestItemRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseRequestRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockMovementRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockReceiptItemRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockReceiptRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use App\Module\Inventory\Domain\Service\InventoryValuationCalculator;
use App\Module\Inventory\Domain\Service\InventoryServiceInterface;
use App\Module\Inventory\Domain\Service\ProductServiceInterface;
use App\Module\Inventory\Domain\Service\PurchaseBatchServiceInterface;
use App\Module\Inventory\Domain\Service\PurchaseRequestServiceInterface;
use App\Module\Inventory\Domain\Service\StockCalculator;
use App\Module\Inventory\Domain\Service\StockReceiptServiceInterface;
use App\Module\Inventory\Domain\Service\StockServiceInterface;
use App\Module\Inventory\Domain\Service\WarehouseServiceInterface;
use App\Module\Inventory\Infrastructure\Repository\CycleProductFolderRepository;
use App\Module\Inventory\Infrastructure\Repository\CycleProductRepository;
use App\Module\Inventory\Infrastructure\Pdf\PurchaseBatchPdfRenderer;
use App\Module\Inventory\Infrastructure\Mail\PurchaseBatchEmailSender;
use App\Module\Inventory\Infrastructure\Repository\CyclePurchaseBatchItemRepository;
use App\Module\Inventory\Infrastructure\Repository\CyclePurchaseBatchRepository;
use App\Module\Inventory\Infrastructure\Repository\CyclePurchaseBatchRequestRepository;
use App\Module\Inventory\Infrastructure\Repository\CyclePurchaseRequestApprovalRepository;
use App\Module\Inventory\Infrastructure\Repository\CyclePurchaseRequestItemRepository;
use App\Module\Inventory\Infrastructure\Repository\CyclePurchaseRequestRepository;
use App\Module\Inventory\Infrastructure\Repository\CycleStockMovementRepository;
use App\Module\Inventory\Infrastructure\Repository\CycleStockReceiptItemRepository;
use App\Module\Inventory\Infrastructure\Repository\CycleStockReceiptRepository;
use App\Module\Inventory\Infrastructure\Repository\CycleStockRepository;
use App\Module\Inventory\Infrastructure\Repository\CycleWarehouseRepository;
use App\Module\Absence\Application\Service\AbsencePayrollProvider;
use App\Module\Employee\Application\Service\EmploymentContractPayrollProvider;
use App\Module\Payroll\Application\Service\BenefitService;
use App\Module\Payroll\Infrastructure\Repository\CyclePayrollPayoutRepository;
use App\Module\Payroll\Domain\Service\PayrollPayoutServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollDebtServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollDefaultNdflPayerSynchronizerInterface;
use App\Module\Payroll\Domain\Service\PayrollEmployeeHistoryServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollSalaryChangeRecalculatorInterface;
use App\Module\Payroll\Domain\Service\PayrollSalaryStaleDetectorInterface;
use App\Module\Payroll\Application\Service\PayrollSalaryChangeRecalculator;
use App\Module\Payroll\Application\Service\PayrollSalaryStaleDetector;
use App\Module\Payroll\Domain\Repository\PayrollPayoutRepositoryInterface;
use App\Module\Payroll\Application\Service\PayrollPayoutService;
use App\Module\Payroll\Application\Service\PayrollDebtService;
use App\Module\Payroll\Application\Service\PayrollDefaultNdflPayerSynchronizer;
use App\Module\Payroll\Application\Service\PayrollEmployeeHistoryService;
use App\Module\Payroll\Application\Service\EmployeeService;
use App\Module\Payroll\Application\Service\EnforcementService;
use App\Module\Payroll\Application\Service\NdflReportService;
use App\Module\Payroll\Application\Service\PayrollAdjustmentService;
use App\Module\Payroll\Application\Service\PayrollCalculationService;
use App\Module\Payroll\Application\Service\PayrollPolicyService;
use App\Module\Payroll\Application\Service\PayrollProfileService;
use App\Module\Payroll\Application\Service\PayrollService;
use App\Module\Payroll\Application\Service\ProductionCalendarImportService;
use App\Module\Payroll\Application\Service\ProductionCalendarService;
use App\Module\Payroll\Application\Service\SickLeaveService;
use App\Module\Payroll\Application\Service\SeveranceService;
use App\Module\Payroll\Application\Service\VacationService;
use App\Module\Payroll\Domain\Repository\BenefitAccrualRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeBenefitRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeePayrollProfileRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EnforcementDocumentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EnforcementWithholdingRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollAdjustmentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollIncomeEntryRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPolicyRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollReportExportRepositoryInterface;
use App\Module\Payroll\Domain\Repository\SeveranceCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Repository\SickLeaveRepositoryInterface;
use App\Module\Payroll\Domain\Repository\ProductionCalendarExternalCacheRepositoryInterface;
use App\Module\Payroll\Domain\Repository\ProductionCalendarRepositoryInterface;
use App\Module\Payroll\Domain\Repository\VacationCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Service\BenefitCalculator;
use App\Module\Payroll\Domain\Service\BenefitServiceInterface;
use App\Module\Payroll\Domain\Service\EmployeeServiceInterface;
use App\Module\Payroll\Domain\Service\EnforcementCalculator;
use App\Module\Payroll\Domain\Service\EnforcementServiceInterface;
use App\Module\Payroll\Domain\Service\NdflReportCalculator;
use App\Module\Payroll\Domain\Service\NdflReportServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollAbsenceProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollDealKpiProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollAbsenceReferenceProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollAdjustmentServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollCalculationServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollCalculator;
use App\Module\Payroll\Domain\Service\PayrollContractProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollEmployeeInnProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollEmployeeReferenceProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollPolicyServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollProfileServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollServiceInterface;
use App\Module\Payroll\Domain\Service\SeveranceCalculator;
use App\Module\Payroll\Domain\Service\SeveranceServiceInterface;
use App\Module\Payroll\Domain\Service\SickLeaveCalculator;
use App\Module\Payroll\Domain\Service\SickLeaveServiceInterface;
use App\Module\Payroll\Domain\Service\ProductionCalendarImportServiceInterface;
use App\Module\Payroll\Domain\Service\ProductionCalendarServiceInterface;
use App\Module\Payroll\Domain\Service\VacationCalculator;
use App\Module\Payroll\Domain\Service\VacationServiceInterface;
use App\Module\Payroll\Infrastructure\Repository\CycleBenefitAccrualRepository;
use App\Module\Payroll\Infrastructure\Repository\CycleEmployeeBenefitRepository;
use App\Module\Payroll\Infrastructure\Repository\CycleEmployeePayrollProfileRepository;
use App\Module\Payroll\Infrastructure\Repository\CycleEmployeeRepository;
use App\Module\Payroll\Infrastructure\Repository\CycleEnforcementDocumentRepository;
use App\Module\Payroll\Infrastructure\Repository\CycleEnforcementWithholdingRepository;
use App\Module\Payroll\Infrastructure\Repository\CyclePayrollAdjustmentRepository;
use App\Module\Payroll\Infrastructure\Repository\CyclePayrollIncomeEntryRepository;
use App\Module\Payroll\Infrastructure\Repository\CyclePayrollPaymentRepository;
use App\Module\Payroll\Infrastructure\Repository\CyclePayrollPolicyRepository;
use App\Module\Payroll\Infrastructure\Repository\CyclePayrollReportExportRepository;
use App\Module\Payroll\Infrastructure\Calendar\IsDayOffSource;
use App\Module\Payroll\Infrastructure\Calendar\ProductionCalendarForecastGenerator;
use App\Module\Payroll\Infrastructure\Calendar\ProductionCalendarRuSource;
use App\Module\Payroll\Infrastructure\Calendar\ProductionCalendarTokenProvider;
use App\Module\Payroll\Infrastructure\Calendar\XmlCalendarRuSource;
use App\Module\Payroll\Infrastructure\Repository\CycleProductionCalendarExternalCacheRepository;
use App\Module\Payroll\Infrastructure\Repository\CycleProductionCalendarRepository;
use App\Module\Payroll\Infrastructure\Repository\CycleSeveranceCalculationRepository;
use App\Module\Payroll\Infrastructure\Repository\CycleSickLeaveRepository;
use App\Module\Payroll\Infrastructure\Repository\CycleVacationCalculationRepository;
use App\Module\Absence\Application\Service\AbsencePayrollReferenceProvider;
use App\Module\Employee\Application\Service\EmployeePayrollInnProvider;
use App\Module\Employee\Application\Service\EmployeePayrollReferenceProvider;
use App\Module\Invoice\Domain\Repository\InvoiceItemRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceItemServiceInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\Invoice\Infrastructure\Repository\CycleInvoicePaymentRepository;
use App\Module\Invoice\Infrastructure\Repository\CycleInvoiceItemRepository;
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
use App\Shared\Security\SecretBox;
use App\Module\Bot\Application\Service\BotOperationExecutor;
use App\Module\Bot\Application\Service\BotProviderRegistry;
use App\Module\Bot\Application\Service\BotService;
use App\Module\Bot\Application\Service\BotSettingsService;
use App\Module\Bot\Domain\Repository\BotLinkCodeRepositoryInterface;
use App\Module\Bot\Domain\Repository\BotProcessedUpdateRepositoryInterface;
use App\Module\Bot\Domain\Repository\BotUserLinkRepositoryInterface;
use App\Module\Bot\Application\Service\BotOperationExecutorInterface;
use App\Module\Bot\Domain\Service\BotServiceInterface;
use App\Module\Bot\Domain\Service\BotSettingsServiceInterface;
use App\Module\Bot\Infrastructure\Provider\MaxBotProvider;
use App\Module\Bot\Infrastructure\Provider\TelegramBotProvider;
use App\Module\Bot\Infrastructure\Repository\CycleBotLinkCodeRepository;
use App\Module\Bot\Infrastructure\Repository\CycleBotProcessedUpdateRepository;
use App\Module\Bot\Infrastructure\Repository\CycleBotUserLinkRepository;
use App\Module\CrmAutomation\Application\Action\ActionExecutor;
use App\Module\CrmAutomation\Application\Action\ActionValidator;
use App\Module\CrmAutomation\Application\Condition\ConditionEngine;
use App\Module\CrmAutomation\Application\Condition\CrmAutomationFieldCatalog;
use App\Module\CrmAutomation\Application\Execution\CrmAutomationExecutionService;
use App\Module\CrmAutomation\Application\Listener\CrmAutomationEventListener;
use App\Module\CrmAutomation\Application\Service\CrmAutomationMetricsRegistry;
use App\Module\CrmAutomation\Application\Service\CrmAutomationScheduler;
use App\Module\CrmAutomation\Application\Service\CrmAutomationActionTypeRegistry;
use App\Module\CrmAutomation\Application\Service\CrmAutomationActionTypeSyncService;
use App\Module\CrmAutomation\Application\Service\CrmAutomationRuleService;
use App\Module\CrmAutomation\Domain\Action\ActionExecutorInterface;
use App\Module\CrmAutomation\Domain\Action\ActionValidatorInterface;
use App\Module\CrmAutomation\Domain\Condition\ConditionEngineInterface;
use App\Module\CrmAutomation\Domain\Condition\CustomFieldDefinitionProviderInterface;
use App\Module\CrmAutomation\Domain\Execution\CrmAutomationExecutionServiceInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationIdempotencyRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationScheduleRunRepositoryInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationEntityGatewayInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationMetricsRegistryInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationOutboundClientInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationSchedulerInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationWebhookPresetProviderInterface;
use App\Module\CrmAutomation\Domain\Service\OutboundUrlValidatorInterface;
use App\Module\CrmAutomation\Infrastructure\Http\OutboundUrlValidator;
use App\Module\CrmAutomation\Infrastructure\Http\SafeHttpClient;
use App\Module\CrmAutomation\Infrastructure\Repository\CycleCrmAutomationIdempotencyRepository;
use App\Module\CrmAutomation\Infrastructure\Repository\CycleCrmAutomationScheduleRunRepository;
use App\Module\CrmAutomation\Infrastructure\Service\CrmAutomationEntityGateway;
use App\Module\CrmAutomation\Infrastructure\Service\EntityCustomFieldDefinitionProvider;
use App\Module\CrmAutomation\Infrastructure\Service\SettingsWebhookPresetProvider;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationActionTypeRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationDraftRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationLogRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationRuleRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationRunOnceRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationWebhookDeliveryRepositoryInterface;
use App\Module\CrmAutomation\Domain\Service\ActionTypeRegistryInterface;
use App\Module\CrmAutomation\Domain\Service\ActionTypeSyncServiceInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationRuleServiceInterface;
use App\Module\CrmAutomation\Infrastructure\Repository\CycleCrmAutomationActionTypeRepository;
use App\Module\CrmAutomation\Infrastructure\Repository\CycleCrmAutomationDraftRepository;
use App\Module\CrmAutomation\Infrastructure\Repository\CycleCrmAutomationLogRepository;
use App\Module\CrmAutomation\Infrastructure\Repository\CycleCrmAutomationRuleRepository;
use App\Module\CrmAutomation\Infrastructure\Repository\CycleCrmAutomationRunOnceRepository;
use App\Module\CrmAutomation\Infrastructure\Repository\CycleCrmAutomationWebhookDeliveryRepository;
use App\Module\DaData\Application\Service\DaDataSettingsService;
use App\Module\DaData\Domain\Service\DaDataClientInterface;
use App\Module\DaData\Domain\Service\DaDataSettingsServiceInterface;
use App\Module\DaData\Infrastructure\Client\DaDataClient;
use App\Module\MoyskladImport\Application\Mapper\MoyskladCounterpartyMapper;
use App\Module\MoyskladImport\Application\Service\MoyskladFileLogger;
use App\Module\MoyskladImport\Application\Service\MoyskladImportService;
use App\Module\MoyskladImport\Application\Service\MoyskladImportServiceInterface;
use App\Module\MoyskladImport\Application\Service\MoyskladSettingsService;
use App\Module\MoyskladImport\Application\Service\MoyskladSettingsServiceInterface;
use App\Module\MoyskladImport\Domain\Repository\MoyskladImportMapRepositoryInterface;
use App\Module\MoyskladImport\Domain\Service\MoyskladClientInterface;
use App\Module\MoyskladImport\Infrastructure\Client\MoyskladClient;
use App\Module\MoyskladImport\Infrastructure\Repository\CycleMoyskladImportMapRepository;
use App\Module\Bank\Application\Service\BankProviderRegistry;
use App\Module\Bank\Application\Service\BankStatementSyncService;
use App\Module\Bank\Domain\Repository\BankConnectionRepositoryInterface;
use App\Module\Bank\Domain\Repository\BankStatementImportRepositoryInterface;
use App\Module\Bank\Domain\Repository\BankSyncLogRepositoryInterface;
use App\Module\Bank\Domain\Service\BankConnectionServiceInterface;
use App\Module\Bank\Domain\Service\BankCorrespondentSyncServiceInterface;
use App\Module\Bank\Domain\Service\BankStatementSyncServiceInterface;
use App\Module\Bank\Infrastructure\Provider\Modulbank\ModulbankBankProvider;
use App\Module\Bank\Infrastructure\Provider\SberBankProvider;
use App\Module\Bank\Infrastructure\Repository\CycleBankConnectionRepository;
use App\Module\Bank\Infrastructure\Repository\CycleBankStatementImportRepository;
use App\Module\Bank\Infrastructure\Repository\CycleBankSyncLogRepository;
use App\Tests\Support\Helper\BankStub;
use App\Tests\Support\Helper\CbrRatesStub;
use App\Tests\Support\Helper\DaDataStub;
use App\Tests\Support\Helper\ProductionCalendarSourceStub;
use App\Module\Settings\Application\Service\DatabasePurgeService;
use App\Module\Settings\Application\Service\SettingsService;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Module\Settings\Domain\Service\DatabasePurgeServiceInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Settings\Infrastructure\Repository\CycleSettingRepository;
use App\Module\Transaction\Application\Service\TransactionService;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Transaction\Infrastructure\Repository\CycleTransactionRepository;
use App\Module\Vat\Application\Service\VatInvoiceService;
use App\Module\Vat\Application\Service\VatRetroAnalyzer;
use App\Module\Vat\Application\Service\VatRetroService;
use App\Module\Vat\Application\Service\VatService;
use App\Module\Vat\Domain\Repository\VatInvoiceRepositoryInterface;
use App\Module\Vat\Domain\Service\VatInvoiceServiceInterface;
use App\Module\Vat\Domain\Service\VatRetroServiceInterface;
use App\Module\Vat\Domain\Service\VatServiceInterface;
use App\Module\Vat\Infrastructure\Repository\CycleVatInvoiceRepository;
use App\Module\Wallet\Application\Service\WalletService;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Module\Wallet\Domain\Service\WalletServiceInterface;
use App\Module\Wallet\Infrastructure\Repository\CycleWalletRepository;
use App\Module\Project\Application\Service\ProjectService;
use App\Module\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Project\Domain\Service\ProjectAccessServiceInterface;
use App\Module\Project\Domain\Service\ProjectServiceInterface;
use App\Module\Project\Infrastructure\Repository\CycleProjectMemberRepository;
use App\Module\Project\Infrastructure\Repository\CycleProjectRepository;
use App\Module\PaymentExecution\Api\Controller\BankWebhookController;
use App\Module\PaymentExecution\Api\Controller\PaymentExecutionController;
use App\Module\PaymentExecution\Api\Presenter\PaymentSubmissionPresenter;
use App\Module\PaymentExecution\Application\Service\BankWebhookSecretService;
use App\Module\PaymentExecution\Application\Service\PaymentExecutionService;
use App\Module\PaymentExecution\Domain\Repository\PaymentExportRepositoryInterface;
use App\Module\PaymentExecution\Domain\Repository\PaymentSubmissionRepositoryInterface;
use App\Module\PaymentExecution\Domain\Service\BankWebhookSecretServiceInterface;
use App\Module\PaymentExecution\Domain\Service\PaymentChannelRegistry;
use App\Module\PaymentExecution\Domain\Service\PaymentExecutionServiceInterface;
use App\Module\PaymentExecution\Infrastructure\Channel\BankApiChannel;
use App\Module\PaymentExecution\Infrastructure\Channel\FileExportChannel;
use App\Module\PaymentExecution\Infrastructure\Channel\WebhookChannel as PaymentExecutionWebhookChannel;
use App\Module\PaymentExecution\Infrastructure\Repository\CyclePaymentExportRepository;
use App\Module\PaymentExecution\Infrastructure\Repository\CyclePaymentSubmissionRepository;
use App\Module\Job\OneC\Infrastructure\File\OneCClientBankExchangeFormatter;
use App\Module\Job\OneC\Application\Service\OneCBuhExportService;
use App\Module\Job\OneC\Application\Service\OneCAccountingExportService;
use App\Module\Job\OneC\Application\Service\OneCDealExportService;
use App\Module\Job\OneC\Application\Service\OneCDealImportService;
use App\Module\Job\OneC\Domain\Service\OneCAccountingExportServiceInterface;
use App\Module\Job\OneC\Domain\Service\OneCBuhExportServiceInterface;
use App\Module\Job\OneC\Domain\Service\OneCDealExportServiceInterface;
use App\Module\Job\OneC\Domain\Service\OneCDealImportServiceInterface;
use App\Module\Job\OneC\Domain\Service\OneCFormatRegistry;
use App\Module\Job\OneC\Infrastructure\Format\AccountingCommerceMlFormatter;
use App\Module\Job\OneC\Infrastructure\Format\DealCommerceMlFormatter;
use App\Module\Job\OneC\Infrastructure\Format\EnterpriseDataFormatter;
use App\Module\Job\OneC\Infrastructure\Registry\OneCFormatRegistry as OneCFormatRegistryImpl;
use App\Module\Job\OneC\Infrastructure\Xml\DealCommerceMlParser;
use App\Module\PaymentRequest\Application\Service\ApprovalRouteResolver;
use App\Module\PaymentRequest\Application\Service\ApprovalRouteService;
use App\Module\PaymentRequest\Application\Service\ApprovalNotifier;
use App\Module\PaymentRequest\Application\Service\ApprovalTokenService;
use App\Module\PaymentRequest\Application\Service\ExternalApprovalService;
use App\Module\PaymentRequest\Api\Controller\ExternalApprovalController;
use App\Module\PaymentRequest\Api\Controller\WebhookController;
use App\Module\PaymentRequest\Application\Service\PaymentRequestService;
use App\Module\PaymentRequest\Domain\Repository\ApprovalRouteRepositoryInterface;
use App\Module\PaymentRequest\Domain\Repository\ApprovalTokenRepositoryInterface;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestApprovalRepositoryInterface;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestRepositoryInterface;
use App\Module\PaymentRequest\Domain\Service\ApprovalRouteResolverInterface;
use App\Module\PaymentRequest\Domain\Service\ApprovalRouteServiceInterface;
use App\Module\PaymentRequest\Domain\Service\ApprovalTokenServiceInterface;
use App\Module\PaymentRequest\Domain\Service\ExternalApprovalServiceInterface;
use App\Module\PaymentRequest\Domain\Service\PaymentRequestServiceInterface;
use App\Module\PaymentRequest\Infrastructure\Repository\CycleApprovalRouteRepository;
use App\Module\PaymentRequest\Infrastructure\Repository\CycleApprovalTokenRepository;
use App\Module\PaymentRequest\Infrastructure\Repository\CyclePaymentRequestApprovalRepository;
use App\Module\PaymentRequest\Infrastructure\Repository\CyclePaymentRequestRepository;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use App\Shared\Infrastructure\Http\CurlHttpClient;
use Psr\Container\ContainerInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport;
use Yiisoft\Di\Reference\TagReference;
use Yiisoft\Validator\ValidatorInterface;
use Yiisoft\View\View;

/** @var array $params */

return [
    CurrentUserIdHolder::class => CurrentUserIdHolder::class,
    AbsenceRepositoryInterface::class => CycleAbsenceRepository::class,
    AbsenceTypeRepositoryInterface::class => CycleAbsenceTypeRepository::class,
    AbsenceServiceInterface::class => AbsenceService::class,
    AbsenceTypeServiceInterface::class => AbsenceTypeService::class,
    AuditRepositoryInterface::class => CycleAuditRepository::class,
    AuditServiceInterface::class => AuditService::class,
    SupervisorConfig::class => static fn (): SupervisorConfig => SupervisorConfig::fromEnvironment(),
    SupervisorRpcClientInterface::class => SupervisorXmlRpcClient::class,
    SupervisorLogServiceInterface::class => SupervisorLogService::class,
    WalletRepositoryInterface::class => CycleWalletRepository::class,
    WalletServiceInterface::class => WalletService::class,
    CategoryRepositoryInterface::class => CycleCategoryRepository::class,
    CategoryServiceInterface::class => CategoryService::class,
    TransactionRepositoryInterface::class => CycleTransactionRepository::class,
    TransactionServiceInterface::class => TransactionService::class,
    BudgetRepositoryInterface::class => CycleBudgetRepository::class,
    BudgetServiceInterface::class => BudgetService::class,
    ReportServiceInterface::class => ReportService::class,
    CashFlowForecastServiceInterface::class => CashFlowForecastService::class,
    AnomalyDetectionServiceInterface::class => AnomalyDetectionService::class,
    CustomerAnalyticsServiceInterface::class => CustomerAnalyticsService::class,
    OwnerDashboardServiceInterface::class => OwnerDashboardService::class,
    OwnerDashboardCalculator::class => OwnerDashboardCalculator::class,
    AssistantServiceInterface::class => AssistantService::class,
    ExportServiceInterface::class => ExportService::class,
    ModuleRegistryInterface::class => static function (ContainerInterface $container) use ($params): ModuleRegistryInterface {
        return new ModuleRegistry($params['modules'] ?? []);
    },
    ModuleStateRepositoryInterface::class => CycleModuleStateRepository::class,
    ModuleInstallationRepositoryInterface::class => CycleModuleInstallationRepository::class,
    ModuleStateInterface::class => ModuleService::class,
    SettingRepositoryInterface::class => CycleSettingRepository::class,
    SettingsServiceInterface::class => SettingsService::class,
    DatabasePurgeServiceInterface::class => DatabasePurgeService::class,
    RbacServiceInterface::class => RbacService::class,
    RoleObjectScopeRepositoryInterface::class => CycleRoleObjectScopeRepository::class,
    UserRepositoryInterface::class => CycleUserRepository::class,
    ApiTokenRepositoryInterface::class => CycleApiTokenRepository::class,
    LoginAttemptRepositoryInterface::class => CycleLoginAttemptRepository::class,
    AuthServiceInterface::class => AuthService::class,
    UserManagementServiceInterface::class => UserManagementService::class,
    LoginRateLimitServiceInterface::class => LoginRateLimitService::class,
    BankConnectionRepositoryInterface::class => CycleBankConnectionRepository::class,
    BankStatementImportRepositoryInterface::class => CycleBankStatementImportRepository::class,
    BankSyncLogRepositoryInterface::class => CycleBankSyncLogRepository::class,
    BankConnectionServiceInterface::class => BankConnectionService::class,
    BankStatementSyncServiceInterface::class => BankStatementSyncService::class,
    BankCorrespondentSyncServiceInterface::class => BankCorrespondentSyncService::class,
    ContactRepositoryInterface::class => CycleContactRepository::class,
    ContactCommentRepositoryInterface::class => CycleContactCommentRepository::class,
    ContactServiceInterface::class => ContactService::class,
    ContactActivityServiceInterface::class => ContactActivityService::class,
    CounterpartyRepositoryInterface::class => CycleCounterpartyRepository::class,
    CounterpartyRequisiteRepositoryInterface::class => CycleCounterpartyRequisiteRepository::class,
    CounterpartyMergeLogRepositoryInterface::class => CycleCounterpartyMergeLogRepository::class,
    CounterpartyServiceInterface::class => CounterpartyService::class,
    CounterpartyRequisiteServiceInterface::class => CounterpartyRequisiteService::class,
    CounterpartyRequisiteSynchronizer::class => CounterpartyRequisiteSynchronizer::class,
    CounterpartyEnrichmentServiceInterface::class => CounterpartyEnrichmentService::class,
    CounterpartyDeduplicatorInterface::class => CounterpartyDeduplicator::class,
    CounterpartyMergeServiceInterface::class => CounterpartyMergeService::class,
    ReconciliationStatementServiceInterface::class => ReconciliationStatementService::class,
    ContractRepositoryInterface::class => CycleContractRepository::class,
    ContractServiceInterface::class => ContractService::class,
    FixedAssetRepositoryInterface::class => CycleFixedAssetRepository::class,
    DepreciationEntryRepositoryInterface::class => CycleDepreciationEntryRepository::class,
    DepreciationCalculator::class => DepreciationCalculator::class,
    FixedAssetServiceInterface::class => FixedAssetService::class,
    EmployeeRepositoryInterface::class => CycleEmployeeRepository::class,
    PayrollPaymentRepositoryInterface::class => CyclePayrollPaymentRepository::class,
    PayrollPayoutRepositoryInterface::class => CyclePayrollPayoutRepository::class,
    PayrollPolicyRepositoryInterface::class => CyclePayrollPolicyRepository::class,
    ProductionCalendarRepositoryInterface::class => CycleProductionCalendarRepository::class,
    ProductionCalendarExternalCacheRepositoryInterface::class => CycleProductionCalendarExternalCacheRepository::class,
    EmployeePayrollProfileRepositoryInterface::class => CycleEmployeePayrollProfileRepository::class,
    PayrollAdjustmentRepositoryInterface::class => CyclePayrollAdjustmentRepository::class,
    PayrollPolicyServiceInterface::class => PayrollPolicyService::class,
    ProductionCalendarServiceInterface::class => ProductionCalendarService::class,
    ProductionCalendarForecastGenerator::class => ProductionCalendarForecastGenerator::class,
    ProductionCalendarTokenProvider::class => ProductionCalendarTokenProvider::class,
    XmlCalendarRuSource::class => XmlCalendarRuSource::class,
    IsDayOffSource::class => IsDayOffSource::class,
    ProductionCalendarRuSource::class => ProductionCalendarRuSource::class,
    ProductionCalendarImportServiceInterface::class => static function (ContainerInterface $container): ProductionCalendarImportServiceInterface {
        $sources = Environment::isTest()
            ? [$container->get(ProductionCalendarSourceStub::class)]
            : [
                $container->get(XmlCalendarRuSource::class),
                $container->get(IsDayOffSource::class),
                $container->get(ProductionCalendarRuSource::class),
            ];

        return new ProductionCalendarImportService(
            $sources,
            $container->get(ProductionCalendarForecastGenerator::class),
            $container->get(ProductionCalendarRepositoryInterface::class),
            $container->get(ProductionCalendarExternalCacheRepositoryInterface::class),
            $container->get(\Psr\Log\LoggerInterface::class),
            $container->get(AuditServiceInterface::class),
        );
    },
    PayrollProfileServiceInterface::class => PayrollProfileService::class,
    PayrollAdjustmentServiceInterface::class => PayrollAdjustmentService::class,
    PayrollCalculationServiceInterface::class => PayrollCalculationService::class,
    PayrollContractProviderInterface::class => EmploymentContractPayrollProvider::class,
    PayrollAbsenceProviderInterface::class => AbsencePayrollProvider::class,
    PayrollDealKpiProviderInterface::class => DealPayrollKpiProvider::class,
    PayrollCalculator::class => PayrollCalculator::class,
    SickLeaveRepositoryInterface::class => CycleSickLeaveRepository::class,
    SickLeaveCalculator::class => SickLeaveCalculator::class,
    SickLeaveServiceInterface::class => SickLeaveService::class,
    VacationCalculationRepositoryInterface::class => CycleVacationCalculationRepository::class,
    EmployeeBenefitRepositoryInterface::class => CycleEmployeeBenefitRepository::class,
    BenefitAccrualRepositoryInterface::class => CycleBenefitAccrualRepository::class,
    SeveranceCalculationRepositoryInterface::class => CycleSeveranceCalculationRepository::class,
    EnforcementDocumentRepositoryInterface::class => CycleEnforcementDocumentRepository::class,
    EnforcementWithholdingRepositoryInterface::class => CycleEnforcementWithholdingRepository::class,
    PayrollIncomeEntryRepositoryInterface::class => CyclePayrollIncomeEntryRepository::class,
    PayrollReportExportRepositoryInterface::class => CyclePayrollReportExportRepository::class,
    VacationCalculator::class => VacationCalculator::class,
    BenefitCalculator::class => BenefitCalculator::class,
    SeveranceCalculator::class => SeveranceCalculator::class,
    EnforcementCalculator::class => EnforcementCalculator::class,
    NdflReportCalculator::class => NdflReportCalculator::class,
    VacationServiceInterface::class => VacationService::class,
    BenefitServiceInterface::class => BenefitService::class,
    SeveranceServiceInterface::class => SeveranceService::class,
    EnforcementServiceInterface::class => EnforcementService::class,
    NdflReportServiceInterface::class => NdflReportService::class,
    PayrollEmployeeReferenceProviderInterface::class => EmployeePayrollReferenceProvider::class,
    PayrollEmployeeInnProviderInterface::class => EmployeePayrollInnProvider::class,
    PayrollAbsenceReferenceProviderInterface::class => AbsencePayrollReferenceProvider::class,
    \App\Module\Employee\Domain\Repository\EmployeeDocumentKindRepositoryInterface::class => \App\Module\Employee\Infrastructure\Repository\CycleEmployeeDocumentKindRepository::class,
    \App\Module\Employee\Domain\Repository\EmployeeDocumentRepositoryInterface::class => \App\Module\Employee\Infrastructure\Repository\CycleEmployeeDocumentRepository::class,
    \App\Module\Employee\Domain\Service\EmployeeDocumentServiceInterface::class => \App\Module\Employee\Application\Service\EmployeeDocumentService::class,
    \App\Module\Employee\Domain\Service\EmployeeCalendarServiceInterface::class => static function (ContainerInterface $container): \App\Module\Employee\Domain\Service\EmployeeCalendarServiceInterface {
        return new \App\Module\Employee\Application\Service\EmployeeCalendarService(
            $container->get(EmployeeRepositoryInterface::class),
            $container->get(\App\Module\Employee\Domain\Repository\EmployeeDocumentRepositoryInterface::class),
            $container->get(\App\Module\Employee\Domain\Repository\EmployeeDocumentKindRepositoryInterface::class),
            $container->get(\App\Module\Employee\Domain\Repository\EmploymentContractRepositoryInterface::class),
            $container->get(\App\Module\Employee\Domain\Repository\EmployeeProfileRepositoryInterface::class),
            $container->has(AbsenceRepositoryInterface::class) ? $container->get(AbsenceRepositoryInterface::class) : null,
            $container->has(AbsenceTypeRepositoryInterface::class) ? $container->get(AbsenceTypeRepositoryInterface::class) : null,
            $container->get(ModuleStateInterface::class),
        );
    },
    \App\Module\Employee\Domain\Service\EmployeeScanServiceInterface::class => \App\Module\Employee\Application\Service\EmployeeScanService::class,
    \App\Module\Employee\Domain\Repository\EmploymentContractRepositoryInterface::class => \App\Module\Employee\Infrastructure\Repository\CycleEmploymentContractRepository::class,
    \App\Module\Employee\Domain\Repository\EmploymentContractAmendmentRepositoryInterface::class => \App\Module\Employee\Infrastructure\Repository\CycleEmploymentContractAmendmentRepository::class,
    \App\Module\Employee\Domain\Repository\HrOrderRepositoryInterface::class => \App\Module\Employee\Infrastructure\Repository\CycleHrOrderRepository::class,
    \App\Module\Employee\Domain\Repository\EmployeeHistoryRepositoryInterface::class => \App\Module\Employee\Infrastructure\Repository\CycleEmployeeHistoryRepository::class,
    \App\Module\Employee\Domain\Service\EmployeeHistoryServiceInterface::class => \App\Module\Employee\Application\Service\EmployeeHistoryService::class,
    \App\Module\Employee\Domain\Service\EmploymentContractServiceInterface::class => \App\Module\Employee\Application\Service\EmploymentContractService::class,
    \App\Module\Employee\Domain\Service\HrOrderServiceInterface::class => \App\Module\Employee\Application\Service\HrOrderService::class,
    \App\Module\Employee\Domain\Repository\EmployeeProfileRepositoryInterface::class => \App\Module\Employee\Infrastructure\Repository\CycleEmployeeProfileRepository::class,
    \App\Module\Employee\Domain\Service\EmployeeProfileServiceInterface::class => \App\Module\Employee\Application\Service\EmployeeProfileService::class,
    \App\Module\Employee\Domain\Repository\StaffPositionRepositoryInterface::class => \App\Module\Employee\Infrastructure\Repository\CycleStaffPositionRepository::class,
    \App\Module\Employee\Domain\Repository\StaffUnitRepositoryInterface::class => \App\Module\Employee\Infrastructure\Repository\CycleStaffUnitRepository::class,
    \App\Module\Employee\Domain\Service\StaffingServiceInterface::class => \App\Module\Employee\Application\Service\StaffingService::class,
    ProductRepositoryInterface::class => CycleProductRepository::class,
    ProductFolderRepositoryInterface::class => CycleProductFolderRepository::class,
    WarehouseRepositoryInterface::class => CycleWarehouseRepository::class,
    StockMovementRepositoryInterface::class => CycleStockMovementRepository::class,
    StockRepositoryInterface::class => CycleStockRepository::class,
    StockReceiptRepositoryInterface::class => CycleStockReceiptRepository::class,
    StockReceiptItemRepositoryInterface::class => CycleStockReceiptItemRepository::class,
    PurchaseRequestRepositoryInterface::class => CyclePurchaseRequestRepository::class,
    PurchaseRequestItemRepositoryInterface::class => CyclePurchaseRequestItemRepository::class,
    PurchaseRequestApprovalRepositoryInterface::class => CyclePurchaseRequestApprovalRepository::class,
    PurchaseBatchRepositoryInterface::class => CyclePurchaseBatchRepository::class,
    PurchaseBatchItemRepositoryInterface::class => CyclePurchaseBatchItemRepository::class,
    PurchaseBatchRequestRepositoryInterface::class => CyclePurchaseBatchRequestRepository::class,
    ProductServiceInterface::class => ProductService::class,
    ProductFolderService::class => ProductFolderService::class,
    WarehouseServiceInterface::class => WarehouseService::class,
    InventoryValuationCalculator::class => InventoryValuationCalculator::class,
    StockCalculator::class => StockCalculator::class,
    StockServiceInterface::class => StockService::class,
    StockReceiptServiceInterface::class => StockReceiptService::class,
    InventoryServiceInterface::class => InventoryService::class,
    PurchaseRequestServiceInterface::class => PurchaseRequestService::class,
    PurchaseBatchPdfRendererInterface::class => PurchaseBatchPdfRenderer::class,
    PurchaseBatchEmailSenderInterface::class => static function (ContainerInterface $container): PurchaseBatchEmailSenderInterface {
        /** @var MailerInterface $mailer */
        $mailer = $container->get(MailerInterface::class);
        $from = getenv('MAILER_FROM_ADDRESS');

        return new PurchaseBatchEmailSender(
            $mailer,
            $from === false || trim($from) === '' ? 'finik@localhost' : $from,
        );
    },
    PurchaseBatchServiceInterface::class => PurchaseBatchService::class,
    EmployeeServiceInterface::class => EmployeeService::class,
    PayrollServiceInterface::class => PayrollService::class,
    PayrollPayoutServiceInterface::class => PayrollPayoutService::class,
    PayrollDebtServiceInterface::class => PayrollDebtService::class,
    PayrollDefaultNdflPayerSynchronizerInterface::class => PayrollDefaultNdflPayerSynchronizer::class,
    PayrollEmployeeHistoryServiceInterface::class => PayrollEmployeeHistoryService::class,
    PayrollSalaryChangeRecalculatorInterface::class => PayrollSalaryChangeRecalculator::class,
    PayrollSalaryStaleDetectorInterface::class => PayrollSalaryStaleDetector::class,
    InvoiceRepositoryInterface::class => CycleInvoiceRepository::class,
    InvoiceItemRepositoryInterface::class => CycleInvoiceItemRepository::class,
    InvoicePaymentRepositoryInterface::class => CycleInvoicePaymentRepository::class,
    InvoiceServiceInterface::class => InvoiceService::class,
    InvoiceItemServiceInterface::class => InvoiceItemService::class,
    InvoicePaymentLinkNotifier::class => static function (ContainerInterface $container): InvoicePaymentLinkNotifier {
        $baseUrl = getenv('APP_PUBLIC_BASE_URL');

        return new InvoicePaymentLinkNotifier(
            $container->get(NotificationServiceInterface::class),
            $baseUrl === false || trim($baseUrl) === '' ? 'http://localhost:8080' : $baseUrl,
        );
    },
    ScheduledPaymentRepositoryInterface::class => CycleScheduledPaymentRepository::class,
    ScheduledPaymentServiceInterface::class => ScheduledPaymentService::class,
    CategorizationRuleRepositoryInterface::class => CycleCategorizationRuleRepository::class,
    CategorizationServiceInterface::class => CategorizationService::class,
    AutoCategorizationServiceInterface::class => AutoCategorizationService::class,
    RecurringRuleRepositoryInterface::class => CycleRecurringRuleRepository::class,
    RecurringServiceInterface::class => RecurringService::class,
    PdfGeneratorInterface::class => static function (ContainerInterface $c): PdfGeneratorInterface {
        // PDF печатается из активного пользовательского/встроенного шаблона (DOCX/XLSX/HTML) через mPDF.
        return new MpdfPdfGenerator(
            $c->get(DocumentTemplateServiceInterface::class),
            $c->get(TemplateStorageInterface::class),
            $c->get(TemplateRendererInterface::class),
            $c->get(PlaceholderValuesBuilder::class),
        );
    },
    DocumentTemplateRepositoryInterface::class => CycleDocumentTemplateRepository::class,
    DocumentTemplateServiceInterface::class => DocumentTemplateService::class,
    DefaultDocumentTemplateInstaller::class => DefaultDocumentTemplateInstaller::class,
    PlaceholderCatalogInterface::class => DocumentPlaceholderCatalog::class,
    OfficeXmlPlaceholderReplacer::class => OfficeXmlPlaceholderReplacer::class,
    OfficeTemplateInspector::class => OfficeTemplateInspector::class,
    OfficeTemplateRenderer::class => OfficeTemplateRenderer::class,
    HtmlTemplateSanitizer::class => HtmlTemplateSanitizer::class,
    HtmlTemplateInspector::class => HtmlTemplateInspector::class,
    HtmlTemplateRenderer::class => HtmlTemplateRenderer::class,
    TemplateInspectorInterface::class => TemplateInspector::class,
    TemplateRendererInterface::class => TemplateRenderer::class,
    TemplateStorageInterface::class => static function (): TemplateStorageInterface {
        $path = getenv('DOCUMENT_TEMPLATE_STORAGE_PATH');

        return new LocalTemplateStorage(
            $path === false || trim($path) === '' ? '/data/document-templates' : $path,
        );
    },
    PartyRequisitesProviderInterface::class => RepositoryPartyRequisitesProvider::class,
    QrCodeGenerator::class => QrCodeGenerator::class,
    PlaceholderValuesBuilder::class => static function (ContainerInterface $c): PlaceholderValuesBuilder {
        return new PlaceholderValuesBuilder(
            $c->get(ContractRepositoryInterface::class),
            $c->get(InvoiceRepositoryInterface::class),
            $c->get(InvoiceItemRepositoryInterface::class),
            $c->get(PartyRequisitesProviderInterface::class),
            $c->get(ProductRepositoryInterface::class),
            $c->get(QrCodeGenerator::class),
            $c->get(SettingsServiceInterface::class),
        );
    },
    NotificationRepositoryInterface::class => CycleNotificationRepository::class,
    NotificationReadRepositoryInterface::class => CycleNotificationReadRepository::class,
    NotificationRuleRepositoryInterface::class => CycleNotificationRuleRepository::class,
    NotificationServiceInterface::class => NotificationService::class,
    NotificationRuleServiceInterface::class => NotificationRuleService::class,
    NotificationScanServiceInterface::class => NotificationScanService::class,
    NotificationMessageFactory::class => NotificationMessageFactory::class,
    MailerInterface::class => static function (): MailerInterface {
        $dsn = getenv('MAILER_DSN');
        $dsn = $dsn === false || trim($dsn) === '' ? 'null://null' : $dsn;

        return new Mailer(Transport::fromDsn($dsn));
    },
    EmailChannel::class => static function (ContainerInterface $container): EmailChannel {
        /** @var MailerInterface $mailer */
        $mailer = $container->get(MailerInterface::class);
        $from = getenv('MAILER_FROM_ADDRESS');

        return new EmailChannel(
            $mailer,
            $from === false || trim($from) === '' ? 'finik@localhost' : $from,
        );
    },
    TelegramChannel::class => static function (ContainerInterface $container): TelegramChannel {
        /** @var ClientInterface $client */
        $client = $container->get(ClientInterface::class);
        /** @var RequestFactoryInterface $requestFactory */
        $requestFactory = $container->get(RequestFactoryInterface::class);
        /** @var StreamFactoryInterface $streamFactory */
        $streamFactory = $container->get(StreamFactoryInterface::class);
        $token = getenv('TELEGRAM_BOT_TOKEN');

        return new TelegramChannel(
            $client,
            $requestFactory,
            $streamFactory,
            $token === false ? '' : $token,
        );
    },
    WebhookChannel::class => static function (ContainerInterface $container): WebhookChannel {
        /** @var ClientInterface $client */
        $client = $container->get(ClientInterface::class);
        /** @var RequestFactoryInterface $requestFactory */
        $requestFactory = $container->get(RequestFactoryInterface::class);
        /** @var StreamFactoryInterface $streamFactory */
        $streamFactory = $container->get(StreamFactoryInterface::class);
        $url = getenv('NOTIFICATION_WEBHOOK_URL');

        return new WebhookChannel(
            $client,
            $requestFactory,
            $streamFactory,
            $url === false ? '' : $url,
        );
    },
    InAppChannel::class => InAppChannel::class,
    NotificationProcessorInterface::class => static function (ContainerInterface $container): NotificationProcessorInterface {
        /** @var NotificationRepositoryInterface $notifications */
        $notifications = $container->get(NotificationRepositoryInterface::class);

        return new NotificationProcessor($notifications, [
            $container->get(InAppChannel::class),
            $container->get(EmailChannel::class),
            $container->get(TelegramChannel::class),
            $container->get(WebhookChannel::class),
        ]);
    },
    AttachmentRepositoryInterface::class => CycleAttachmentRepository::class,
    AttachmentServiceInterface::class => AttachmentService::class,
    AttachmentTargetResolverInterface::class => RepositoryAttachmentTargetResolver::class,
    StorageInterface::class => static function (): StorageInterface {
        $path = getenv('ATTACHMENT_STORAGE_PATH');

        return new LocalStorage($path === false || trim($path) === '' ? '/data/attachments' : $path);
    },
    ImportSessionRepositoryInterface::class => CycleImportSessionRepository::class,
    ImportRowFingerprintRepositoryInterface::class => CycleImportRowFingerprintRepository::class,
    ImportServiceInterface::class => ImportService::class,
    ImportParserInterface::class => CsvParser::class,
    CsvParser::class => static fn(): CsvParser => new CsvParser(),
    ImportStorageInterface::class => static function (): ImportStorageInterface {
        $path = getenv('IMPORT_STORAGE_PATH');

        return new LocalImportStorage($path === false || trim($path) === '' ? '/data/imports' : $path);
    },
    // Порядок важен: специализированные форматы (Клиент-Банк, банковская
    // выписка) проверяются ДО универсальных CSV/XLSX.
    ImportParserRegistry::class => static function (): ImportParserRegistry {
        return new ImportParserRegistry(
            new ClientBankExchangeParser(),
            new BankStatementXlsxParser(),
            new XlsxParser(),
            new CsvParser(),
        );
    },
    BudgetPlanRepositoryInterface::class => CycleBudgetPlanRepository::class,
    CurrencyRateRepositoryInterface::class => CycleCurrencyRateRepository::class,
    CurrencyRepositoryInterface::class => CycleCurrencyRepository::class,
    CurrencyServiceInterface::class => CurrencyService::class,

    // Пользовательские поля (общие определения + значения по сущностям).
    CustomFieldDefinitionRepositoryInterface::class => CycleCustomFieldDefinitionRepository::class,
    DealCustomFieldValueRepositoryInterface::class => CycleDealCustomFieldValueRepository::class,
    ContactCustomFieldValueRepositoryInterface::class => CycleContactCustomFieldValueRepository::class,
    CounterpartyCustomFieldValueRepositoryInterface::class => CycleCounterpartyCustomFieldValueRepository::class,
    CustomFieldReferenceValidatorInterface::class => CycleCustomFieldReferenceValidator::class,
    CustomFieldServiceInterface::class => CustomFieldService::class,
    // Deal (CRM «Сделки»): справочники, сделки и лента активности.
    DealRepositoryInterface::class => CycleDealRepository::class,
    DealPipelineRepositoryInterface::class => CycleDealPipelineRepository::class,
    DealStageRepositoryInterface::class => CycleDealStageRepository::class,
    DealTypeRepositoryInterface::class => CycleDealTypeRepository::class,
    DealTagRepositoryInterface::class => CycleDealTagRepository::class,
    DealTagLinkRepositoryInterface::class => CycleDealTagLinkRepository::class,
    DealCommentRepositoryInterface::class => CycleDealCommentRepository::class,
    DealContactRepositoryInterface::class => CycleDealContactRepository::class,
    DealServiceInterface::class => DealService::class,
    DealAccessServiceInterface::class => DealAccessService::class,
    DealCustomFieldServiceInterface::class => DealCustomFieldService::class,
    DealPaymentServiceInterface::class => DealPaymentService::class,
    DealPipelineServiceInterface::class => DealPipelineService::class,
    DealStageServiceInterface::class => DealStageService::class,
    DealTypeServiceInterface::class => DealTypeService::class,
    DealTagServiceInterface::class => DealTagService::class,
    DealItemServiceInterface::class => DealItemService::class,
    DealStockServiceInterface::class => DealStockService::class,
    DealItemRepositoryInterface::class => CycleDealItemRepository::class,
    DealBulkServiceInterface::class => DealBulkService::class,
    DealActivityServiceInterface::class => DealActivityService::class,
    DealCurrencyConverterInterface::class => DealCurrencyConverter::class,
    DealDocumentServiceInterface::class => DealDocumentService::class,
    DealExportServiceInterface::class => DealExportService::class,
    DealImportServiceInterface::class => DealImportService::class,
    DealAutomationServiceInterface::class => static function (
        ContainerInterface $container,
    ) use ($params): DealAutomationServiceInterface {
        return new DealAutomationService(
            $container->get(DealRepositoryInterface::class),
            $container->get(DealPipelineRepositoryInterface::class),
            $container->get(InvoiceRepositoryInterface::class),
            $container->get(DealServiceInterface::class),
            $container->get(SettingsServiceInterface::class),
            $container->get(AuditServiceInterface::class),
            $container->get(\Psr\Log\LoggerInterface::class),
            (bool) ($params['crm']['auto_close']['enabled'] ?? false),
        );
    },
    DealPaymentListener::class => DealPaymentListener::class,

    // Accounting (двойная запись): план счетов, проводки, периоды, правила.
    AccountRepositoryInterface::class => CycleAccountRepository::class,
    AccountingEntryRepositoryInterface::class => CycleAccountingEntryRepository::class,
    AccountingPeriodRepositoryInterface::class => CycleAccountingPeriodRepository::class,
    AccountingRuleRepositoryInterface::class => CycleAccountingRuleRepository::class,
    AccountServiceInterface::class => AccountService::class,
    PostingServiceInterface::class => PostingService::class,
    AccountingPeriodServiceInterface::class => AccountingPeriodService::class,
    AccountingRuleServiceInterface::class => AccountingRuleService::class,
    TrialBalanceRepositoryInterface::class => CycleTrialBalanceRepository::class,
    TrialBalanceServiceInterface::class => TrialBalanceService::class,
    InvoiceAccountingListener::class => InvoiceAccountingListener::class,
    DealAccountingListener::class => DealAccountingListener::class,
    VatServiceInterface::class => VatService::class,
    VatInvoiceRepositoryInterface::class => CycleVatInvoiceRepository::class,
    VatInvoiceServiceInterface::class => VatInvoiceService::class,
    VatRetroAnalyzer::class => VatRetroAnalyzer::class,
    VatRetroServiceInterface::class => VatRetroService::class,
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
        $root = dirname(__DIR__, 3);
        $migrationsDirectories = array_values(array_filter(
            glob($root . '/src/Module/*/Migration', GLOB_ONLYDIR) ?: [],
        ));

        $generatedFile = $root . '/config/migrations.generated.php';
        $generated = is_file($generatedFile) ? require $generatedFile : [];
        foreach (is_array($generated) ? $generated : [] as $relativeDirectory) {
            if (!is_string($relativeDirectory) || $relativeDirectory === '') {
                continue;
            }
            $absolute = $root . '/' . ltrim($relativeDirectory, '/');
            if (is_dir($absolute)) {
                $migrationsDirectories[] = $absolute;
            }
        }

        $migrationsDirectories[] = $root . '/migrations';

        return new HealthService(
            $provider->database('default'),
            'migration',
            $migrationsDirectories,
        );
    },
    ClientInterface::class => CurlHttpClient::class,
    // Модуль DaData: подсказки контрагентов и очистка реквизитов.
    DaDataSettingsServiceInterface::class => DaDataSettingsService::class,
    DaDataClientInterface::class => static function (ContainerInterface $container): DaDataClientInterface {
        if (Environment::isTest()) {
            /** @var DaDataClientInterface $stub */
            $stub = $container->get(DaDataStub::class);

            return $stub;
        }

        return new DaDataClient(
            $container->get(ClientInterface::class),
            $container->get(RequestFactoryInterface::class),
            $container->get(DaDataSettingsServiceInterface::class),
        );
    },
    // Мастер-ключ шифрования секретов: канонический CREDENTIALS_MASTER_KEY,
    // deprecated fallback BANK_CREDENTIALS_MASTER_KEY и исторический
    // APP_MASTER_KEY — старые установки продолжают работать без перенастройки.
    // Модуль MoyskladImport: импорт справочников и документов из МойСклад.
    MoyskladSettingsServiceInterface::class => MoyskladSettingsService::class,
    MoyskladImportMapRepositoryInterface::class => CycleMoyskladImportMapRepository::class,
    MoyskladFileLogger::class => static fn(): MoyskladFileLogger => new MoyskladFileLogger(),
    MoyskladClientInterface::class => static function (ContainerInterface $container): MoyskladClientInterface {
        return new MoyskladClient(
            $container->get(ClientInterface::class),
            $container->get(RequestFactoryInterface::class),
            $container->get(MoyskladSettingsServiceInterface::class),
            $container->get(MoyskladFileLogger::class),
        );
    },
    MoyskladCounterpartyMapper::class => MoyskladCounterpartyMapper::class,
    MoyskladImportServiceInterface::class => static function (ContainerInterface $container): MoyskladImportServiceInterface {
        return new MoyskladImportService(
            $container->get(MoyskladClientInterface::class),
            $container->get(MoyskladCounterpartyMapper::class),
            $container->get(MoyskladImportMapRepositoryInterface::class),
            $container->get(\App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface::class),
            $container->get(\App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface::class),
            $container->get(MoyskladFileLogger::class),
            new \App\Module\MoyskladImport\Application\Mapper\MoyskladCatalogMapper(),
            $container->get(\App\Module\LegalEntity\Domain\Service\LegalEntityServiceInterface::class),
            $container->get(\App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface::class),
            $container->get(\App\Module\Inventory\Domain\Service\ProductServiceInterface::class),
            $container->get(\App\Module\Inventory\Domain\Repository\ProductRepositoryInterface::class),
            $container->get(\App\Module\Payroll\Domain\Service\EmployeeServiceInterface::class),
            $container->get(\App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface::class),
            $container->get(\App\Module\Contract\Domain\Service\ContractServiceInterface::class),
            $container->get(\App\Module\Contract\Domain\Repository\ContractRepositoryInterface::class),
            $container->get(\App\Module\Project\Domain\Service\ProjectServiceInterface::class),
            $container->get(\App\Module\Project\Domain\Repository\ProjectRepositoryInterface::class),
            $container->get(\App\Module\Auth\Domain\Repository\UserRepositoryInterface::class),
            new \App\Module\MoyskladImport\Application\Mapper\MoyskladDocumentMapper(),
            $container->get(\App\Module\Invoice\Domain\Service\InvoiceServiceInterface::class),
            $container->get(\App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface::class),
            $container->get(\App\Module\Transaction\Domain\Service\TransactionServiceInterface::class),
            $container->get(\App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface::class),
            $container->get(\App\Module\Wallet\Domain\Repository\WalletRepositoryInterface::class),
            $container->get(\App\Module\Currency\Domain\Service\CurrencyServiceInterface::class),
        );
    },
    SecretBox::class => static function (): SecretBox {
        $masterKey = getenv('CREDENTIALS_MASTER_KEY');
        if ($masterKey === false || trim($masterKey) === '') {
            $masterKey = getenv('BANK_CREDENTIALS_MASTER_KEY');
        }
        if ($masterKey === false || trim($masterKey) === '') {
            $masterKey = getenv('APP_MASTER_KEY');
        }
        if ($masterKey === false || trim($masterKey) === '') {
            $masterKey = '';
        }

        return new SecretBox($masterKey !== '' ? (string) $masterKey : null);
    },
    BankCredentialService::class => static function (): BankCredentialService {
        $masterKey = getenv('CREDENTIALS_MASTER_KEY');
        if ($masterKey === false || trim($masterKey) === '') {
            $masterKey = getenv('BANK_CREDENTIALS_MASTER_KEY');
        }
        if ($masterKey === false || trim($masterKey) === '') {
            $masterKey = getenv('APP_MASTER_KEY');
        }
        if ($masterKey === false || trim($masterKey) === '') {
            $masterKey = '';
        }

        // в тестах ключ берётся из окружения (tests/prepare-db.sh
        // или .env.test), а не захардкожен в коде. Без ключа сервис бросает
        // MissingMasterKeyException при первой операции с учётными данными.
        return new BankCredentialService($masterKey !== '' ? (string) $masterKey : null);
    },
    // Модуль Bot: репозитории привязок, настройки и транспорт мессенджеров.
    // SecretBox — общий мастер-ключ шифрования секретов (CREDENTIALS_MASTER_KEY
    // с fallback на deprecated BANK_CREDENTIALS_MASTER_KEY и APP_MASTER_KEY).
    BotUserLinkRepositoryInterface::class => CycleBotUserLinkRepository::class,
    BotLinkCodeRepositoryInterface::class => CycleBotLinkCodeRepository::class,
    BotProcessedUpdateRepositoryInterface::class => CycleBotProcessedUpdateRepository::class,
    BotSettingsServiceInterface::class => BotSettingsService::class,
    BotOperationExecutorInterface::class => BotOperationExecutor::class,
    BotServiceInterface::class => BotService::class,
    BotProviderRegistry::class => static function (ContainerInterface $container): BotProviderRegistry {
        /** @var \App\Module\Bot\Infrastructure\Provider\TelegramBotProvider $telegram */
        $telegram = $container->get(TelegramBotProvider::class);
        /** @var \App\Module\Bot\Infrastructure\Provider\MaxBotProvider $max */
        $max = $container->get(MaxBotProvider::class);

        return new BotProviderRegistry($telegram, $max);
    },
    // Модуль CrmAutomation: правила автоматизации CRM, справочник действий,
    // журнал срабатываний, run-once, черновики и webhook-доставки.
    CrmAutomationRuleRepositoryInterface::class => CycleCrmAutomationRuleRepository::class,
    CrmAutomationActionTypeRepositoryInterface::class => CycleCrmAutomationActionTypeRepository::class,
    CrmAutomationLogRepositoryInterface::class => CycleCrmAutomationLogRepository::class,
    CrmAutomationRunOnceRepositoryInterface::class => CycleCrmAutomationRunOnceRepository::class,
    CrmAutomationDraftRepositoryInterface::class => CycleCrmAutomationDraftRepository::class,
    CrmAutomationWebhookDeliveryRepositoryInterface::class => CycleCrmAutomationWebhookDeliveryRepository::class,
    ActionTypeRegistryInterface::class => CrmAutomationActionTypeRegistry::class,
    ActionTypeSyncServiceInterface::class => CrmAutomationActionTypeSyncService::class,
    CustomFieldDefinitionProviderInterface::class => EntityCustomFieldDefinitionProvider::class,
    CrmAutomationFieldCatalog::class => CrmAutomationFieldCatalog::class,
    CrmAutomationRuleServiceInterface::class => CrmAutomationRuleService::class,
    CrmAutomationEventListener::class => CrmAutomationEventListener::class,
    CrmAutomationIdempotencyRepositoryInterface::class => CycleCrmAutomationIdempotencyRepository::class,
    CrmAutomationScheduleRunRepositoryInterface::class => CycleCrmAutomationScheduleRunRepository::class,
    ConditionEngineInterface::class => ConditionEngine::class,
    ActionValidatorInterface::class => ActionValidator::class,
    ActionExecutorInterface::class => ActionExecutor::class,
    OutboundUrlValidatorInterface::class => OutboundUrlValidator::class,
    CrmAutomationOutboundClientInterface::class => SafeHttpClient::class,
    CrmAutomationWebhookPresetProviderInterface::class => SettingsWebhookPresetProvider::class,
    CrmAutomationMetricsRegistry::class => [
        '__construct()' => [TagReference::to('crm-automation-metrics')],
    ],
    CrmAutomationMetricsRegistryInterface::class => CrmAutomationMetricsRegistry::class,
    CrmAutomationEntityGatewayInterface::class => CrmAutomationEntityGateway::class,
    CrmAutomationExecutionServiceInterface::class => CrmAutomationExecutionService::class,
    CrmAutomationSchedulerInterface::class => CrmAutomationScheduler::class,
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

        // Модульбанк регистрируется во всех окружениях (в тестах тоже —
        // понадобится unit-прогон и проверка списка провайдеров).
        /** @var \App\Module\Bank\Domain\Service\BankProviderInterface $modulbank */
        $modulbank = $container->get(ModulbankBankProvider::class);
        $providers[] = $modulbank;

        return new BankProviderRegistry(...$providers);
    },

    // DocumentFlow
    DocumentNumberingSettingRepositoryInterface::class => CycleDocumentNumberingSettingRepository::class,
    DocumentNumberingCounterRepositoryInterface::class => CycleDocumentNumberingCounterRepository::class,
    DocumentNumberingServiceInterface::class => DocumentNumberingService::class,
    DocumentRepositoryInterface::class => CycleDocumentRepository::class,
    DocumentRequirementRepositoryInterface::class => CycleDocumentRequirementRepository::class,
    DocumentAttachmentGuardInterface::class => AttachmentDocumentGuard::class,
    DocumentServiceInterface::class => DocumentService::class,
    DocumentRegistryServiceInterface::class => DocumentRegistryService::class,
    DocumentControlServiceInterface::class => DocumentControlService::class,

    // Task
    App\Module\Task\Domain\Repository\TaskRepositoryInterface::class => App\Module\Task\Infrastructure\Repository\CycleTaskRepository::class,
    App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface::class => App\Module\Task\Infrastructure\Repository\CycleTaskTypeRepository::class,
    App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface::class => App\Module\Task\Infrastructure\Repository\CycleTaskWorkspaceRepository::class,
    App\Module\Task\Domain\Repository\TaskStageRepositoryInterface::class => App\Module\Task\Infrastructure\Repository\CycleTaskStageRepository::class,
    App\Module\Task\Domain\Repository\TaskAssigneeRepositoryInterface::class => App\Module\Task\Infrastructure\Repository\CycleTaskAssigneeRepository::class,
    App\Module\Task\Domain\Repository\TaskObserverRepositoryInterface::class => App\Module\Task\Infrastructure\Repository\CycleTaskObserverRepository::class,
    App\Module\Task\Domain\Service\TaskServiceInterface::class => App\Module\Task\Application\Service\TaskService::class,
    App\Module\Task\Domain\Service\TaskTypeServiceInterface::class => App\Module\Task\Application\Service\TaskTypeService::class,
    App\Module\Task\Domain\Service\TaskWorkspaceServiceInterface::class => App\Module\Task\Application\Service\TaskWorkspaceService::class,
    App\Module\Task\Domain\Service\TaskStageServiceInterface::class => App\Module\Task\Application\Service\TaskStageService::class,
    App\Module\Task\Domain\Service\TaskBoardServiceInterface::class => App\Module\Task\Application\Service\TaskBoardService::class,
    App\Module\Task\Domain\Service\TaskControlServiceInterface::class => App\Module\Task\Application\Service\TaskControlService::class,
    DepartmentRepositoryInterface::class => CycleDepartmentRepository::class,
    DepartmentServiceInterface::class => DepartmentService::class,
    FundRepositoryInterface::class => CycleFundRepository::class,
    FundAllocationRepositoryInterface::class => CycleFundAllocationRepository::class,
    FundServiceInterface::class => FundService::class,
    FundBalanceCalculator::class => FundBalanceCalculator::class,
    App\Module\TransactionTemplate\Domain\Repository\TransactionTemplateRepositoryInterface::class => App\Module\TransactionTemplate\Infrastructure\Repository\CycleTransactionTemplateRepository::class,
    App\Module\TransactionTemplate\Application\Service\TransactionTemplateServiceInterface::class => App\Module\TransactionTemplate\Application\Service\TransactionTemplateService::class,

    // Tax
    App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface::class => App\Module\Tax\Infrastructure\Repository\CycleTaxProfileRepository::class,
    App\Module\Tax\Domain\Repository\TaxObligationRepositoryInterface::class => App\Module\Tax\Infrastructure\Repository\CycleTaxObligationRepository::class,
    App\Module\Tax\Domain\Repository\TaxCalendarRuleRepositoryInterface::class => App\Module\Tax\Infrastructure\Repository\CycleTaxCalendarRuleRepository::class,
    App\Module\Tax\Domain\Service\TaxCalendarServiceInterface::class => App\Module\Tax\Application\Service\TaxCalendarService::class,
    App\Module\Tax\Application\Service\TaxServiceInterface::class => App\Module\Tax\Application\Service\TaxService::class,
    App\Module\Tax\Domain\Service\TaxProfileServiceInterface::class => App\Module\Tax\Application\Service\TaxProfileService::class,

    // Approval
    App\Module\Approval\Domain\Repository\ApprovalRequestRepositoryInterface::class => App\Module\Approval\Infrastructure\Repository\CycleApprovalRequestRepository::class,
    App\Module\Approval\Domain\Repository\ApprovalRuleRepositoryInterface::class => App\Module\Approval\Infrastructure\Repository\CycleApprovalRuleRepository::class,
    App\Module\Approval\Application\Service\ApprovalServiceInterface::class => App\Module\Approval\Application\Service\ApprovalService::class,

    // 1C (CommerceML)
    App\Module\Job\OneC\Domain\Service\OneCImportServiceInterface::class => App\Module\Job\OneC\Application\Service\OneCImportService::class,
    App\Module\Job\OneC\Domain\Service\OneCExportServiceInterface::class => App\Module\Job\OneC\Application\Service\OneCExportService::class,
    OneCBuhExportServiceInterface::class => OneCBuhExportService::class,
    OneCDealExportServiceInterface::class => OneCDealExportService::class,
    OneCDealImportServiceInterface::class => OneCDealImportService::class,
    OneCAccountingExportServiceInterface::class => OneCAccountingExportService::class,
    DealCommerceMlFormatter::class => static fn(): DealCommerceMlFormatter => new DealCommerceMlFormatter(),
    AccountingCommerceMlFormatter::class => static fn(): AccountingCommerceMlFormatter => new AccountingCommerceMlFormatter(),
    DealCommerceMlParser::class => static fn(): DealCommerceMlParser => new DealCommerceMlParser(),

    // Project
    ProjectRepositoryInterface::class => CycleProjectRepository::class,
    ProjectMemberRepositoryInterface::class => CycleProjectMemberRepository::class,
    ProjectServiceInterface::class => ProjectService::class,
    ProjectAccessServiceInterface::class => ProjectService::class,

    // LegalEntity (группа компаний)
    LegalEntityRepositoryInterface::class => CycleLegalEntityRepository::class,
    LegalEntityAccessRepositoryInterface::class => CycleLegalEntityAccessRepository::class,
    LegalEntityRequisiteRepositoryInterface::class => CycleLegalEntityRequisiteRepository::class,
    LegalEntityRequisiteServiceInterface::class => LegalEntityRequisiteService::class,
    LegalEntityServiceInterface::class => LegalEntityService::class,
    LegalEntityAccessServiceInterface::class => LegalEntityService::class,

    // PaymentRequest
    PaymentRequestRepositoryInterface::class => CyclePaymentRequestRepository::class,
    PaymentRequestApprovalRepositoryInterface::class => CyclePaymentRequestApprovalRepository::class,
    ApprovalRouteRepositoryInterface::class => CycleApprovalRouteRepository::class,
    ApprovalRouteResolverInterface::class => ApprovalRouteResolver::class,
    ApprovalRouteServiceInterface::class => ApprovalRouteService::class,
    PaymentRequestServiceInterface::class => PaymentRequestService::class,

    // PaymentRequest — внешнее согласование по одноразовому токену
    ApprovalTokenRepositoryInterface::class => CycleApprovalTokenRepository::class,
    ApprovalTokenServiceInterface::class => ApprovalTokenService::class,
    ExternalApprovalServiceInterface::class => ExternalApprovalService::class,

    // PaymentExecution — передача согласованных заявок «на исполнение» в банк (P3)
    PaymentSubmissionRepositoryInterface::class => CyclePaymentSubmissionRepository::class,
    PaymentExportRepositoryInterface::class => CyclePaymentExportRepository::class,
    PaymentChannelRegistry::class => static function (ContainerInterface $container): PaymentChannelRegistry {
        return new PaymentChannelRegistry(
            $container->get(FileExportChannel::class),
            $container->get(BankApiChannel::class),
            $container->get(PaymentExecutionWebhookChannel::class),
        );
    },
    PaymentExecutionServiceInterface::class => PaymentExecutionService::class,
    BankWebhookSecretServiceInterface::class => BankWebhookSecretService::class,
    OneCClientBankExchangeFormatter::class => static fn(): OneCClientBankExchangeFormatter => new OneCClientBankExchangeFormatter(),
    EnterpriseDataFormatter::class => static fn(): EnterpriseDataFormatter => new EnterpriseDataFormatter(),
    OneCFormatRegistry::class => OneCFormatRegistryImpl::class,
    FileExportChannel::class => static fn(ContainerInterface $container): FileExportChannel => new FileExportChannel(
        $container->get(OneCClientBankExchangeFormatter::class),
    ),
    BankApiChannel::class => static fn(ContainerInterface $container): BankApiChannel => new BankApiChannel(
        $container->get(BankProviderRegistry::class),
        $container->get(BankConnectionServiceInterface::class),
    ),
    PaymentExecutionWebhookChannel::class => static fn(): PaymentExecutionWebhookChannel => new PaymentExecutionWebhookChannel(),
    PaymentExecutionController::class => static function (ContainerInterface $container): PaymentExecutionController {
        return new PaymentExecutionController(
            $container->get(PaymentExecutionServiceInterface::class),
            $container->get(PaymentExportRepositoryInterface::class),
            $container->get(PaymentSubmissionPresenter::class),
            $container->get(ResponseFactory::class),
            $container->get(ResponseFactoryInterface::class),
            $container->get(SettingsServiceInterface::class),
        );
    },
    BankWebhookController::class => static function (ContainerInterface $container): BankWebhookController {
        return new BankWebhookController(
            $container->get(PaymentSubmissionRepositoryInterface::class),
            $container->get(BankWebhookSecretServiceInterface::class),
            $container->get(ResponseFactory::class),
        );
    },
    ApprovalNotifier::class => static function (ContainerInterface $container): ApprovalNotifier {
        $baseUrl = getenv('APP_PUBLIC_BASE_URL');

        return new ApprovalNotifier(
            $container->get(ApprovalTokenServiceInterface::class),
            $container->get(NotificationServiceInterface::class),
            $container->get(NotificationMessageFactory::class),
            $container->get(UserRepositoryInterface::class),
            $baseUrl === false || trim($baseUrl) === '' ? 'http://localhost:8080' : $baseUrl,
        );
    },
    ExternalApprovalController::class => static function (ContainerInterface $container): ExternalApprovalController {
        $resources = dirname(__DIR__, 3) . '/resources';

        return new ExternalApprovalController(
            $container->get(ExternalApprovalServiceInterface::class),
            $container->get(UserRepositoryInterface::class),
            new View($resources),
            $container->get(ResponseFactory::class),
            $container->get(ResponseFactoryInterface::class),
            $container->get(ValidatorInterface::class),
        );
    },
    WebhookController::class => static function (ContainerInterface $container): WebhookController {
        $telegramSecret = getenv('TELEGRAM_WEBHOOK_SECRET');
        $maxSecret = getenv('MAX_BOT_TOKEN');

        return new WebhookController(
            $container->get(ExternalApprovalServiceInterface::class),
            $telegramSecret === false ? '' : trim($telegramSecret),
            $maxSecret === false ? '' : trim($maxSecret),
            $container->get(ResponseFactoryInterface::class),
        );
    },
];
