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

use App\Api;
use App\Module\Absence\Api\Controller\AbsenceController;
use App\Module\Absence\Api\Controller\AbsenceTypeController;
use App\Module\Assistant\Api\Controller\AssistantController;
use App\Module\Auth\Api\Controller\AuthController;
use App\Module\Auth\Api\Middleware\LoginRateLimitMiddleware;
use App\Module\Auth\Api\Controller\UserController;
use App\Module\Department\Api\Controller\DepartmentController;
use App\Module\Employee\Api\Controller\EmployeeCalendarController;
use App\Module\Employee\Api\Controller\EmployeeDocumentController;
use App\Module\Employee\Api\Controller\EmployeeHistoryController;
use App\Module\Employee\Api\Controller\EmployeeProfileController;
use App\Module\Employee\Api\Controller\EmploymentContractController;
use App\Module\Employee\Api\Controller\HrOrderController;
use App\Module\Employee\Api\Controller\StaffPositionController;
use App\Module\Employee\Api\Controller\StaffUnitController;
use App\Module\Employee\Api\Controller\StaffingController;
use App\Module\Employee\Api\Controller\EmployeeDocumentKindController;
use App\Module\Fund\Api\Controller\FundController;
use App\Module\Audit\Api\Controller\AuditController;
use App\Module\Audit\Api\Controller\SupervisorLogController;
use App\Module\Attachment\Api\Controller\AttachmentController;
use App\Module\Bot\Api\Controller\BotLinkController;
use App\Module\Bot\Api\Controller\BotSettingsController;
use App\Module\Bot\Api\Controller\BotWebhookController;
use App\Module\Bank\Api\Controller\BankConnectionController;
use App\Module\Bank\Api\Controller\BankCorrespondentController;
use App\Module\Bank\Api\Controller\BankProviderController;
use App\Module\Bank\Api\Controller\BankStatementController;
use App\Module\Idempotency\Api\Middleware\IdempotencyMiddleware;
use App\Module\Budget\Api\Controller\BudgetController;
use App\Module\Categorization\Api\Controller\CategorizationController;
use App\Module\Categorization\Api\Controller\CategorizationRuleController;
use App\Module\Category\Api\Controller\CategoryController;
use App\Module\CrmAutomation\Api\Controller\CrmAutomationActionTypeController;
use App\Module\CrmAutomation\Api\Controller\CrmAutomationDraftController;
use App\Module\CrmAutomation\Api\Controller\CrmAutomationLogController;
use App\Module\CrmAutomation\Api\Controller\CrmAutomationRuleController;
use App\Module\CrmAutomation\Api\Controller\CrmAutomationTemplateController;
use App\Module\DaData\Api\Controller\DaDataSettingsController;
use App\Module\Deal\Api\Controller\DealAccountingController;
use App\Module\Deal\Api\Controller\DealBulkController;
use App\Module\Deal\Api\Controller\DealCommentController;
use App\Module\Deal\Api\Controller\DealController;
use App\Module\Deal\Api\Controller\DealCustomFieldController;
use App\Module\Deal\Api\Controller\DealDocumentController;
use App\Module\Deal\Api\Controller\DealExportController;
use App\Module\Deal\Api\Controller\DealFeedController;
use App\Module\Deal\Api\Controller\DealHistoryController;
use App\Module\Deal\Api\Controller\DealImportController;
use App\Module\Deal\Api\Controller\DealKanbanController;
use App\Module\Deal\Api\Controller\DealPaymentController;
use App\Module\Deal\Api\Controller\DealItemController;
use App\Module\Deal\Api\Controller\DealPipelineController;
use App\Module\Deal\Api\Controller\DealStageController;
use App\Module\Deal\Api\Controller\DealTagController;
use App\Module\Deal\Api\Controller\DealTypeController;
use App\Module\Accounting\Api\Controller\AccountController;
use App\Module\Accounting\Api\Controller\AccountingEntryController;
use App\Module\Accounting\Api\Controller\AccountingPeriodController;
use App\Module\Accounting\Api\Controller\AccountingRuleController;
use App\Module\Accounting\Api\Controller\TrialBalanceController;
use App\Module\Currency\Api\Controller\CurrencyController;
use App\Module\Currency\Api\Controller\CurrencyDirectoryController;
use App\Module\DocumentNumbering\Api\Controller\DocumentNumberingController;
use App\Module\DocumentFlow\Api\Controller\DocumentController;
use App\Module\DocumentTemplate\Api\Controller\DocumentTemplateController;
use App\Module\Export\Api\Controller\ExportController;
use App\Module\Health\Api\Controller\HealthController;
use App\Module\Import\Api\Controller\ImportController;
use App\Module\Job\OneC\Api\Controller\OneCController;
use App\Module\FixedAsset\Api\Controller\FixedAssetController;
use App\Module\Inventory\Api\Controller\InventoryController;
use App\Module\Inventory\Api\Controller\InventoryReportController;
use App\Module\Inventory\Api\Controller\ProductController;
use App\Module\Inventory\Api\Controller\ProductFolderController;
use App\Module\Inventory\Api\Controller\PurchaseBatchController;
use App\Module\Inventory\Api\Controller\PurchaseRequestController;
use App\Module\Inventory\Api\Controller\StockController;
use App\Module\Inventory\Api\Controller\StockReceiptController;
use App\Module\Inventory\Api\Controller\WarehouseController;
use App\Module\Approval\Api\Controller\ApprovalController;
use App\Module\Payroll\Api\Controller\EmployeeController;
use App\Module\Payroll\Api\Controller\BenefitController;
use App\Module\Payroll\Api\Controller\EnforcementController;
use App\Module\Payroll\Api\Controller\NdflReportController;
use App\Module\Payroll\Api\Controller\PayrollAdjustmentController;
use App\Module\Payroll\Api\Controller\PayrollController;
use App\Module\Payroll\Api\Controller\PayrollDebtController;
use App\Module\Payroll\Api\Controller\PayrollEmployeeHistoryController;
use App\Module\Payroll\Api\Controller\PayrollPolicyController;
use App\Module\Payroll\Api\Controller\PayrollProfileController;
use App\Module\Payroll\Api\Controller\ProductionCalendarController;
use App\Module\Payroll\Api\Controller\SeveranceController;
use App\Module\Payroll\Api\Controller\SickLeaveController;
use App\Module\Payroll\Api\Controller\VacationController;
use App\Module\Tax\Api\Controller\TaxController;
use App\Module\Tax\Api\Controller\TaxCalendarController;
use App\Module\Tax\Api\Controller\TaxProfileController;
use App\Module\Tax\Api\Controller\TaxObligationController;
use App\Module\Task\Api\Controller\TaskController;
use App\Module\Task\Api\Controller\TaskStageController;
use App\Module\Task\Api\Controller\TaskTypeController;
use App\Module\Task\Api\Controller\TaskWorkspaceController;
use App\Module\TransactionTemplate\Api\Controller\TransactionTemplateController;
use App\Module\Rbac\Api\Controller\RbacPermissionController;
use App\Module\Rbac\Api\Controller\RbacRoleController;
use App\Module\Report\Api\Controller\ReportController;
use App\Module\Invoice\Api\Controller\InvoiceController;
use App\Module\Invoice\Api\Controller\InvoiceFromDealController;
use App\Module\Invoice\Api\Controller\InvoiceItemController;
use App\Module\Job\Api\Controller\JobController;
use App\Module\LegalEntity\Api\Controller\LegalEntityController;
use App\Module\LegalEntity\Api\Controller\LegalEntityRequisiteController;
use App\Module\Contact\Api\Controller\ContactCommentController;
use App\Module\Contact\Api\Controller\ContactCustomFieldController;
use App\Module\Contact\Api\Controller\ContactController;
use App\Module\Contact\Api\Controller\ContactFeedController;
use App\Module\Counterparty\Api\Controller\CounterpartyController;
use App\Module\Counterparty\Api\Controller\CounterpartyCustomFieldController;
use App\Module\Counterparty\Api\Controller\CounterpartyRequisiteController;
use App\Module\Contract\Api\Controller\ContractController;
use App\Module\Notification\Api\Controller\NotificationController;
use App\Module\Notification\Api\Controller\NotificationRuleController;
use App\Module\PaymentSchedule\Api\Controller\PaymentCalendarController;
use App\Module\PaymentSchedule\Api\Controller\ScheduledPaymentController;
use App\Module\Recurring\Api\Controller\RecurringController;
use App\Module\Project\Api\Controller\ProjectController;
use App\Module\PaymentRequest\Api\Controller\ApprovalRouteController;
use App\Module\PaymentRequest\Api\Controller\ExternalApprovalController;
use App\Module\PaymentExecution\Api\Controller\BankWebhookController;
use App\Module\PaymentExecution\Api\Controller\PaymentExecutionController;
use App\Module\PaymentRequest\Api\Controller\PaymentRequestController;
use App\Module\PaymentRequest\Api\Controller\WebhookController;
use App\Module\Module\Api\Controller\ModuleController;
use App\Module\Settings\Api\Controller\SecurityController;
use App\Module\Settings\Api\Controller\SettingsController;
use App\Module\Transaction\Api\Controller\TransactionController;
use App\Module\Vat\Api\Controller\VatInvoiceController;
use App\Module\Vat\Api\Controller\VatRetroController;
use App\Module\Wallet\Api\Controller\WalletController;
use Yiisoft\DataResponse\Middleware\FormatDataResponseAsHtml;
use Yiisoft\DataResponse\Middleware\FormatDataResponseAsJson;
use Yiisoft\Router\Group;
use Yiisoft\Router\Route;
use Yiisoft\Swagger\Action\SwaggerJson;
use Yiisoft\Swagger\Action\SwaggerUi;

/**
 * @var array $params
 */

return [
    Route::get('/')->action(Api\IndexAction::class)->name('app/index'),

    Route::get('/health')
        ->action([HealthController::class, 'health'])
        ->name('health/index'),
    Route::get('/ready')
        ->action([HealthController::class, 'ready'])
        ->name('health/ready'),

    Route::post('/1c/import')
        ->middleware(IdempotencyMiddleware::class)
        ->action([OneCController::class, 'import'])
        ->name('onec/import'),
    Route::get('/1c/export')
        ->action([OneCController::class, 'export'])
        ->name('onec/export'),
    Route::post('/1c/sync')
        ->middleware(IdempotencyMiddleware::class)
        ->action([OneCController::class, 'sync'])
        ->name('onec/sync'),
    Route::get('/1c/export/enterprise-data')
        ->action([OneCController::class, 'enterpriseData'])
        ->name('onec/enterprise-data'),
    Route::get('/1c/export/client-bank')
        ->action([OneCController::class, 'clientBank'])
        ->name('onec/client-bank'),
    Route::post('/1c/push/{target}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([OneCController::class, 'push'])
        ->name('onec/push'),

    Route::get('/1c/export/deals')
        ->action([OneCController::class, 'exportDeals'])
        ->name('onec/export-deals'),
    Route::post('/1c/import/deals')
        ->middleware(IdempotencyMiddleware::class)
        ->action([OneCController::class, 'importDeals'])
        ->name('onec/import-deals'),
    Route::get('/1c/export/accounting')
        ->action([OneCController::class, 'exportAccounting'])
        ->name('onec/export-accounting'),

    Route::post('/auth/tokens')
        ->middleware(LoginRateLimitMiddleware::class)
        ->action([AuthController::class, 'login'])
        ->name('auth/token/create'),
    Route::post('/auth/tokens/revoke')
        ->action([AuthController::class, 'logout'])
        ->name('auth/token/revoke'),
    Route::get('/auth/me')
        ->action([AuthController::class, 'me'])
        ->name('auth/me'),
    Route::patch('/auth/me')
        ->action([AuthController::class, 'updateProfile'])
        ->name('auth/me/update'),
    Route::patch('/auth/me/password')
        ->action([AuthController::class, 'changePassword'])
        ->name('auth/me/password'),

    Route::get('/users')
        ->action([UserController::class, 'index'])
        ->name('user/index'),
    Route::get('/users/{id}')
        ->action([UserController::class, 'view'])
        ->name('user/view'),
    Route::post('/users')
        ->middleware(IdempotencyMiddleware::class)
        ->action([UserController::class, 'create'])
        ->name('user/create'),
    Route::patch('/users/{id}')
        ->action([UserController::class, 'update'])
        ->name('user/update'),
    Route::delete('/users/{id}')
        ->action([UserController::class, 'delete'])
        ->name('user/delete'),

    Route::get('/document-numbering')
        ->action([DocumentNumberingController::class, 'index'])
        ->name('document-numbering/index'),
    Route::put('/document-numbering/{documentType}')
        ->action([DocumentNumberingController::class, 'update'])
        ->name('document-numbering/update'),
    Route::delete('/document-numbering/{documentType}')
        ->action([DocumentNumberingController::class, 'reset'])
        ->name('document-numbering/reset'),
    Route::get('/audit')
        ->action([AuditController::class, 'index'])
        ->name('audit/index'),
    Route::get('/audit/supervisor/processes')
        ->action([SupervisorLogController::class, 'processes'])
        ->name('audit/supervisor-processes'),
    Route::get('/audit/supervisor/log')
        ->action([SupervisorLogController::class, 'log'])
        ->name('audit/supervisor-log'),
    Route::get('/audit/supervisor/process/{name}/log')
        ->action([SupervisorLogController::class, 'processLog'])
        ->name('audit/supervisor-process-log'),
    Route::get('/audit/{id}')
        ->action([AuditController::class, 'view'])
        ->name('audit/view'),
    Route::get('/audit/entities/{type}/{id}/history')
        ->action([AuditController::class, 'history'])
        ->name('audit/history'),

    Route::get('/wallets')
        ->action([WalletController::class, 'index'])
        ->name('wallet/index'),
    Route::get('/wallets/{id}')
        ->action([WalletController::class, 'view'])
        ->name('wallet/view'),
    Route::methods(['POST'], '/wallets')
        ->action([WalletController::class, 'create'])
        ->name('wallet/create'),
    Route::patch('/wallets/{id}')
        ->action([WalletController::class, 'rename'])
        ->name('wallet/rename'),
    Route::methods(['POST'], '/wallets/{id}/activate')
        ->action([WalletController::class, 'activate'])
        ->name('wallet/activate'),
    Route::methods(['POST'], '/wallets/{id}/deactivate')
        ->action([WalletController::class, 'deactivate'])
        ->name('wallet/deactivate'),
    Route::methods(['DELETE'], '/wallets/{id}')
        ->action([WalletController::class, 'delete'])
        ->name('wallet/delete'),
    Route::methods(['POST'], '/wallets/{id}/restore')
        ->action([WalletController::class, 'restore'])
        ->name('wallet/restore'),
    Route::get('/wallets/{id}/balance')
        ->action([WalletController::class, 'balance'])
        ->name('wallet/balance'),

    Route::get('/categories')
        ->action([CategoryController::class, 'index'])
        ->name('category/index'),
    Route::get('/categories/root')
        ->action([CategoryController::class, 'root'])
        ->name('category/root'),
    Route::post('/categories')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CategoryController::class, 'create'])
        ->name('category/create'),
    Route::get('/categories/{id}')
        ->action([CategoryController::class, 'view'])
        ->name('category/view'),
    Route::get('/categories/{id}/children')
        ->action([CategoryController::class, 'children'])
        ->name('category/children'),
    Route::patch('/categories/{id}')
        ->action([CategoryController::class, 'rename'])
        ->name('category/rename'),
    Route::post('/categories/{id}/move')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CategoryController::class, 'move'])
        ->name('category/move'),
    Route::delete('/categories/{id}')
        ->action([CategoryController::class, 'delete'])
        ->name('category/delete'),
    Route::methods(['POST'], '/categories/{id}/restore')
        ->action([CategoryController::class, 'restore'])
        ->name('category/restore'),

    Route::get('/attachments')
        ->action([AttachmentController::class, 'index'])
        ->name('attachment/index'),
    Route::get('/attachments/{id}')
        ->action([AttachmentController::class, 'view'])
        ->name('attachment/view'),
    Route::post('/attachments')
        ->action([AttachmentController::class, 'upload'])
        ->name('attachment/create'),
    Route::patch('/attachments/{id}')
        ->action([AttachmentController::class, 'update'])
        ->name('attachment/update'),
    Route::delete('/attachments/{id}')
        ->action([AttachmentController::class, 'delete'])
        ->name('attachment/delete'),

    // Импорт операций: литералы до /imports/{id}, иначе «preview» поймает {id}.
    // preview без IdempotencyMiddleware: multipart-тело содержит случайный
    // boundary — хеш тела не повторяется, повтор дал бы ложный 409.
    Route::get('/imports')
        ->action([ImportController::class, 'index'])
        ->name('import/index'),
    Route::post('/imports/preview')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ImportController::class, 'preview'])
        ->name('import/preview'),
    Route::post('/imports/commit')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ImportController::class, 'commit'])
        ->name('import/commit'),
    Route::get('/imports/{id}')
        ->action([ImportController::class, 'view'])
        ->name('import/view'),

    Route::get('/departments')
        ->action([DepartmentController::class, 'index'])
        ->name('department/index'),
    Route::get('/departments/tree')
        ->action([DepartmentController::class, 'tree'])
        ->name('department/tree'),
    Route::post('/departments')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DepartmentController::class, 'create'])
        ->name('department/create'),
    Route::get('/departments/{id}')
        ->action([DepartmentController::class, 'view'])
        ->name('department/view'),
    Route::patch('/departments/{id}')
        ->action([DepartmentController::class, 'update'])
        ->name('department/update'),
    Route::delete('/departments/{id}')
        ->action([DepartmentController::class, 'delete'])
        ->name('department/delete'),
    Route::post('/departments/{id}/restore')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DepartmentController::class, 'restore'])
        ->name('department/restore'),

    // Литералы /funds/balances и /funds/free-cash — до /funds/{id}.
    Route::get('/funds')
        ->action([FundController::class, 'index'])
        ->name('fund/index'),
    Route::get('/funds/balances')
        ->action([FundController::class, 'balances'])
        ->name('fund/balances'),
    Route::get('/funds/free-cash')
        ->action([FundController::class, 'freeCash'])
        ->name('fund/free-cash'),
    Route::post('/funds')
        ->middleware(IdempotencyMiddleware::class)
        ->action([FundController::class, 'create'])
        ->name('fund/create'),
    Route::get('/funds/{id}')
        ->action([FundController::class, 'view'])
        ->name('fund/view'),
    Route::patch('/funds/{id}')
        ->action([FundController::class, 'update'])
        ->name('fund/update'),
    Route::delete('/funds/{id}')
        ->action([FundController::class, 'delete'])
        ->name('fund/delete'),
    Route::get('/funds/{id}/allocations')
        ->action([FundController::class, 'allocations'])
        ->name('fund/allocations-list'),
    Route::post('/funds/{id}/allocations')
        ->middleware(IdempotencyMiddleware::class)
        ->action([FundController::class, 'allocate'])
        ->name('fund/allocate'),
    Route::delete('/funds/{id}/allocations/{allocationId}')
        ->action([FundController::class, 'deleteAllocation'])
        ->name('fund/allocation-delete'),

    Route::get('/transactions')
        ->action([TransactionController::class, 'index'])
        ->name('transaction/index'),
    Route::get('/transactions/{id}')
        ->action([TransactionController::class, 'view'])
        ->name('transaction/view'),
    Route::post('/transactions')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TransactionController::class, 'create'])
        ->name('transaction/create'),
    Route::post('/transactions/transfer')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TransactionController::class, 'transfer'])
        ->name('transaction/transfer'),
    Route::patch('/transactions/{id}')
        ->action([TransactionController::class, 'update'])
        ->name('transaction/update'),
    Route::patch('/transactions/{id}/category')
        ->action([TransactionController::class, 'changeCategory'])
        ->name('transaction/change-category'),
    Route::delete('/transactions/{id}')
        ->action([TransactionController::class, 'delete'])
        ->name('transaction/delete'),
    Route::methods(['POST'], '/transactions/{id}/restore')
        ->action([TransactionController::class, 'restore'])
        ->name('transaction/restore'),

    Route::get('/transaction-templates')
        ->action([TransactionTemplateController::class, 'index'])
        ->name('transaction-template/index'),
    Route::post('/transaction-templates')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TransactionTemplateController::class, 'create'])
        ->name('transaction-template/create'),
    Route::get('/transaction-templates/{id}')
        ->action([TransactionTemplateController::class, 'view'])
        ->name('transaction-template/view'),
    Route::patch('/transaction-templates/{id}')
        ->action([TransactionTemplateController::class, 'update'])
        ->name('transaction-template/update'),
    Route::delete('/transaction-templates/{id}')
        ->action([TransactionTemplateController::class, 'delete'])
        ->name('transaction-template/delete'),
    Route::post('/transaction-templates/{id}/apply')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TransactionTemplateController::class, 'apply'])
        ->name('transaction-template/apply'),

    Route::get('/budgets')
        ->action([BudgetController::class, 'index'])
        ->name('budget/index'),
    Route::get('/budgets/{id}')
        ->action([BudgetController::class, 'view'])
        ->name('budget/view'),
    Route::get('/budgets/{id}/usage')
        ->action([BudgetController::class, 'usage'])
        ->name('budget/usage'),
    Route::post('/budgets')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BudgetController::class, 'create'])
        ->name('budget/create'),
    Route::patch('/budgets/{id}')
        ->action([BudgetController::class, 'update'])
        ->name('budget/update'),
    Route::delete('/budgets/{id}')
        ->action([BudgetController::class, 'delete'])
        ->name('budget/delete'),
    Route::methods(['POST'], '/budgets/{id}/restore')
        ->action([BudgetController::class, 'restore'])
        ->name('budget/restore'),
    Route::get('/budgets/{id}/plan')
        ->action([BudgetController::class, 'plan'])
        ->name('budget/plan'),
    Route::post('/budgets/{id}/plan')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BudgetController::class, 'updatePlan'])
        ->name('budget/plan/update'),
    Route::delete('/budgets/{id}/plan/{planId}')
        ->action([BudgetController::class, 'deletePlan'])
        ->name('budget/plan/delete'),
    Route::get('/budgets/{id}/plan-vs-fact')
        ->action([BudgetController::class, 'planVsFact'])
        ->name('budget/plan-vs-fact'),

    Route::get('/reports/income-statement')
        ->action([ReportController::class, 'incomeStatement'])
        ->name('report/income-statement'),
    Route::get('/reports/cash-flow')
        ->action([ReportController::class, 'cashFlow'])
        ->name('report/cash-flow'),
    Route::get('/reports/balance-sheet')
        ->action([ReportController::class, 'balanceSheet'])
        ->name('report/balance-sheet'),
    Route::get('/reports/trial-balance')
        ->action([ReportController::class, 'trialBalance'])
        ->name('report/trial-balance'),
    Route::get('/reports/account-card')
        ->action([ReportController::class, 'accountCard'])
        ->name('report/account-card'),
    Route::get('/reports/receivables')
        ->action([ReportController::class, 'receivables'])
        ->name('report/receivables'),
    Route::get('/reports/payables')
        ->action([ReportController::class, 'payables'])
        ->name('report/payables'),
    Route::get('/reports/aging')
        ->action([ReportController::class, 'aging'])
        ->name('report/aging'),
    Route::get('/reports/vat')
        ->action([ReportController::class, 'vat'])
        ->name('report/vat'),
    Route::get('/reports/payroll')
        ->action([ReportController::class, 'payroll'])
        ->name('report/payroll'),
    Route::get('/reports/cash-flow-forecast')
        ->action([ReportController::class, 'cashFlowForecast'])
        ->name('report/cash-flow-forecast'),
    Route::get('/reports/anomalies')
        ->action([ReportController::class, 'anomalies'])
        ->name('report/anomalies'),
    Route::get('/reports/customer-profitability')
        ->action([ReportController::class, 'customerProfitability'])
        ->name('report/customer-profitability'),
    Route::get('/reports/customer-cohorts')
        ->action([ReportController::class, 'customerCohorts'])
        ->name('report/customer-cohorts'),
    Route::get('/reports/owner-dashboard')
        ->action([ReportController::class, 'ownerDashboard'])
        ->name('report/owner-dashboard'),
    Route::get('/reports/dividend-decision/pdf')
        ->action([ReportController::class, 'dividendDecisionPdf'])
        ->name('report/dividend-decision-pdf'),

    Route::post('/assistant/ask')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AssistantController::class, 'ask'])
        ->name('assistant/ask'),

    Route::get('/absences')
        ->action([AbsenceController::class, 'index'])
        ->name('absence/index'),
    Route::get('/absences/calendar')
        ->action([AbsenceController::class, 'calendar'])
        ->name('absence/calendar'),
    Route::get('/absences/employees')
        ->action([AbsenceController::class, 'employees'])
        ->name('absence/employees'),
    Route::post('/absences')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AbsenceController::class, 'create'])
        ->name('absence/create'),
    Route::patch('/absences/{id}')
        ->action([AbsenceController::class, 'update'])
        ->name('absence/update'),
    Route::delete('/absences/{id}')
        ->action([AbsenceController::class, 'delete'])
        ->name('absence/delete'),

    Route::get('/absence-types')
        ->action([AbsenceTypeController::class, 'index'])
        ->name('absence-type/index'),
    Route::post('/absence-types/reorder')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AbsenceTypeController::class, 'reorder'])
        ->name('absence-type/reorder'),
    Route::post('/absence-types')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AbsenceTypeController::class, 'create'])
        ->name('absence-type/create'),
    Route::patch('/absence-types/{id}')
        ->action([AbsenceTypeController::class, 'update'])
        ->name('absence-type/update'),
    Route::delete('/absence-types/{id}')
        ->action([AbsenceTypeController::class, 'delete'])
        ->name('absence-type/delete'),

    Route::get('/task-stages')
        ->action([TaskStageController::class, 'index'])
        ->name('task-stage/index'),
    Route::post('/task-stages/reorder')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaskStageController::class, 'reorder'])
        ->name('task-stage/reorder'),
    Route::post('/task-stages')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaskStageController::class, 'create'])
        ->name('task-stage/create'),
    Route::patch('/task-stages/{id}')
        ->action([TaskStageController::class, 'update'])
        ->name('task-stage/update'),
    Route::delete('/task-stages/{id}')
        ->action([TaskStageController::class, 'delete'])
        ->name('task-stage/delete'),

    Route::get('/task-workspaces')
        ->action([TaskWorkspaceController::class, 'index'])
        ->name('task-workspace/index'),
    Route::post('/task-workspaces')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaskWorkspaceController::class, 'create'])
        ->name('task-workspace/create'),
    Route::patch('/task-workspaces/{id}')
        ->action([TaskWorkspaceController::class, 'update'])
        ->name('task-workspace/update'),
    Route::delete('/task-workspaces/{id}')
        ->action([TaskWorkspaceController::class, 'delete'])
        ->name('task-workspace/delete'),

    Route::get('/task-types')
        ->action([TaskTypeController::class, 'index'])
        ->name('task-type/index'),
    Route::post('/task-types')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaskTypeController::class, 'create'])
        ->name('task-type/create'),
    Route::patch('/task-types/{id}')
        ->action([TaskTypeController::class, 'update'])
        ->name('task-type/update'),
    Route::delete('/task-types/{id}')
        ->action([TaskTypeController::class, 'delete'])
        ->name('task-type/delete'),

    Route::get('/tasks')
        ->action([TaskController::class, 'index'])
        ->name('task/index'),
    Route::post('/tasks')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaskController::class, 'create'])
        ->name('task/create'),
    Route::post('/tasks/bulk-status')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaskController::class, 'bulkStatus'])
        ->name('task/bulk-status'),
    Route::get('/tasks/board')
        ->action([TaskController::class, 'board'])
        ->name('task/board'),
    Route::get('/tasks/user-options')
        ->action([TaskController::class, 'userOptions'])
        ->name('task/user-options'),
    Route::get('/tasks/controls/overdue')
        ->action([TaskController::class, 'overdue'])
        ->name('task/controls/overdue'),
    Route::get('/tasks/controls/stale')
        ->action([TaskController::class, 'stale'])
        ->name('task/controls/stale'),
    Route::get('/tasks/controls/due-soon')
        ->action([TaskController::class, 'dueSoon'])
        ->name('task/controls/due-soon'),
    Route::get('/tasks/{id}')
        ->action([TaskController::class, 'view'])
        ->name('task/view'),
    Route::patch('/tasks/{id}')
        ->action([TaskController::class, 'update'])
        ->name('task/update'),
    Route::delete('/tasks/{id}')
        ->action([TaskController::class, 'delete'])
        ->name('task/delete'),
    Route::post('/tasks/{id}/restore')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaskController::class, 'restore'])
        ->name('task/restore'),
    Route::post('/tasks/{id}/move')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaskController::class, 'move'])
        ->name('task/move'),
    Route::post('/tasks/{id}/complete')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaskController::class, 'complete'])
        ->name('task/complete'),
    Route::post('/tasks/{id}/reopen')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaskController::class, 'reopen'])
        ->name('task/reopen'),
    Route::post('/tasks/{id}/assign')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaskController::class, 'assign'])
        ->name('task/assign'),

    Route::get('/tax/profiles')
        ->action([TaxProfileController::class, 'index'])
        ->name('tax-profile/index'),
    Route::post('/tax/profiles')
        ->action([TaxProfileController::class, 'create'])
        ->name('tax-profile/create'),
    Route::post('/tax/profiles/{id}/archive')
        ->action([TaxProfileController::class, 'archive'])
        ->name('tax-profile/archive'),
    Route::post('/tax/profiles/{id}/restore')
        ->action([TaxProfileController::class, 'restore'])
        ->name('tax-profile/restore'),
    Route::post('/tax/profiles/{id}/generate-rules')
        ->action([TaxProfileController::class, 'generateRules'])
        ->name('tax-profile/generate-rules'),
    Route::get('/tax/profiles/{id}')
        ->action([TaxProfileController::class, 'view'])
        ->name('tax-profile/view'),
    Route::patch('/tax/profiles/{id}')
        ->action([TaxProfileController::class, 'update'])
        ->name('tax-profile/update'),
    Route::delete('/tax/profiles/{id}')
        ->action([TaxProfileController::class, 'delete'])
        ->name('tax-profile/delete'),
    Route::get('/tax/profile')
        ->action([TaxController::class, 'profile'])
        ->name('tax/profile'),
    Route::post('/tax/profile')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaxController::class, 'create'])
        ->name('tax/profile/create'),
    Route::get('/tax/calculation')
        ->action([TaxController::class, 'calculation'])
        ->name('tax/calculation'),
    Route::get('/tax/calculation/consolidated')
        ->action([TaxController::class, 'calculationConsolidated'])
        ->name('tax/calculation/consolidated'),
    Route::get('/tax/calendar')
        ->action([TaxCalendarController::class, 'index'])
        ->name('tax/calendar'),
    Route::post('/tax/calendar/generate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaxCalendarController::class, 'generate'])
        ->name('tax/calendar/generate'),
    Route::get('/tax/calendar/rules')
        ->action([TaxCalendarController::class, 'rules'])
        ->name('calendar-rule/index'),
    Route::patch('/tax/calendar/rules/{id}')
        ->action([TaxCalendarController::class, 'updateRule'])
        ->name('calendar-rule/update'),
    Route::post('/tax/obligations')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaxObligationController::class, 'create'])
        ->name('tax/obligation/create'),
    Route::get('/tax/obligations/{id}')
        ->action([TaxObligationController::class, 'view'])
        ->name('tax/obligation/view'),
    Route::patch('/tax/obligations/{id}')
        ->action([TaxObligationController::class, 'update'])
        ->name('tax/obligation/update'),
    Route::delete('/tax/obligations/{id}')
        ->action([TaxObligationController::class, 'delete'])
        ->name('tax/obligation/delete'),
    Route::post('/tax/obligations/{id}/pay')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaxObligationController::class, 'pay'])
        ->name('tax/obligation/pay'),
    Route::post('/tax/obligations/{id}/cancel')
        ->middleware(IdempotencyMiddleware::class)
        ->action([TaxObligationController::class, 'cancel'])
        ->name('tax/obligation/cancel'),

    Route::get('/approvals')
        ->action([ApprovalController::class, 'index'])
        ->name('approval/index'),
    Route::post('/approvals')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ApprovalController::class, 'create'])
        ->name('approval/create'),
    Route::post('/approvals/{id}/approve')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ApprovalController::class, 'approve'])
        ->name('approval/approve'),
    Route::post('/approvals/{id}/reject')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ApprovalController::class, 'reject'])
        ->name('approval/reject'),
    Route::get('/approval-rules')
        ->action([ApprovalController::class, 'rules'])
        ->name('approval/rules'),
    Route::post('/approval-rules')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ApprovalController::class, 'createRule'])
        ->name('approval/rule-create'),
    Route::delete('/approval-rules/{id}')
        ->action([ApprovalController::class, 'deleteRule'])
        ->name('approval/rule-delete'),

    Route::get('/export')
        ->action([ExportController::class, 'export'])
        ->name('export/export'),

    Route::get('/modules')
        ->action([ModuleController::class, 'index'])
        ->name('module/index'),
    Route::patch('/modules/{key}')
        ->action([ModuleController::class, 'update'])
        ->name('module/update'),

    Route::get('/settings')
        ->action([SettingsController::class, 'index'])
        ->name('setting/index'),
    Route::get('/settings/dadata')
        ->action([DaDataSettingsController::class, 'view'])
        ->name('dadata/settings-view'),
    Route::patch('/settings/dadata')
        ->action([DaDataSettingsController::class, 'update'])
        ->name('dadata/settings-update'),
    Route::get('/settings/dadata.api_key')
        ->action([DaDataSettingsController::class, 'viewApiKey'])
        ->name('dadata/api-key-view'),
    Route::patch('/settings/dadata.api_key')
        ->action([DaDataSettingsController::class, 'updateApiKey'])
        ->name('dadata/api-key-update'),
    Route::post('/settings/security/purge')
        ->action([SecurityController::class, 'purge'])
        ->name('setting/security-purge'),
    Route::get('/settings/{key}')
        ->action([SettingsController::class, 'view'])
        ->name('setting/view'),
    Route::patch('/settings/{key}')
        ->action([SettingsController::class, 'update'])
        ->name('setting/update'),
    Route::delete('/settings/{key}')
        ->action([SettingsController::class, 'delete'])
        ->name('setting/delete'),

    // Справочник валют: /currency/codes — литерал, объявлен до /currency/rates.
    Route::get('/currency/codes')
        ->action([CurrencyController::class, 'codes'])
        ->name('currency/codes'),
    Route::get('/currencies')
        ->action([CurrencyDirectoryController::class, 'index'])
        ->name('currency/index'),
    Route::post('/currencies')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CurrencyDirectoryController::class, 'create'])
        ->name('currency/create'),
    Route::patch('/currencies/{code}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CurrencyDirectoryController::class, 'update'])
        ->name('currency/update'),
    Route::delete('/currencies/{code}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CurrencyDirectoryController::class, 'delete'])
        ->name('currency/delete'),

    Route::get('/currency/rates')
        ->action([CurrencyController::class, 'index'])
        ->name('currency/rates'),
    Route::get('/currency/rates/{id}')
        ->action([CurrencyController::class, 'view'])
        ->name('currency/rates/view'),
    Route::post('/currency/rates')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CurrencyController::class, 'create'])
        ->name('currency/rates/create'),
    Route::patch('/currency/rates/{id}')
        ->action([CurrencyController::class, 'update'])
        ->name('currency/rates/update'),
    Route::delete('/currency/rates/{id}')
        ->action([CurrencyController::class, 'delete'])
        ->name('currency/rates/delete'),
    Route::post('/currency/rates/import')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CurrencyController::class, 'import'])
        ->name('currency/rates/import'),

    // --- Модуль Accounting: план счетов, проводки, периоды, правила ---
    Route::get('/accounting/accounts')
        ->action([AccountController::class, 'index'])
        ->name('accounting-account/index'),
    Route::post('/accounting/accounts')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AccountController::class, 'create'])
        ->name('accounting-account/create'),
    Route::patch('/accounting/accounts/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AccountController::class, 'update'])
        ->name('accounting-account/update'),
    Route::delete('/accounting/accounts/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AccountController::class, 'delete'])
        ->name('accounting-account/delete'),

    Route::get('/accounting/entries')
        ->action([AccountingEntryController::class, 'index'])
        ->name('accounting-entry/index'),
    Route::post('/accounting/entries')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AccountingEntryController::class, 'create'])
        ->name('accounting-entry/create'),
    Route::get('/accounting/entries/{id}')
        ->action([AccountingEntryController::class, 'view'])
        ->name('accounting-entry/view'),
    Route::post('/accounting/entries/{id}/post')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AccountingEntryController::class, 'post'])
        ->name('accounting-entry/post'),
    Route::post('/accounting/entries/{id}/reverse')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AccountingEntryController::class, 'reverse'])
        ->name('accounting-entry/reverse'),

    Route::get('/accounting/trial-balance')
        ->action([TrialBalanceController::class, 'index'])
        ->name('accounting-trial-balance/index'),

    Route::get('/accounting/periods')
        ->action([AccountingPeriodController::class, 'index'])
        ->name('accounting-period/index'),
    Route::post('/accounting/periods/{id}/close')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AccountingPeriodController::class, 'close'])
        ->name('accounting-period/close'),
    Route::post('/accounting/periods/{id}/reopen')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AccountingPeriodController::class, 'reopen'])
        ->name('accounting-period/reopen'),

    Route::get('/accounting/rules')
        ->action([AccountingRuleController::class, 'index'])
        ->name('accounting-rule/index'),
    Route::patch('/accounting/rules/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([AccountingRuleController::class, 'update'])
        ->name('accounting-rule/update'),

    Route::get('/rbac/roles')
        ->action([RbacRoleController::class, 'index'])
        ->name('rbac/roles/index'),
    Route::post('/rbac/roles')
        ->middleware(IdempotencyMiddleware::class)
        ->action([RbacRoleController::class, 'create'])
        ->name('rbac/roles/create'),
    Route::get('/rbac/roles/{name}')
        ->action([RbacRoleController::class, 'view'])
        ->name('rbac/roles/view'),
    Route::patch('/rbac/roles/{name}')
        ->action([RbacRoleController::class, 'update'])
        ->name('rbac/roles/update'),
    Route::delete('/rbac/roles/{name}')
        ->action([RbacRoleController::class, 'delete'])
        ->name('rbac/roles/delete'),
    Route::post('/rbac/roles/{name}/assign')
        ->middleware(IdempotencyMiddleware::class)
        ->action([RbacRoleController::class, 'assign'])
        ->name('rbac/roles/assign'),
    Route::post('/rbac/roles/{name}/revoke')
        ->middleware(IdempotencyMiddleware::class)
        ->action([RbacRoleController::class, 'revoke'])
        ->name('rbac/roles/revoke'),
    Route::get('/rbac/permissions')
        ->action([RbacPermissionController::class, 'index'])
        ->name('rbac/permissions/index'),
    Route::post('/rbac/sync')
        ->middleware(IdempotencyMiddleware::class)
        ->action([RbacPermissionController::class, 'sync'])
        ->name('rbac/sync'),

    Route::get('/bank/providers')
        ->action([BankProviderController::class, 'index'])
        ->name('bank/providers/index'),
    Route::get('/bank/connections')
        ->action([BankConnectionController::class, 'index'])
        ->name('bank/connections/index'),
    Route::post('/bank/connections')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BankConnectionController::class, 'create'])
        ->name('bank/connections/create'),
    Route::get('/bank/connections/{id}')
        ->action([BankConnectionController::class, 'view'])
        ->name('bank/connections/view'),
    Route::patch('/bank/connections/{id}')
        ->action([BankConnectionController::class, 'update'])
        ->name('bank/connections/update'),
    Route::delete('/bank/connections/{id}')
        ->action([BankConnectionController::class, 'delete'])
        ->name('bank/connections/delete'),
    Route::post('/bank/connections/{id}/test')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BankConnectionController::class, 'test'])
        ->name('bank/connections/test'),
    Route::post('/bank/statements/sync')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BankStatementController::class, 'sync'])
        ->name('bank/statements/sync'),
    Route::post('/bank/correspondents/sync')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BankCorrespondentController::class, 'sync'])
        ->name('bank/correspondents/sync'),

    Route::get('/documents')
        ->action([DocumentController::class, 'index'])
        ->name('document/index'),
    Route::post('/documents')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DocumentController::class, 'create'])
        ->name('document/create'),
    Route::post('/documents/completeness')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DocumentController::class, 'completenessBulk'])
        ->name('document/completeness-bulk'),
    Route::post('/documents/generate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DocumentController::class, 'generate'])
        ->name('document/generate'),
    Route::post('/documents/archive-bulk')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DocumentController::class, 'archiveBulk'])
        ->name('document/archive-bulk'),
    Route::get('/documents/controls/incomplete')
        ->action([DocumentController::class, 'incomplete'])
        ->name('document/controls/incomplete'),
    Route::get('/documents/controls/duplicates')
        ->action([DocumentController::class, 'duplicates'])
        ->name('document/controls/duplicates'),
    Route::get('/documents/controls/stale-drafts')
        ->action([DocumentController::class, 'staleDrafts'])
        ->name('document/controls/stale-drafts'),
    Route::get('/documents/export')
        ->action([DocumentController::class, 'export'])
        ->name('document/export'),
    Route::get('/documents/{id}')
        ->action([DocumentController::class, 'view'])
        ->name('document/view'),
    Route::patch('/documents/{id}')
        ->action([DocumentController::class, 'update'])
        ->name('document/update'),
    Route::delete('/documents/{id}')
        ->action([DocumentController::class, 'delete'])
        ->name('document/delete'),
    Route::post('/documents/{id}/restore')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DocumentController::class, 'restore'])
        ->name('document/restore'),
    Route::post('/documents/{id}/archive')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DocumentController::class, 'archive'])
        ->name('document/archive'),
    Route::post('/documents/{id}/unarchive')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DocumentController::class, 'unarchive'])
        ->name('document/unarchive'),
    Route::get('/documents/{id}/completeness')
        ->action([DocumentController::class, 'completeness'])
        ->name('document/completeness'),
    Route::get('/documents/{id}/pdf')
        ->action([DocumentController::class, 'pdf'])
        ->name('document/pdf'),

    // Пользовательские поля контрагентов: литерал /reorder — до /{id}.
    Route::post('/counterparty-custom-fields/reorder')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CounterpartyCustomFieldController::class, 'reorder'])
        ->name('counterparty-custom-field/reorder'),
    Route::get('/counterparty-custom-fields')
        ->action([CounterpartyCustomFieldController::class, 'index'])
        ->name('counterparty-custom-field/index'),
    Route::post('/counterparty-custom-fields')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CounterpartyCustomFieldController::class, 'create'])
        ->name('counterparty-custom-field/create'),
    Route::patch('/counterparty-custom-fields/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CounterpartyCustomFieldController::class, 'update'])
        ->name('counterparty-custom-field/update'),
    Route::delete('/counterparty-custom-fields/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CounterpartyCustomFieldController::class, 'delete'])
        ->name('counterparty-custom-field/delete'),

    Route::get('/counterparties/requisites')
        ->action([CounterpartyRequisiteController::class, 'index'])
        ->name('counterparty/requisite-index'),
    Route::get('/counterparties')
        ->action([CounterpartyController::class, 'index'])
        ->name('counterparty/index'),
    Route::post('/counterparties')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CounterpartyController::class, 'create'])
        ->name('counterparty/create'),
    Route::post('/counterparties/enrich')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CounterpartyController::class, 'enrichBulk'])
        ->name('counterparty/enrich-bulk'),
    Route::post('/counterparties/deduplicate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CounterpartyController::class, 'deduplicate'])
        ->name('counterparty/deduplicate'),
    Route::post('/counterparties/merge')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CounterpartyController::class, 'merge'])
        ->name('counterparty/merge'),
    Route::post('/counterparties/{id}/enrich')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CounterpartyController::class, 'enrich'])
        ->name('counterparty/enrich'),
    Route::post('/counterparties/{id}/dadata/clean')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CounterpartyController::class, 'dadataClean'])
        ->name('counterparty/dadata-clean'),
    Route::get('/counterparties/{id}/reconciliation-statement')
        ->action([CounterpartyController::class, 'reconciliationStatement'])
        ->name('counterparty/reconciliation-statement'),
    // Пользовательские поля контактов: литерал /reorder — до /{id}.
    Route::post('/contact-custom-fields/reorder')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ContactCustomFieldController::class, 'reorder'])
        ->name('contact-custom-field/reorder'),
    Route::get('/contact-custom-fields')
        ->action([ContactCustomFieldController::class, 'index'])
        ->name('contact-custom-field/index'),
    Route::post('/contact-custom-fields')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ContactCustomFieldController::class, 'create'])
        ->name('contact-custom-field/create'),
    Route::patch('/contact-custom-fields/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ContactCustomFieldController::class, 'update'])
        ->name('contact-custom-field/update'),
    Route::delete('/contact-custom-fields/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ContactCustomFieldController::class, 'delete'])
        ->name('contact-custom-field/delete'),

    Route::get('/contacts')
        ->action([ContactController::class, 'index'])
        ->name('contact/index'),
    Route::post('/contacts')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ContactController::class, 'create'])
        ->name('contact/create'),
    Route::get('/contacts/{id}')
        ->action([ContactController::class, 'view'])
        ->name('contact/view'),
    Route::patch('/contacts/{id}')
        ->action([ContactController::class, 'update'])
        ->name('contact/update'),
    Route::delete('/contacts/{id}')
        ->action([ContactController::class, 'delete'])
        ->name('contact/delete'),
    Route::methods(['POST'], '/contacts/{id}/restore')
        ->action([ContactController::class, 'restore'])
        ->name('contact/restore'),
    Route::post('/contacts/{id}/link')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ContactController::class, 'link'])
        ->name('contact/link'),
    Route::post('/contacts/{id}/unlink')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ContactController::class, 'unlink'])
        ->name('contact/unlink'),
    Route::get('/contacts/{id}/feed')
        ->action([ContactFeedController::class, 'view'])
        ->name('contact/feed'),
    Route::get('/contacts/{id}/comments')
        ->action([ContactCommentController::class, 'index'])
        ->name('contact-comment/index'),
    Route::post('/contacts/{id}/comments')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ContactCommentController::class, 'create'])
        ->name('contact-comment/create'),
    Route::patch('/contacts/{id}/comments/{commentId}')
        ->action([ContactCommentController::class, 'update'])
        ->name('contact-comment/update'),
    Route::delete('/contacts/{id}/comments/{commentId}')
        ->action([ContactCommentController::class, 'delete'])
        ->name('contact-comment/delete'),
    Route::get('/counterparties/{id}/contacts')
        ->action([ContactController::class, 'byCounterparty'])
        ->name('counterparty/contacts'),

    Route::get('/counterparties/{id}')
        ->action([CounterpartyController::class, 'view'])
        ->name('counterparty/view'),
    Route::patch('/counterparties/{id}')
        ->action([CounterpartyController::class, 'update'])
        ->name('counterparty/update'),
    Route::delete('/counterparties/{id}')
        ->action([CounterpartyController::class, 'delete'])
        ->name('counterparty/delete'),
    Route::methods(['POST'], '/counterparties/{id}/restore')
        ->action([CounterpartyController::class, 'restore'])
        ->name('counterparty/restore'),
    Route::get('/counterparties/{id}/transactions')
        ->action([CounterpartyController::class, 'transactions'])
        ->name('counterparty/transactions'),
    Route::get('/counterparties/{id}/contracts')
        ->action([CounterpartyController::class, 'contracts'])
        ->name('counterparty/contracts'),
    Route::get('/counterparties/{id}/requisites')
        ->action([CounterpartyRequisiteController::class, 'list'])
        ->name('counterparty/requisite-list'),
    Route::post('/counterparties/{id}/requisites')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CounterpartyRequisiteController::class, 'create'])
        ->name('counterparty/requisite-create'),
    Route::patch('/counterparties/{id}/requisites/{requisiteId}')
        ->action([CounterpartyRequisiteController::class, 'update'])
        ->name('counterparty/requisite-update'),
    Route::delete('/counterparties/{id}/requisites/{requisiteId}')
        ->action([CounterpartyRequisiteController::class, 'delete'])
        ->name('counterparty/requisite-delete'),

    Route::get('/contracts')
        ->action([ContractController::class, 'index'])
        ->name('contract/index'),
    Route::post('/contracts')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ContractController::class, 'create'])
        ->name('contract/create'),
    Route::get('/contracts/{id}/pdf')
        ->action([ContractController::class, 'pdf'])
        ->name('contract/pdf'),
    Route::get('/contracts/{id}')
        ->action([ContractController::class, 'view'])
        ->name('contract/view'),
    Route::patch('/contracts/{id}')
        ->action([ContractController::class, 'update'])
        ->name('contract/update'),
    Route::delete('/contracts/{id}')
        ->action([ContractController::class, 'delete'])
        ->name('contract/delete'),
    Route::methods(['POST'], '/contracts/{id}/restore')
        ->action([ContractController::class, 'restore'])
        ->name('contract/restore'),
    Route::post('/contracts/{id}/activate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ContractController::class, 'activate'])
        ->name('contract/activate'),
    Route::post('/contracts/{id}/terminate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ContractController::class, 'terminate'])
        ->name('contract/terminate'),
    Route::get('/contracts/{id}/invoices')
        ->action([ContractController::class, 'invoices'])
        ->name('contract/invoices'),

    Route::get('/counterparties/{id}/invoices')
        ->action([CounterpartyController::class, 'invoices'])
        ->name('counterparty/invoices'),

    Route::get('/invoices')
        ->action([InvoiceController::class, 'index'])
        ->name('invoice/index'),
    Route::post('/invoices')
        ->middleware(IdempotencyMiddleware::class)
        ->action([InvoiceController::class, 'create'])
        ->name('invoice/create'),
    Route::post('/invoices/from-deal/{dealId}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([InvoiceFromDealController::class, 'create'])
        ->name('invoice/from-deal'),
    Route::get('/invoices/payment-systems')
        ->action([InvoiceController::class, 'paymentSystems'])
        ->name('invoice/payment-systems'),
    Route::get('/invoices/export')
        ->action([InvoiceController::class, 'export'])
        ->name('invoice/export'),
    Route::post('/invoices/bulk-status')
        ->action([InvoiceController::class, 'bulkStatus'])
        ->name('invoice/bulk-status'),
    Route::post('/invoices/bulk-delete')
        ->action([InvoiceController::class, 'bulkDelete'])
        ->name('invoice/bulk-delete'),
    Route::get('/invoices/{id}/items')
        ->action([InvoiceItemController::class, 'index'])
        ->name('invoice-item/index'),
    Route::post('/invoices/{id}/items')
        ->middleware(IdempotencyMiddleware::class)
        ->action([InvoiceItemController::class, 'create'])
        ->name('invoice-item/create'),
    Route::put('/invoices/{id}/items')
        ->action([InvoiceItemController::class, 'replace'])
        ->name('invoice-item/replace'),
    Route::patch('/invoices/{id}/items/{itemId}')
        ->action([InvoiceItemController::class, 'update'])
        ->name('invoice-item/update'),
    Route::delete('/invoices/{id}/items/{itemId}')
        ->action([InvoiceItemController::class, 'delete'])
        ->name('invoice-item/delete'),
    Route::get('/invoices/{id}')
        ->action([InvoiceController::class, 'view'])
        ->name('invoice/view'),
    Route::patch('/invoices/{id}')
        ->action([InvoiceController::class, 'update'])
        ->name('invoice/update'),
    Route::delete('/invoices/{id}')
        ->action([InvoiceController::class, 'delete'])
        ->name('invoice/delete'),
    Route::methods(['POST'], '/invoices/{id}/restore')
        ->action([InvoiceController::class, 'restore'])
        ->name('invoice/restore'),
    Route::post('/invoices/{id}/send')
        ->middleware(IdempotencyMiddleware::class)
        ->action([InvoiceController::class, 'send'])
        ->name('invoice/send'),
    Route::post('/invoices/{id}/cancel')
        ->middleware(IdempotencyMiddleware::class)
        ->action([InvoiceController::class, 'cancel'])
        ->name('invoice/cancel'),
    Route::post('/invoices/{id}/payments')
        ->middleware(IdempotencyMiddleware::class)
        ->action([InvoiceController::class, 'payments'])
        ->name('invoice/payments'),
    Route::get('/invoices/{id}/payments')
        ->action([InvoiceController::class, 'paymentsList'])
        ->name('invoice/payments-list'),
    Route::get('/invoices/{id}/outstanding')
        ->action([InvoiceController::class, 'outstanding'])
        ->name('invoice/outstanding'),

    Route::get('/invoices/{id}/pdf')
        ->action([InvoiceController::class, 'pdf'])
        ->name('invoice/pdf'),
    Route::get('/invoices/{id}/act/pdf')
        ->action([InvoiceController::class, 'actPdf'])
        ->name('invoice/act-pdf'),
    Route::get('/vat-invoices')
        ->action([VatInvoiceController::class, 'index'])
        ->name('vat-invoice/index'),
    Route::post('/vat-invoices')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VatInvoiceController::class, 'create'])
        ->name('vat-invoice/create'),
    Route::get('/vat-invoices/{id}/pdf')
        ->action([VatInvoiceController::class, 'pdf'])
        ->name('vat-invoice/pdf'),
    Route::get('/vat-invoices/{id}')
        ->action([VatInvoiceController::class, 'view'])
        ->name('vat-invoice/view'),
    Route::patch('/vat-invoices/{id}')
        ->action([VatInvoiceController::class, 'update'])
        ->name('vat-invoice/update'),
    Route::delete('/vat-invoices/{id}')
        ->action([VatInvoiceController::class, 'delete'])
        ->name('vat-invoice/delete'),
    Route::post('/vat-invoices/{id}/restore')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VatInvoiceController::class, 'restore'])
        ->name('vat-invoice/restore'),
    Route::post('/vat-invoices/{id}/issue')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VatInvoiceController::class, 'issue'])
        ->name('vat-invoice/issue'),
    Route::post('/vat-invoices/{id}/cancel')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VatInvoiceController::class, 'cancel'])
        ->name('vat-invoice/cancel'),
    Route::post('/vat-invoices/{id}/pay')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VatInvoiceController::class, 'pay'])
        ->name('vat-invoice/pay'),

    Route::post('/vat/retro-analyze')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VatRetroController::class, 'analyze'])
        ->name('vat/retro-analyze'),
    Route::post('/vat/retro-apply')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VatRetroController::class, 'apply'])
        ->name('vat/retro-apply'),

    Route::get('/scheduled-payments')
        ->action([ScheduledPaymentController::class, 'index'])
        ->name('scheduled-payment/index'),
    Route::post('/scheduled-payments')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ScheduledPaymentController::class, 'create'])
        ->name('scheduled-payment/create'),
    Route::get('/scheduled-payments/{id}')
        ->action([ScheduledPaymentController::class, 'view'])
        ->name('scheduled-payment/view'),
    Route::patch('/scheduled-payments/{id}')
        ->action([ScheduledPaymentController::class, 'update'])
        ->name('scheduled-payment/update'),
    Route::delete('/scheduled-payments/{id}')
        ->action([ScheduledPaymentController::class, 'delete'])
        ->name('scheduled-payment/delete'),
    Route::post('/scheduled-payments/{id}/mark-paid')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ScheduledPaymentController::class, 'markPaid'])
        ->name('scheduled-payment/mark-paid'),

    Route::get('/reports/payment-calendar')
        ->action([PaymentCalendarController::class, 'index'])
        ->name('payment-calendar/index'),

    Route::get('/recurring-rules')
        ->action([RecurringController::class, 'index'])
        ->name('recurring-rule/index'),
    Route::post('/recurring-rules')
        ->middleware(IdempotencyMiddleware::class)
        ->action([RecurringController::class, 'create'])
        ->name('recurring-rule/create'),
    Route::get('/recurring-rules/{id}')
        ->action([RecurringController::class, 'view'])
        ->name('recurring-rule/view'),
    Route::patch('/recurring-rules/{id}')
        ->action([RecurringController::class, 'update'])
        ->name('recurring-rule/update'),
    Route::delete('/recurring-rules/{id}')
        ->action([RecurringController::class, 'delete'])
        ->name('recurring-rule/delete'),
    Route::post('/recurring-rules/{id}/run-now')
        ->middleware(IdempotencyMiddleware::class)
        ->action([RecurringController::class, 'runNow'])
        ->name('recurring-rule/run-now'),
    Route::post('/recurring-rules/{id}/toggle')
        ->middleware(IdempotencyMiddleware::class)
        ->action([RecurringController::class, 'toggle'])
        ->name('recurring-rule/toggle'),

    Route::get('/notifications')
        ->action([NotificationController::class, 'index'])
        ->name('notification/index'),
    Route::post('/notifications/read-all')
        ->middleware(IdempotencyMiddleware::class)
        ->action([NotificationController::class, 'readAll'])
        ->name('notification/read-all'),
    Route::get('/notifications/unread-count')
        ->action([NotificationController::class, 'unreadCount'])
        ->name('notification/unread-count'),
    Route::get('/notifications/{id}')
        ->action([NotificationController::class, 'view'])
        ->name('notification/view'),
    Route::post('/notifications/{id}/read')
        ->middleware(IdempotencyMiddleware::class)
        ->action([NotificationController::class, 'read'])
        ->name('notification/read'),
    Route::post('/notifications/{id}/retry')
        ->middleware(IdempotencyMiddleware::class)
        ->action([NotificationController::class, 'retry'])
        ->name('notification/retry'),
    Route::delete('/notifications/{id}')
        ->action([NotificationController::class, 'delete'])
        ->name('notification/delete'),

    Route::get('/notification-rules')
        ->action([NotificationRuleController::class, 'index'])
        ->name('notification-rule/index'),
    Route::post('/notification-rules')
        ->middleware(IdempotencyMiddleware::class)
        ->action([NotificationRuleController::class, 'create'])
        ->name('notification-rule/create'),
    Route::get('/notification-rules/{id}')
        ->action([NotificationRuleController::class, 'view'])
        ->name('notification-rule/view'),
    Route::patch('/notification-rules/{id}')
        ->action([NotificationRuleController::class, 'update'])
        ->name('notification-rule/update'),
    Route::delete('/notification-rules/{id}')
        ->action([NotificationRuleController::class, 'delete'])
        ->name('notification-rule/delete'),

    Route::get('/categorization-rules')
        ->action([CategorizationRuleController::class, 'index'])
        ->name('categorization-rule/index'),
    Route::post('/categorization-rules')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CategorizationRuleController::class, 'create'])
        ->name('categorization-rule/create'),
    Route::post('/categorization-rules/test')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CategorizationRuleController::class, 'test'])
        ->name('categorization-rule/test'),
    Route::get('/categorization-rules/{id}')
        ->action([CategorizationRuleController::class, 'view'])
        ->name('categorization-rule/view'),
    Route::patch('/categorization-rules/{id}')
        ->action([CategorizationRuleController::class, 'update'])
        ->name('categorization-rule/update'),
    Route::delete('/categorization-rules/{id}')
        ->action([CategorizationRuleController::class, 'delete'])
        ->name('categorization-rule/delete'),

    Route::post('/categorization/dry-run')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CategorizationController::class, 'dryRun'])
        ->name('categorization/dry-run'),
    Route::post('/categorization/apply')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CategorizationController::class, 'apply'])
        ->name('categorization/apply'),

    Route::get('/jobs')
        ->action([JobController::class, 'index'])
        ->name('job/index'),
    Route::get('/jobs/{id}')
        ->action([JobController::class, 'view'])
        ->name('job/view'),

    Route::post('/fixed-assets/depreciate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([FixedAssetController::class, 'depreciateAll'])
        ->name('fixed-asset/depreciate-all'),
    Route::get('/fixed-assets')
        ->action([FixedAssetController::class, 'index'])
        ->name('fixed-asset/index'),
    Route::post('/fixed-assets')
        ->middleware(IdempotencyMiddleware::class)
        ->action([FixedAssetController::class, 'create'])
        ->name('fixed-asset/create'),
    Route::get('/fixed-assets/{id}')
        ->action([FixedAssetController::class, 'view'])
        ->name('fixed-asset/view'),
    Route::patch('/fixed-assets/{id}')
        ->action([FixedAssetController::class, 'update'])
        ->name('fixed-asset/update'),
    Route::delete('/fixed-assets/{id}')
        ->action([FixedAssetController::class, 'delete'])
        ->name('fixed-asset/delete'),
    Route::methods(['POST'], '/fixed-assets/{id}/restore')
        ->action([FixedAssetController::class, 'restore'])
        ->name('fixed-asset/restore'),
    Route::post('/fixed-assets/{id}/dispose')
        ->middleware(IdempotencyMiddleware::class)
        ->action([FixedAssetController::class, 'dispose'])
        ->name('fixed-asset/dispose'),
    Route::post('/fixed-assets/{id}/depreciate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([FixedAssetController::class, 'depreciate'])
        ->name('fixed-asset/depreciate'),
    Route::get('/fixed-assets/{id}/depreciation')
        ->action([FixedAssetController::class, 'depreciation'])
        ->name('fixed-asset/depreciation'),

    Route::get('/employees')
        ->action([EmployeeController::class, 'index'])
        ->name('employee/index'),
    Route::post('/employees')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmployeeController::class, 'create'])
        ->name('employee/create'),
    Route::get('/employees/documents/expiring')
        ->action([EmployeeDocumentController::class, 'expiring'])
        ->name('employee/document/expiring'),
    Route::get('/employees/calendar')
        ->action([EmployeeCalendarController::class, 'index'])
        ->name('employee/calendar/index'),
    Route::get('/employee-document-kinds')
        ->action([EmployeeDocumentKindController::class, 'index'])
        ->name('employee-document-kind/index'),
    Route::post('/employee-document-kinds')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmployeeDocumentKindController::class, 'create'])
        ->name('employee-document-kind/create'),
    Route::patch('/employee-document-kinds/{id}')
        ->action([EmployeeDocumentKindController::class, 'update'])
        ->name('employee-document-kind/update'),

    Route::get('/employees/{id}/documents')
        ->action([EmployeeDocumentController::class, 'index'])
        ->name('employee/document/index'),
    Route::post('/employees/{id}/documents')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmployeeDocumentController::class, 'create'])
        ->name('employee/document/create'),
    Route::patch('/employees/{id}/documents/{docId}')
        ->action([EmployeeDocumentController::class, 'update'])
        ->name('employee/document/update'),
    Route::delete('/employees/{id}/documents/{docId}')
        ->action([EmployeeDocumentController::class, 'delete'])
        ->name('employee/document/delete'),


    Route::get('/employees/{id}/contracts')
        ->action([EmploymentContractController::class, 'index'])
        ->name('employee/contract/index'),
    Route::post('/employees/{id}/contracts')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmploymentContractController::class, 'create'])
        ->name('employee/contract/create'),
    Route::get('/employees/{id}/contracts/{contractId}')
        ->action([EmploymentContractController::class, 'view'])
        ->name('employee/contract/view'),
    Route::patch('/employees/{id}/contracts/{contractId}')
        ->action([EmploymentContractController::class, 'update'])
        ->name('employee/contract/update'),
    Route::delete('/employees/{id}/contracts/{contractId}')
        ->action([EmploymentContractController::class, 'delete'])
        ->name('employee/contract/delete'),
    Route::post('/employees/{id}/contracts/{contractId}/activate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmploymentContractController::class, 'activate'])
        ->name('employee/contract/activate'),
    Route::post('/employees/{id}/contracts/{contractId}/terminate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmploymentContractController::class, 'terminate'])
        ->name('employee/contract/terminate'),
    Route::get('/employees/{id}/contracts/{contractId}/amendments')
        ->action([EmploymentContractController::class, 'amendments'])
        ->name('employee/contract-amendment/index'),
    Route::post('/employees/{id}/contracts/{contractId}/amendments')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmploymentContractController::class, 'createAmendment'])
        ->name('employee/contract-amendment/create'),
    Route::patch('/employees/{id}/contracts/{contractId}/amendments/{amendmentId}')
        ->action([EmploymentContractController::class, 'updateAmendment'])
        ->name('employee/contract-amendment/update'),
    Route::delete('/employees/{id}/contracts/{contractId}/amendments/{amendmentId}')
        ->action([EmploymentContractController::class, 'deleteAmendment'])
        ->name('employee/contract-amendment/delete'),
    Route::get('/employees/{id}/history')
        ->action([EmployeeHistoryController::class, 'index'])
        ->name('employee/history/index'),


    Route::get('/staff-positions')
        ->action([StaffPositionController::class, 'index'])
        ->name('staff-position/index'),
    Route::post('/staff-positions')
        ->middleware(IdempotencyMiddleware::class)
        ->action([StaffPositionController::class, 'create'])
        ->name('staff-position/create'),
    Route::get('/staff-positions/{id}')
        ->action([StaffPositionController::class, 'view'])
        ->name('staff-position/view'),
    Route::patch('/staff-positions/{id}')
        ->action([StaffPositionController::class, 'update'])
        ->name('staff-position/update'),
    Route::delete('/staff-positions/{id}')
        ->action([StaffPositionController::class, 'delete'])
        ->name('staff-position/delete'),
    Route::get('/staff-units')
        ->action([StaffUnitController::class, 'index'])
        ->name('staff-unit/index'),
    Route::post('/staff-units')
        ->middleware(IdempotencyMiddleware::class)
        ->action([StaffUnitController::class, 'create'])
        ->name('staff-unit/create'),
    Route::get('/staff-units/{id}')
        ->action([StaffUnitController::class, 'view'])
        ->name('staff-unit/view'),
    Route::patch('/staff-units/{id}')
        ->action([StaffUnitController::class, 'update'])
        ->name('staff-unit/update'),
    Route::delete('/staff-units/{id}')
        ->action([StaffUnitController::class, 'delete'])
        ->name('staff-unit/delete'),
    Route::post('/staff-units/{id}/release')
        ->middleware(IdempotencyMiddleware::class)
        ->action([StaffUnitController::class, 'release'])
        ->name('staff-unit/release'),
    Route::get('/staffing/coverage')
        ->action([StaffingController::class, 'coverage'])
        ->name('staffing/coverage'),

    Route::get('/hr-orders')
        ->action([HrOrderController::class, 'index'])
        ->name('hr/order/index'),
    Route::post('/hr-orders')
        ->middleware(IdempotencyMiddleware::class)
        ->action([HrOrderController::class, 'create'])
        ->name('hr/order/create'),
    Route::get('/hr-orders/{id}')
        ->action([HrOrderController::class, 'view'])
        ->name('hr/order/view'),
    Route::patch('/hr-orders/{id}')
        ->action([HrOrderController::class, 'update'])
        ->name('hr/order/update'),
    Route::delete('/hr-orders/{id}')
        ->action([HrOrderController::class, 'delete'])
        ->name('hr/order/delete'),
    Route::post('/hr-orders/{id}/sign')
        ->middleware(IdempotencyMiddleware::class)
        ->action([HrOrderController::class, 'sign'])
        ->name('hr/order/sign'),
    Route::get('/hr-orders/{id}/pdf')
        ->action([HrOrderController::class, 'pdf'])
        ->name('hr/order/pdf'),


    Route::get('/employees/{id}/education')
        ->action([EmployeeProfileController::class, 'education'])
        ->name('employee/education/index'),
    Route::post('/employees/{id}/education')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmployeeProfileController::class, 'createEducation'])
        ->name('employee/education/create'),
    Route::patch('/employees/{id}/education/{itemId}')
        ->action([EmployeeProfileController::class, 'updateEducation'])
        ->name('employee/education/update'),
    Route::delete('/employees/{id}/education/{itemId}')
        ->action([EmployeeProfileController::class, 'deleteEducation'])
        ->name('employee/education/delete'),
    Route::get('/employees/{id}/certifications')
        ->action([EmployeeProfileController::class, 'certifications'])
        ->name('employee/certification/index'),
    Route::post('/employees/{id}/certifications')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmployeeProfileController::class, 'createCertification'])
        ->name('employee/certification/create'),
    Route::patch('/employees/{id}/certifications/{itemId}')
        ->action([EmployeeProfileController::class, 'updateCertification'])
        ->name('employee/certification/update'),
    Route::delete('/employees/{id}/certifications/{itemId}')
        ->action([EmployeeProfileController::class, 'deleteCertification'])
        ->name('employee/certification/delete'),
    Route::get('/employees/{id}/military')
        ->action([EmployeeProfileController::class, 'military'])
        ->name('employee/military/view'),
    Route::put('/employees/{id}/military')
        ->action([EmployeeProfileController::class, 'saveMilitary'])
        ->name('employee/military/save'),
    Route::delete('/employees/{id}/military')
        ->action([EmployeeProfileController::class, 'deleteMilitary'])
        ->name('employee/military/delete'),
    Route::get('/employees/{id}/consents')
        ->action([EmployeeProfileController::class, 'consents'])
        ->name('employee/consent/index'),
    Route::post('/employees/{id}/consents')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmployeeProfileController::class, 'createConsent'])
        ->name('employee/consent/create'),
    Route::post('/employees/{id}/consents/{itemId}/revoke')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmployeeProfileController::class, 'revokeConsent'])
        ->name('employee/consent/revoke'),
    Route::patch('/employees/{id}/consents/{itemId}')
        ->action([EmployeeProfileController::class, 'updateConsent'])
        ->name('employee/consent/update'),
    Route::delete('/employees/{id}/consents/{itemId}')
        ->action([EmployeeProfileController::class, 'deleteConsent'])
        ->name('employee/consent/delete'),
    Route::get('/employees/{id}/contacts')
        ->action([EmployeeProfileController::class, 'contacts'])
        ->name('employee/contact/index'),
    Route::post('/employees/{id}/contacts')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmployeeProfileController::class, 'createContact'])
        ->name('employee/contact/create'),
    Route::patch('/employees/{id}/contacts/{itemId}')
        ->action([EmployeeProfileController::class, 'updateContact'])
        ->name('employee/contact/update'),
    Route::delete('/employees/{id}/contacts/{itemId}')
        ->action([EmployeeProfileController::class, 'deleteContact'])
        ->name('employee/contact/delete'),

    Route::put('/employees/{id}/user')
        ->action([EmployeeController::class, 'updateUser'])
        ->name('employee-user/update'),
    Route::get('/employees/{id}')
        ->action([EmployeeController::class, 'view'])
        ->name('employee/view'),
    Route::patch('/employees/{id}')
        ->action([EmployeeController::class, 'update'])
        ->name('employee/update'),
    Route::delete('/employees/{id}')
        ->action([EmployeeController::class, 'delete'])
        ->name('employee/delete'),
    Route::post('/employees/{id}/terminate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EmployeeController::class, 'terminate'])
        ->name('employee/terminate'),

    Route::get('/payroll/policies/current')
        ->action([PayrollPolicyController::class, 'current'])
        ->name('payroll-policy/current'),
    Route::get('/payroll/policies')
        ->action([PayrollPolicyController::class, 'index'])
        ->name('payroll-policy/index'),
    Route::post('/payroll/policies')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PayrollPolicyController::class, 'create'])
        ->name('payroll-policy/create'),
    Route::get('/payroll/policies/{id}')
        ->action([PayrollPolicyController::class, 'view'])
        ->name('payroll-policy/view'),
    Route::patch('/payroll/policies/{id}')
        ->action([PayrollPolicyController::class, 'update'])
        ->name('payroll-policy/update'),
    Route::get('/payroll/calendars/{year}/source-preview')
        ->action([ProductionCalendarController::class, 'sourcePreview'])
        ->name('payroll-calendar/source-preview'),
    Route::post('/payroll/calendars/{year}/sync')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ProductionCalendarController::class, 'sync'])
        ->name('payroll-calendar/sync'),
    Route::get('/payroll/calendars/{year}')
        ->action([ProductionCalendarController::class, 'view'])
        ->name('payroll-calendar/view'),
    Route::put('/payroll/calendars/{year}')
        ->action([ProductionCalendarController::class, 'update'])
        ->name('payroll-calendar/update'),
    Route::post('/payroll/calendars/{year}/bulk')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ProductionCalendarController::class, 'bulk'])
        ->name('payroll-calendar/bulk'),
    Route::post('/payroll/calendars/{year}/reset')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ProductionCalendarController::class, 'reset'])
        ->name('payroll-calendar/reset'),
    Route::get('/payroll/profiles/{employeeId}')
        ->action([PayrollProfileController::class, 'view'])
        ->name('payroll/profile/view'),
    Route::put('/payroll/profiles/{employeeId}')
        ->action([PayrollProfileController::class, 'update'])
        ->name('payroll/profile/update'),
    Route::get('/payroll/adjustments')
        ->action([PayrollAdjustmentController::class, 'index'])
        ->name('payroll/adjustment/index'),
    Route::post('/payroll/adjustments')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PayrollAdjustmentController::class, 'create'])
        ->name('payroll/adjustment/create'),
    Route::get('/payroll/adjustments/{id}')
        ->action([PayrollAdjustmentController::class, 'view'])
        ->name('payroll/adjustment/view'),
    Route::patch('/payroll/adjustments/{id}')
        ->action([PayrollAdjustmentController::class, 'update'])
        ->name('payroll/adjustment/update'),
    Route::delete('/payroll/adjustments/{id}')
        ->action([PayrollAdjustmentController::class, 'delete'])
        ->name('payroll/adjustment/delete'),

    Route::get('/payroll/sick-leaves')
        ->action([SickLeaveController::class, 'index'])
        ->name('payroll/sick-leave/index'),
    Route::post('/payroll/sick-leaves')
        ->middleware(IdempotencyMiddleware::class)
        ->action([SickLeaveController::class, 'create'])
        ->name('payroll/sick-leave/create'),
    Route::post('/payroll/sick-leaves/calculate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([SickLeaveController::class, 'calculate'])
        ->name('payroll/sick-leave/calculate'),
    Route::get('/payroll/sick-leaves/{id}')
        ->action([SickLeaveController::class, 'view'])
        ->name('payroll/sick-leave/view'),
    Route::patch('/payroll/sick-leaves/{id}')
        ->action([SickLeaveController::class, 'update'])
        ->name('payroll/sick-leave/update'),
    Route::delete('/payroll/sick-leaves/{id}')
        ->action([SickLeaveController::class, 'delete'])
        ->name('payroll/sick-leave/delete'),
    Route::post('/payroll/sick-leaves/{id}/approve')
        ->middleware(IdempotencyMiddleware::class)
        ->action([SickLeaveController::class, 'approve'])
        ->name('payroll/sick-leave/approve'),
    Route::post('/payroll/sick-leaves/{id}/cancel')
        ->middleware(IdempotencyMiddleware::class)
        ->action([SickLeaveController::class, 'cancel'])
        ->name('payroll/sick-leave/cancel'),

    Route::get('/payroll/vacations')
        ->action([VacationController::class, 'index'])
        ->name('payroll/vacation/index'),
    Route::post('/payroll/vacations/calculate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VacationController::class, 'calculate'])
        ->name('payroll/vacation/calculate'),
    Route::post('/payroll/vacations')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VacationController::class, 'create'])
        ->name('payroll/vacation/create'),
    Route::get('/payroll/vacations/{id}')
        ->action([VacationController::class, 'view'])
        ->name('payroll/vacation/view'),
    Route::patch('/payroll/vacations/{id}')
        ->action([VacationController::class, 'update'])
        ->name('payroll/vacation/update'),
    Route::delete('/payroll/vacations/{id}')
        ->action([VacationController::class, 'delete'])
        ->name('payroll/vacation/delete'),
    Route::post('/payroll/vacations/{id}/approve')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VacationController::class, 'approve'])
        ->name('payroll/vacation/approve'),
    Route::post('/payroll/vacations/{id}/pay')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VacationController::class, 'pay'])
        ->name('payroll/vacation/pay'),
    Route::post('/payroll/vacations/{id}/cancel')
        ->middleware(IdempotencyMiddleware::class)
        ->action([VacationController::class, 'cancel'])
        ->name('payroll/vacation/cancel'),

    Route::get('/payroll/benefits')
        ->action([BenefitController::class, 'index'])
        ->name('payroll/benefit/index'),
    Route::post('/payroll/benefits/calculate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BenefitController::class, 'calculate'])
        ->name('payroll/benefit/calculate'),
    Route::post('/payroll/benefits')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BenefitController::class, 'create'])
        ->name('payroll/benefit/create'),
    Route::get('/payroll/benefits/{id}')
        ->action([BenefitController::class, 'view'])
        ->name('payroll/benefit/view'),
    Route::patch('/payroll/benefits/{id}')
        ->action([BenefitController::class, 'update'])
        ->name('payroll/benefit/update'),
    Route::delete('/payroll/benefits/{id}')
        ->action([BenefitController::class, 'delete'])
        ->name('payroll/benefit/delete'),
    Route::post('/payroll/benefits/{id}/approve')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BenefitController::class, 'approve'])
        ->name('payroll/benefit/approve'),
    Route::post('/payroll/benefits/{id}/pay')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BenefitController::class, 'pay'])
        ->name('payroll/benefit/pay'),
    Route::post('/payroll/benefits/{id}/cancel')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BenefitController::class, 'cancel'])
        ->name('payroll/benefit/cancel'),

    Route::get('/payroll/severance')
        ->action([SeveranceController::class, 'index'])
        ->name('payroll/severance/index'),
    Route::post('/payroll/severance/calculate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([SeveranceController::class, 'calculate'])
        ->name('payroll/severance/calculate'),
    Route::post('/payroll/severance')
        ->middleware(IdempotencyMiddleware::class)
        ->action([SeveranceController::class, 'create'])
        ->name('payroll/severance/create'),
    Route::get('/payroll/severance/{id}')
        ->action([SeveranceController::class, 'view'])
        ->name('payroll/severance/view'),
    Route::patch('/payroll/severance/{id}')
        ->action([SeveranceController::class, 'update'])
        ->name('payroll/severance/update'),
    Route::delete('/payroll/severance/{id}')
        ->action([SeveranceController::class, 'delete'])
        ->name('payroll/severance/delete'),
    Route::post('/payroll/severance/{id}/approve')
        ->middleware(IdempotencyMiddleware::class)
        ->action([SeveranceController::class, 'approve'])
        ->name('payroll/severance/approve'),
    Route::post('/payroll/severance/{id}/pay')
        ->middleware(IdempotencyMiddleware::class)
        ->action([SeveranceController::class, 'pay'])
        ->name('payroll/severance/pay'),
    Route::post('/payroll/severance/{id}/cancel')
        ->middleware(IdempotencyMiddleware::class)
        ->action([SeveranceController::class, 'cancel'])
        ->name('payroll/severance/cancel'),

    Route::get('/payroll/enforcement-documents')
        ->action([EnforcementController::class, 'index'])
        ->name('payroll/enforcement-document/index'),
    Route::post('/payroll/enforcement-documents')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EnforcementController::class, 'create'])
        ->name('payroll/enforcement-document/create'),
    Route::get('/payroll/enforcement-documents/{id}')
        ->action([EnforcementController::class, 'view'])
        ->name('payroll/enforcement-document/view'),
    Route::patch('/payroll/enforcement-documents/{id}')
        ->action([EnforcementController::class, 'update'])
        ->name('payroll/enforcement-document/update'),
    Route::delete('/payroll/enforcement-documents/{id}')
        ->action([EnforcementController::class, 'delete'])
        ->name('payroll/enforcement-document/delete'),
    Route::get('/payroll/enforcement/withholdings')
        ->action([EnforcementController::class, 'withholdings'])
        ->name('payroll/enforcement/withholding/index'),
    Route::post('/payroll/enforcement/withholdings/{id}/transfer')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EnforcementController::class, 'transfer'])
        ->name('payroll/enforcement/withholding/transfer'),
    Route::post('/payroll/enforcement/withholdings/{id}/mark-transferred')
        ->middleware(IdempotencyMiddleware::class)
        ->action([EnforcementController::class, 'markTransferred'])
        ->name('payroll/enforcement/withholding/mark-transferred'),
    Route::get('/payroll/enforcement/register')
        ->action([EnforcementController::class, 'register'])
        ->name('payroll/enforcement/register'),

    Route::get('/payroll/tax-reports/6-ndfl')
        ->action([NdflReportController::class, 'report6Ndfl'])
        ->name('payroll/tax-report/6-ndfl'),
    Route::get('/payroll/tax-reports/2-ndfl')
        ->action([NdflReportController::class, 'report2Ndfl'])
        ->name('payroll/tax-report/2-ndfl'),
    Route::post('/payroll/tax-reports/6-ndfl/exports')
        ->middleware(IdempotencyMiddleware::class)
        ->action([NdflReportController::class, 'export6Ndfl'])
        ->name('payroll/tax-report/6-ndfl-export'),
    Route::post('/payroll/tax-reports/2-ndfl/exports')
        ->middleware(IdempotencyMiddleware::class)
        ->action([NdflReportController::class, 'export2Ndfl'])
        ->name('payroll/tax-report/2-ndfl-export'),
    Route::get('/payroll/tax-reports/exports')
        ->action([NdflReportController::class, 'exports'])
        ->name('payroll/tax-report/export/index'),
    Route::get('/payroll/tax-reports/exports/{id}/download')
        ->action([NdflReportController::class, 'download'])
        ->name('payroll/tax-report/export/download'),
    Route::get('/payroll/tax-reports/exports/{id}')
        ->action([NdflReportController::class, 'exportView'])
        ->name('payroll/tax-report/export/view'),

    Route::get('/payroll/debts')
        ->action([PayrollDebtController::class, 'index'])
        ->name('payroll/debt/index'),
    Route::get('/payroll/debts/employees')
        ->action([PayrollDebtController::class, 'employees'])
        ->name('payroll/debt/employees'),
    Route::get('/payroll/debts/employees/{employeeId}')
        ->action([PayrollDebtController::class, 'employeeDetail'])
        ->name('payroll/debt/employee'),

    Route::get('/payroll/employees/{employeeId}/history')
        ->action([PayrollEmployeeHistoryController::class, 'index'])
        ->name('payroll/employee-history/index'),

    Route::post('/payroll/calculate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PayrollController::class, 'calculate'])
        ->name('payroll/calculate'),
    Route::get('/payroll')
        ->action([PayrollController::class, 'index'])
        ->name('payroll/index'),
    Route::post('/payroll')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PayrollController::class, 'create'])
        ->name('payroll/create'),
    Route::post('/payroll/{id}/recalculate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PayrollController::class, 'recalculate'])
        ->name('payroll/recalculate'),
    Route::get('/payroll/{id}')
        ->action([PayrollController::class, 'view'])
        ->name('payroll/view'),
    Route::patch('/payroll/{id}')
        ->action([PayrollController::class, 'update'])
        ->name('payroll/update'),
    Route::delete('/payroll/{id}')
        ->action([PayrollController::class, 'delete'])
        ->name('payroll/delete'),
    Route::post('/payroll/{id}/pay')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PayrollController::class, 'pay'])
        ->name('payroll/pay'),
    Route::post('/payroll/{id}/cancel')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PayrollController::class, 'cancel'])
        ->name('payroll/cancel'),

    Route::get('/products')
        ->action([ProductController::class, 'index'])
        ->name('product/index'),
    Route::post('/products')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ProductController::class, 'create'])
        ->name('product/create'),
    Route::get('/products/filter-options')
        ->action([ProductController::class, 'filterOptions'])
        ->name('product/filter-options'),
    Route::get('/products/next-sku')
        ->action([ProductController::class, 'nextSku'])
        ->name('product/next-sku'),
    Route::get('/products/{id}')
        ->action([ProductController::class, 'view'])
        ->name('product/view'),
    Route::patch('/products/{id}')
        ->action([ProductController::class, 'update'])
        ->name('product/update'),
    Route::delete('/products/{id}')
        ->action([ProductController::class, 'delete'])
        ->name('product/delete'),

    Route::get('/product-folders')
        ->action([ProductFolderController::class, 'index'])
        ->name('product/folder-index'),
    Route::post('/product-folders')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ProductFolderController::class, 'create'])
        ->name('product/folder-create'),
    Route::get('/product-folders/{id}')
        ->action([ProductFolderController::class, 'view'])
        ->name('product/folder-view'),
    Route::patch('/product-folders/{id}')
        ->action([ProductFolderController::class, 'update'])
        ->name('product/folder-update'),
    Route::delete('/product-folders/{id}')
        ->action([ProductFolderController::class, 'delete'])
        ->name('product/folder-delete'),

        Route::get('/warehouses')
        ->action([WarehouseController::class, 'index'])
        ->name('warehouse/index'),
    Route::post('/warehouses')
        ->middleware(IdempotencyMiddleware::class)
        ->action([WarehouseController::class, 'create'])
        ->name('warehouse/create'),
    Route::get('/warehouses/{id}')
        ->action([WarehouseController::class, 'view'])
        ->name('warehouse/view'),
    Route::patch('/warehouses/{id}')
        ->action([WarehouseController::class, 'update'])
        ->name('warehouse/update'),
    Route::delete('/warehouses/{id}')
        ->action([WarehouseController::class, 'delete'])
        ->name('warehouse/delete'),

    Route::get('/stock-movements')
        ->action([StockController::class, 'index'])
        ->name('stock/movement-index'),
    Route::post('/stock-movements')
        ->middleware(IdempotencyMiddleware::class)
        ->action([StockController::class, 'create'])
        ->name('stock/movement-create'),
    Route::get('/stock-movements/{id}')
        ->action([StockController::class, 'view'])
        ->name('stock/movement-view'),
    Route::patch('/stock-movements/{id}')
        ->action([StockController::class, 'update'])
        ->name('stock/movement-update'),
    Route::delete('/stock-movements/{id}')
        ->action([StockController::class, 'delete'])
        ->name('stock/movement-delete'),
    Route::get('/stock/balances')
        ->action([StockController::class, 'balances'])
        ->name('stock/balances'),
    Route::post('/stock/recalculate-valuation')
        ->action([StockController::class, 'recalculateValuation'])
        ->name('stock/recalculate-valuation'),
    Route::get('/stock/receipts')
        ->action([StockReceiptController::class, 'index'])
        ->name('stock/receipt-index'),
    Route::get('/stock/receipts/export')
        ->action([StockReceiptController::class, 'export'])
        ->name('stock/receipt-export'),
    Route::get('/stock/receipts/next-number')
        ->action([StockReceiptController::class, 'nextNumber'])
        ->name('stock/receipt-next-number'),
    Route::post('/stock/receipts')
        ->middleware(IdempotencyMiddleware::class)
        ->action([StockReceiptController::class, 'create'])
        ->name('stock/receipt-create'),
    Route::get('/stock/receipts/{id}')
        ->action([StockReceiptController::class, 'view'])
        ->name('stock/receipt-view'),
    Route::patch('/stock/receipts/{id}')
        ->action([StockReceiptController::class, 'update'])
        ->name('stock/receipt-update'),
    Route::delete('/stock/receipts/{id}')
        ->action([StockReceiptController::class, 'delete'])
        ->name('stock/receipt-delete'),
    Route::post('/stock/receipts/{id}/post')
        ->middleware(IdempotencyMiddleware::class)
        ->action([StockReceiptController::class, 'post'])
        ->name('stock/receipt-post'),
    Route::get('/reports/inventory-valuation')
        ->action([InventoryReportController::class, 'valuation'])
        ->name('stock/inventory-valuation'),

    Route::get('/inventory/stock')
        ->action([InventoryController::class, 'stock'])
        ->name('inventory/stock'),
    Route::get('/inventory/stock/{productId}/{warehouseId}')
        ->action([InventoryController::class, 'stockView'])
        ->name('inventory/stock-view'),
    Route::get('/inventory/movements')
        ->action([InventoryController::class, 'movements'])
        ->name('inventory/movements'),
    Route::post('/inventory/movements')
        ->middleware(IdempotencyMiddleware::class)
        ->action([InventoryController::class, 'createMovement'])
        ->name('inventory/movement-create'),
    Route::get('/inventory/movements/{id}')
        ->action([InventoryController::class, 'movementView'])
        ->name('inventory/movement-view'),
    Route::get('/inventory/turnover')
        ->action([InventoryController::class, 'turnover'])
        ->name('inventory/turnover'),
    Route::post('/inventory/reserve')
        ->middleware(IdempotencyMiddleware::class)
        ->action([InventoryController::class, 'reserve'])
        ->name('inventory/reserve'),
    Route::post('/inventory/unreserve')
        ->middleware(IdempotencyMiddleware::class)
        ->action([InventoryController::class, 'unreserve'])
        ->name('inventory/unreserve'),

    Route::get('/purchase-requests')
        ->action([PurchaseRequestController::class, 'index'])
        ->name('purchase-request/index'),
    Route::post('/purchase-requests')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PurchaseRequestController::class, 'create'])
        ->name('purchase-request/create'),
    // Литеральный маршрут обязан быть до `/purchase-requests/{id}`.
    Route::get('/purchase-requests/approval-queue')
        ->action([PurchaseRequestController::class, 'approvalQueue'])
        ->name('purchase-request/approval-queue'),
    Route::get('/purchase-requests/{id}')
        ->action([PurchaseRequestController::class, 'view'])
        ->name('purchase-request/view'),
    Route::patch('/purchase-requests/{id}')
        ->action([PurchaseRequestController::class, 'update'])
        ->name('purchase-request/update'),
    Route::delete('/purchase-requests/{id}')
        ->action([PurchaseRequestController::class, 'delete'])
        ->name('purchase-request/delete'),
    Route::post('/purchase-requests/{id}/approve')
        ->action([PurchaseRequestController::class, 'approve'])
        ->name('purchase-request/approve'),
    Route::post('/purchase-requests/{id}/reject')
        ->action([PurchaseRequestController::class, 'reject'])
        ->name('purchase-request/reject'),
    Route::post('/purchase-requests/{id}/cancel')
        ->action([PurchaseRequestController::class, 'cancel'])
        ->name('purchase-request/cancel'),

    Route::get('/purchase-batches')
        ->action([PurchaseBatchController::class, 'index'])
        ->name('purchase-batch/index'),
    Route::post('/purchase-batches')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PurchaseBatchController::class, 'create'])
        ->name('purchase-batch/create'),
    // Вложенные маршруты объявлены до карточки `/purchase-batches/{id}`.
    Route::get('/purchase-batches/{id}/pdf')
        ->action([PurchaseBatchController::class, 'pdf'])
        ->name('purchase-batch/pdf'),
    Route::post('/purchase-batches/{id}/email')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PurchaseBatchController::class, 'email'])
        ->name('purchase-batch/email'),
    Route::post('/purchase-batches/{id}/mark-sent')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PurchaseBatchController::class, 'markSent'])
        ->name('purchase-batch/mark-sent'),
    Route::get('/purchase-batches/{id}')
        ->action([PurchaseBatchController::class, 'view'])
        ->name('purchase-batch/view'),

    Route::get('/document-templates')
        ->action([DocumentTemplateController::class, 'index'])
        ->name('document-template/index'),
    Route::get('/document-templates/placeholders')
        ->action([DocumentTemplateController::class, 'placeholders'])
        ->name('document-template/placeholders'),
    Route::post('/document-templates')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DocumentTemplateController::class, 'create'])
        ->name('document-template/create'),
    Route::get('/document-templates/{id}')
        ->action([DocumentTemplateController::class, 'view'])
        ->name('document-template/view'),
    Route::patch('/document-templates/{id}')
        ->action([DocumentTemplateController::class, 'update'])
        ->name('document-template/update'),
    Route::get('/document-templates/{id}/download')
        ->action([DocumentTemplateController::class, 'download'])
        ->name('document-template/download'),
    Route::post('/document-templates/{id}/file')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DocumentTemplateController::class, 'replaceFile'])
        ->name('document-template/replace-file'),
    Route::delete('/document-templates/{id}')
        ->action([DocumentTemplateController::class, 'delete'])
        ->name('document-template/delete'),

    Route::get('/projects')
        ->action([ProjectController::class, 'index'])
        ->name('project/index'),
    Route::post('/projects')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ProjectController::class, 'create'])
        ->name('project/create'),
    // Литерал /projects/names регистрируется ДО /projects/{id}.
    Route::get('/projects/names')
        ->action([ProjectController::class, 'names'])
        ->name('project/names'),
    Route::get('/projects/{id}')
        ->action([ProjectController::class, 'view'])
        ->name('project/view'),
    Route::patch('/projects/{id}')
        ->action([ProjectController::class, 'update'])
        ->name('project/update'),
    Route::delete('/projects/{id}')
        ->action([ProjectController::class, 'delete'])
        ->name('project/delete'),
    Route::post('/projects/{id}/restore')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ProjectController::class, 'restore'])
        ->name('project/restore'),
    Route::get('/projects/{id}/plan-vs-fact')
        ->action([ProjectController::class, 'planVsFact'])
        ->name('project/plan-vs-fact'),
    Route::get('/projects/{id}/members')
        ->action([ProjectController::class, 'members'])
        ->name('project/members'),
    Route::post('/projects/{id}/members')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ProjectController::class, 'addMember'])
        ->name('project/member-create'),
    Route::delete('/projects/{id}/members/{userId}')
        ->action([ProjectController::class, 'removeMember'])
        ->name('project/member-delete'),

    // Группа компаний: литерал /legal-entities/consolidated-report
    // регистрируется ДО /legal-entities/{id}, иначе {id} съедает его.
    Route::get('/legal-entities')
        ->action([LegalEntityController::class, 'index'])
        ->name('legal-entity/index'),
    Route::post('/legal-entities')
        ->middleware(IdempotencyMiddleware::class)
        ->action([LegalEntityController::class, 'create'])
        ->name('legal-entity/create'),
    Route::get('/legal-entities/names')
        ->action([LegalEntityController::class, 'names'])
        ->name('legal-entity/names'),
    Route::get('/legal-entities/consolidated-report')
        ->action([LegalEntityController::class, 'consolidated'])
        ->name('legal-entity/consolidated'),
    Route::get('/legal-entities/requisites')
        ->action([LegalEntityRequisiteController::class, 'index'])
        ->name('legal-entity/requisite-index'),
    Route::get('/legal-entities/{id}')
        ->action([LegalEntityController::class, 'view'])
        ->name('legal-entity/view'),
    Route::get('/legal-entities/{id}/requisites')
        ->action([LegalEntityRequisiteController::class, 'list'])
        ->name('legal-entity/requisite-list'),
    Route::post('/legal-entities/{id}/requisites')
        ->middleware(IdempotencyMiddleware::class)
        ->action([LegalEntityRequisiteController::class, 'create'])
        ->name('legal-entity/requisite-create'),
    Route::patch('/legal-entities/{id}/requisites/{requisiteId}')
        ->action([LegalEntityRequisiteController::class, 'update'])
        ->name('legal-entity/requisite-update'),
    Route::delete('/legal-entities/{id}/requisites/{requisiteId}')
        ->action([LegalEntityRequisiteController::class, 'delete'])
        ->name('legal-entity/requisite-delete'),
    Route::patch('/legal-entities/{id}')
        ->action([LegalEntityController::class, 'update'])
        ->name('legal-entity/update'),
    Route::delete('/legal-entities/{id}')
        ->action([LegalEntityController::class, 'delete'])
        ->name('legal-entity/delete'),
    Route::get('/legal-entities/{id}/consolidated-report')
        ->action([LegalEntityController::class, 'consolidatedReport'])
        ->name('legal-entity/consolidated-report'),
    Route::get('/legal-entities/{id}/access')
        ->action([LegalEntityController::class, 'accessList'])
        ->name('legal-entity/access-list'),
    Route::post('/legal-entities/{id}/access')
        ->middleware(IdempotencyMiddleware::class)
        ->action([LegalEntityController::class, 'accessCreate'])
        ->name('legal-entity/access-create'),
    Route::delete('/legal-entities/{id}/access/{userId}')
        ->action([LegalEntityController::class, 'accessDelete'])
        ->name('legal-entity/access-delete'),

    Route::get('/payment-requests')
        ->action([PaymentRequestController::class, 'index'])
        ->name('payment-request/index'),
    Route::post('/payment-requests')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PaymentRequestController::class, 'create'])
        ->name('payment-request/create'),
    Route::get('/payment-requests/traffic-light-preview')
        ->action([PaymentRequestController::class, 'trafficLightPreview'])
        ->name('payment-request/traffic-light-preview'),
    Route::get('/payment-requests/{id}')
        ->action([PaymentRequestController::class, 'view'])
        ->name('payment-request/view'),
    Route::patch('/payment-requests/{id}')
        ->action([PaymentRequestController::class, 'update'])
        ->name('payment-request/update'),
    Route::delete('/payment-requests/{id}')
        ->action([PaymentRequestController::class, 'delete'])
        ->name('payment-request/delete'),
    Route::post('/payment-requests/{id}/submit')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PaymentRequestController::class, 'submit'])
        ->name('payment-request/submit'),
    Route::post('/payment-requests/{id}/resend-approval')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PaymentRequestController::class, 'resendApproval'])
        ->name('payment-request/resend-approval'),
    Route::post('/payment-requests/{id}/approve')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PaymentRequestController::class, 'approve'])
        ->name('payment-request/approve'),
    Route::post('/payment-requests/{id}/reject')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PaymentRequestController::class, 'reject'])
        ->name('payment-request/reject'),
    Route::post('/payment-requests/{id}/pay')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PaymentRequestController::class, 'pay'])
        ->name('payment-request/pay'),
    Route::get('/payment-requests/{id}/traffic-light')
        ->action([PaymentRequestController::class, 'trafficLight'])
        ->name('payment-request/traffic-light'),

    // Передача согласованных заявок «на исполнение» в банк (P3).
    Route::post('/payment-requests/{id}/bank/submit')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PaymentExecutionController::class, 'submit'])
        ->name('payment-request/bank-submit'),
    Route::post('/payment-requests/{id}/bank/unsubmit')
        ->middleware(IdempotencyMiddleware::class)
        ->action([PaymentExecutionController::class, 'unsubmit'])
        ->name('payment-request/bank-unsubmit'),
    Route::get('/payment-requests/{id}/bank/status')
        ->action([PaymentExecutionController::class, 'bankStatus'])
        ->name('payment-request/bank-status'),
    Route::get('/payment-submissions')
        ->action([PaymentExecutionController::class, 'index'])
        ->name('payment-submission/index'),
    Route::get('/payment-exports/{id}')
        ->action([PaymentExecutionController::class, 'export'])
        ->name('payment-export/view'),
    Route::post('/bank/webhook/{provider}/{secret}')
        ->action([BankWebhookController::class, 'handle'])
        ->name('bank/webhook'),

    Route::get('/approval/{token}')
        ->action([ExternalApprovalController::class, 'view'])
        ->name('external-approval/view'),
    Route::post('/approval/{token}/approve')
        ->action([ExternalApprovalController::class, 'approve'])
        ->name('external-approval/approve'),
    Route::post('/approval/{token}/reject')
        ->action([ExternalApprovalController::class, 'reject'])
        ->name('external-approval/reject'),
    Route::post('/webhooks/telegram')
        ->action([WebhookController::class, 'telegram'])
        ->name('webhook/telegram'),
    Route::post('/webhooks/max')
        ->action([WebhookController::class, 'max'])
        ->name('webhook/max'),

    Route::get('/approval-routes')
        ->action([ApprovalRouteController::class, 'index'])
        ->name('approval-route/index'),
    Route::post('/approval-routes')
        ->middleware(IdempotencyMiddleware::class)
        ->action([ApprovalRouteController::class, 'create'])
        ->name('approval-route/create'),
    Route::get('/approval-routes/{id}')
        ->action([ApprovalRouteController::class, 'view'])
        ->name('approval-route/view'),
    Route::patch('/approval-routes/{id}')
        ->action([ApprovalRouteController::class, 'update'])
        ->name('approval-route/update'),
    Route::delete('/approval-routes/{id}')
        ->action([ApprovalRouteController::class, 'delete'])
        ->name('approval-route/delete'),

    // --- Модуль Bot: боты мессенджеров для ввода операций (этап P6) ---
    // Webhook публичный: доступ определяется секретом (URL + заголовок мессенджера).
    Route::post('/bot/webhook/{provider}/{secret}')
        ->action([BotWebhookController::class, 'webhook'])
        ->name('bot/webhook'),
    // Привязка аккаунта: любой аутентифицированный сотрудник.
    Route::post('/bot/link-code')
        ->middleware(IdempotencyMiddleware::class)
        ->action([BotLinkController::class, 'createCode'])
        ->name('bot/link-code'),
    Route::delete('/bot/link')
        ->action([BotLinkController::class, 'deleteLinks'])
        ->name('bot/link-delete'),
    Route::get('/bot/links')
        ->action([BotLinkController::class, 'listLinks'])
        ->name('bot/link-list'),
    // Настройки ботов — admin.
    Route::get('/bot/settings')
        ->action([BotSettingsController::class, 'index'])
        ->name('bot/settings'),
    Route::patch('/bot/settings')
        ->action([BotSettingsController::class, 'update'])
        ->name('bot/settings/update'),

    // --- Модуль CrmAutomation: триггеры и действия для CRM ---
    // Имена маршрутов начинаются с `crm-automation/`, поэтому выключение
    // модуля блокирует все endpoints, не затрагивая существующий `crm/*`.
    Route::get('/crm/automation/action-types')
        ->action([CrmAutomationActionTypeController::class, 'index'])
        ->name('crm-automation/action-type-index'),
    Route::post('/crm/automation/sync')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CrmAutomationActionTypeController::class, 'sync'])
        ->name('crm-automation/sync'),
    Route::get('/crm/automation/meta')
        ->action([CrmAutomationActionTypeController::class, 'meta'])
        ->name('crm-automation/meta'),
    Route::get('/crm/automation/templates')
        ->action([CrmAutomationTemplateController::class, 'index'])
        ->name('crm-automation/template-index'),

    Route::get('/crm/automation/logs')
        ->action([CrmAutomationLogController::class, 'index'])
        ->name('crm-automation/log-index'),
    Route::get('/crm/automation/logs/{id}')
        ->action([CrmAutomationLogController::class, 'view'])
        ->name('crm-automation/log-view'),

    Route::get('/crm/automation/draft')
        ->action([CrmAutomationDraftController::class, 'view'])
        ->name('crm-automation/draft-view'),
    Route::put('/crm/automation/draft')
        ->action([CrmAutomationDraftController::class, 'save'])
        ->name('crm-automation/draft-save'),
    Route::delete('/crm/automation/draft')
        ->action([CrmAutomationDraftController::class, 'delete'])
        ->name('crm-automation/draft-delete'),

    // Литеральный `reorder` регистрируется ДО `{id}`.
    Route::post('/crm/automation/rules/reorder')
        ->action([CrmAutomationRuleController::class, 'reorder'])
        ->name('crm-automation/rule-reorder'),
    Route::get('/crm/automation/rules')
        ->action([CrmAutomationRuleController::class, 'index'])
        ->name('crm-automation/rule-index'),
    Route::post('/crm/automation/rules')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CrmAutomationRuleController::class, 'create'])
        ->name('crm-automation/rule-create'),
    Route::get('/crm/automation/rules/{id}')
        ->action([CrmAutomationRuleController::class, 'view'])
        ->name('crm-automation/rule-view'),
    Route::patch('/crm/automation/rules/{id}')
        ->action([CrmAutomationRuleController::class, 'update'])
        ->name('crm-automation/rule-update'),
    Route::delete('/crm/automation/rules/{id}')
        ->action([CrmAutomationRuleController::class, 'delete'])
        ->name('crm-automation/rule-delete'),
    Route::post('/crm/automation/rules/{id}/activate')
        ->action([CrmAutomationRuleController::class, 'activate'])
        ->name('crm-automation/rule-activate'),
    Route::post('/crm/automation/rules/{id}/deactivate')
        ->action([CrmAutomationRuleController::class, 'deactivate'])
        ->name('crm-automation/rule-deactivate'),
    Route::post('/crm/automation/rules/{id}/test')
        ->action([CrmAutomationRuleController::class, 'test'])
        ->name('crm-automation/rule-test'),
    Route::post('/crm/automation/rules/{id}/duplicate')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CrmAutomationRuleController::class, 'duplicate'])
        ->name('crm-automation/rule-duplicate'),
    Route::post('/crm/automation/rules/{id}/run')
        ->middleware(IdempotencyMiddleware::class)
        ->action([CrmAutomationRuleController::class, 'run'])
        ->name('crm-automation/rule-run'),

    // --- Модуль Deal: CRM-сделки, воронки, стадии, типы, теги (этап P4) ---
    // Справочники CRM.
    Route::get('/deal-pipelines')
        ->action([DealPipelineController::class, 'index'])
        ->name('deal-pipeline/index'),
    Route::post('/deal-pipelines')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealPipelineController::class, 'create'])
        ->name('deal-pipeline/create'),
    Route::patch('/deal-pipelines/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealPipelineController::class, 'update'])
        ->name('deal-pipeline/update'),
    Route::delete('/deal-pipelines/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealPipelineController::class, 'delete'])
        ->name('deal-pipeline/delete'),

    // Литерал /deal-stages/reorder — до /deal-stages/{id}.
    Route::post('/deal-stages/reorder')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealStageController::class, 'reorder'])
        ->name('deal-stage/reorder'),
    Route::post('/deal-stages')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealStageController::class, 'create'])
        ->name('deal-stage/create'),
    Route::patch('/deal-stages/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealStageController::class, 'update'])
        ->name('deal-stage/update'),
    Route::delete('/deal-stages/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealStageController::class, 'delete'])
        ->name('deal-stage/delete'),

    Route::get('/deal-types')
        ->action([DealTypeController::class, 'index'])
        ->name('deal-type/index'),
    Route::post('/deal-types')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealTypeController::class, 'create'])
        ->name('deal-type/create'),
    Route::patch('/deal-types/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealTypeController::class, 'update'])
        ->name('deal-type/update'),
    Route::delete('/deal-types/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealTypeController::class, 'delete'])
        ->name('deal-type/delete'),

    Route::post('/deal-tags/reorder')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealTagController::class, 'reorder'])
        ->name('deal-tag/reorder'),
    Route::get('/deal-tags')
        ->action([DealTagController::class, 'index'])
        ->name('deal-tag/index'),
    Route::post('/deal-tags')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealTagController::class, 'create'])
        ->name('deal-tag/create'),
    Route::patch('/deal-tags/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealTagController::class, 'update'])
        ->name('deal-tag/update'),
    Route::delete('/deal-tags/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealTagController::class, 'delete'])
        ->name('deal-tag/delete'),

    // Пользовательские поля сделок: литерал /reorder — до /{id}.
    Route::post('/deal-custom-fields/reorder')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealCustomFieldController::class, 'reorder'])
        ->name('deal-custom-field/reorder'),
    Route::get('/deal-custom-fields')
        ->action([DealCustomFieldController::class, 'index'])
        ->name('deal-custom-field/index'),
    Route::post('/deal-custom-fields')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealCustomFieldController::class, 'create'])
        ->name('deal-custom-field/create'),
    Route::patch('/deal-custom-fields/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealCustomFieldController::class, 'update'])
        ->name('deal-custom-field/update'),
    Route::delete('/deal-custom-fields/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealCustomFieldController::class, 'delete'])
        ->name('deal-custom-field/delete'),

    // Литералы /deals/kanban, /deals/automation/preview, /deals/export,
    // /deals/import и /deals/bulk — строго до /deals/{id}.
    Route::get('/deals/kanban')
        ->action([DealKanbanController::class, 'index'])
        ->name('deal/kanban'),
    Route::get('/deals/automation/preview')
        ->action([DealController::class, 'automationPreview'])
        ->name('deal/automation-preview'),
    Route::get('/deals/export')
        ->action([DealExportController::class, 'index'])
        ->name('deal/export'),
    Route::post('/deals/import')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealImportController::class, 'create'])
        ->name('deal/import'),
    Route::post('/deals/bulk')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealBulkController::class, 'create'])
        ->name('deal/bulk'),
    Route::get('/deals')
        ->action([DealController::class, 'index'])
        ->name('deal/index'),
    Route::post('/deals')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealController::class, 'create'])
        ->name('deal/create'),
    Route::get('/deals/{id}/items')
        ->action([DealItemController::class, 'index'])
        ->name('deal-item/index'),
    Route::post('/deals/{id}/items')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealItemController::class, 'create'])
        ->name('deal-item/create'),
    Route::put('/deals/{id}/items')
        ->action([DealItemController::class, 'replace'])
        ->name('deal-item/replace'),
    Route::patch('/deals/{id}/items/{itemId}')
        ->action([DealItemController::class, 'update'])
        ->name('deal-item/update'),
    Route::delete('/deals/{id}/items/{itemId}')
        ->action([DealItemController::class, 'delete'])
        ->name('deal-item/delete'),
    Route::get('/deals/{id}/feed')
        ->action([DealFeedController::class, 'index'])
        ->name('deal/feed'),
    Route::post('/deals/{id}/comments')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealCommentController::class, 'create'])
        ->name('deal-comment/create'),
    Route::post('/deals/{id}/documents')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealDocumentController::class, 'create'])
        ->name('deal-document/create'),
    Route::get('/deals/{id}/documents/{documentId}/docx')
        ->action([DealDocumentController::class, 'docx'])
        ->name('deal-document/docx'),
    Route::get('/deals/{id}/postings')
        ->action([DealAccountingController::class, 'index'])
        ->name('deal-accounting/index'),
    Route::get('/deals/{id}/payments')
        ->action([DealPaymentController::class, 'index'])
        ->name('deal/payments'),
    Route::get('/deals/{id}/history')
        ->action([DealHistoryController::class, 'index'])
        ->name('deal/history'),
    Route::get('/deals/{id}')
        ->action([DealController::class, 'view'])
        ->name('deal/view'),
    Route::patch('/deals/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealController::class, 'update'])
        ->name('deal/update'),
    Route::delete('/deals/{id}')
        ->middleware(IdempotencyMiddleware::class)
        ->action([DealController::class, 'delete'])
        ->name('deal/delete'),

    Group::create(
        '/swagger',
    )->routes(
        Route::get('')
            ->middleware(FormatDataResponseAsHtml::class)
            ->action(static fn(SwaggerUi $ui): SwaggerUi => $ui->withJsonUrl('/swagger/json-url'))
            ->name('swagger/index'),
        Route::get('/json-url')
            ->middleware(FormatDataResponseAsJson::class)
            ->action(SwaggerJson::class)
            ->name('swagger/json'),
    ),
];
