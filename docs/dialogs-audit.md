# Аудит диалоговых окон фронтенда Finik

Дата аудита: 21.12.2026. Область: `frontend/src/finik` и workspace-пакеты `frontend/packages/*`.

## Стек и решение

- Next.js 16, React 19, TypeScript, Gravity UI (`@gravity-ui/uikit`).
- Все модальные окна и offcanvas-панели переведены на нативный `<dialog>` (`showModal()` / `close()`), единый компонент — `AppDialog` в `frontend/src/finik/shared/ui/app-dialog/`.
- Для минимизации изменений в 100+ формах сохранён совместимый compound-API `Dialog` (`Dialog.Header`, `Dialog.Body`, `Dialog.Footer`), внутри использующий нативный `<dialog>`.
- `Drawer` переведён на `AppDrawer` — обёртку над `AppDialog variant="offcanvas"`.
- Gravity UI `Popover` в columns-settings/filters и `ResponsiveFilters` **оставлены немодальными** (согласованное решение) и не переводятся на `<dialog>`; `ResponsiveFilters` — выпадающая панель фильтров, не отдельное модальное окно.
- Неиспользуемые shadcn/Radix-заготовки в `frontend/src/components/ui/*` (dialog, drawer, sheet, alert-dialog, popover, command, sidebar) не подключены к `src/finik`/`packages` и оставлены как dead scaffold; в рабочий UI они не входят.

## Итоги аудита (до миграции)

- Gravity `Dialog`: **114 корневых окон в 101 файлах** (включая обёртки `ConfirmDialog` и `staffing-confirm-dialog`).
- Gravity `Drawer`: **11 корней в 10 файлах**.
- Gravity `Sheet`: **1 модальное окно в 1 файле**.
- Gravity `Popover`: **4 шт. в 4 файлах** — оставлены немодальными.
- Нативные браузерные окна: **1 × window.confirm, 2 × window.prompt** — заменены на `ConfirmDialog`/`AppDialog`.
- Самописный offcanvas: **1** (`app-shell.tsx` mobile navigation) — заменён на `AppDrawer`/`<dialog>`.
- Итого корневых Gravity Dialog/Drawer/Sheet: **126**; после миграции Gravity-модалок в рабочем UI не осталось.

## Реестр: окна `Dialog`

Формат: ID | файл | строка | компонент/назначение | QA | тип | статус/миграция.

| ID | Файл | Строка | Компонент | QA | Тип | Статус |
|---|---|---:|---|---|---|---|
| D-001 | `packages/feature-crm-automation/src/pages/crm-automation-rule-editor-page.tsx` | 1290 | CrmAutomationRuleEditorPage | `automation-leave-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-002 | `packages/feature-crm-automation/src/pages/crm-automation-rule-editor-page.tsx` | 1329 | CrmAutomationRuleEditorPage | `automation-conflict-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-003 | `packages/feature-crm-automation/src/ui/run-rule-dialog.tsx` | 60 | RunAutomationRuleDialog | `automation-run-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-004 | `packages/feature-crm-automation/src/ui/templates-dialog.tsx` | 41 | AutomationTemplatesDialog | `automation-templates-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-005 | `packages/feature-crm/src/ui/crm-integration-tab.tsx` | 770 | CrmIntegrationTab | `crm-amocrm-disconnect-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-006 | `packages/feature-crm/src/ui/crm-integration-tab.tsx` | 1642 | CrmIntegrationTab | `crm-secret-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-007 | `packages/feature-crm/src/ui/currency-form-modal.tsx` | 72 | CurrencyFormModal | `crm-currency-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-008 | `packages/feature-crm/src/ui/deal-automation-preview-modal.tsx` | 52 | DealAutomationPreviewModal | `crm-automation-preview-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-009 | `packages/feature-crm/src/ui/deal-tag-form-modal.tsx` | 58 | DealTagFormModal | `crm-deal-tag-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-010 | `packages/feature-crm/src/ui/deal-type-form-modal.tsx` | 58 | DealTypeFormModal | `crm-deal-type-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-011 | `packages/feature-crm/src/ui/pipeline-form-modal.tsx` | 68 | PipelineFormModal | `crm-pipeline-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-012 | `packages/feature-crm/src/ui/stage-form-modal.tsx` | 58 | StageFormModal | `crm-stage-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-013 | `src/finik/features/absences/ui/absence-form-modal.tsx` | 150 | AbsenceFormModal | `absence-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-014 | `src/finik/features/absences/ui/absence-type-form-modal.tsx` | 113 | AbsenceTypeFormModal | `absence-type-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-015 | `src/finik/features/accounting/ui/account-dialog.tsx` | 53 | AccountDialog | `accounting-account-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-016 | `src/finik/features/approval-routes/ui/approval-route-form-modal.tsx` | 227 | ApprovalRouteFormModal | `approval-route-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-017 | `src/finik/features/audit/ui/audit-row-details.tsx` | 79 | AUDIT_DETAILS_ID | `audit-detail-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-018 | `src/finik/features/bank/ui/bank-connection-form-modal.tsx` | 190 | BankConnectionFormModal | `bank-connection-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-019 | `src/finik/features/bank/ui/bank-sync-modal.tsx` | 75 | BankSyncModal | `bank-sync-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-020 | `src/finik/features/bot/ui/bot-settings-tab.tsx` | 313 | BotSettingsTab | `bot-token-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-021 | `src/finik/features/budgets/ui/budget-form-modal.tsx` | 250 | BudgetFormModal | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-022 | `src/finik/features/categories/ui/category-form-modal.tsx` | 114 | CategoryFormModal | `category-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-023 | `src/finik/features/categories/ui/category-form-modal.tsx` | 127 | CategoryFormModal | `category-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-024 | `src/finik/features/categories/ui/category-move-modal.tsx` | 54 | CategoryMoveModal | `category-move-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-025 | `src/finik/features/categorization/ui/categorization-dry-run-modal.tsx` | 320 | CategorizationDryRunModal | `categorization-modal` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-026 | `src/finik/features/contacts/ui/contact-form-modal.tsx` | 221 | ContactFormModal | `contact-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-027 | `src/finik/features/contracts/ui/contract-form-modal.tsx` | 230 | ContractFormModal | `contract-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-028 | `src/finik/features/counterparties/ui/counterparty-duplicates-dialog.tsx` | 74 | CounterpartyDuplicatesDialog | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-029 | `src/finik/features/counterparties/ui/counterparty-edit-dialog.tsx` | 225 | CounterpartyEditDialog | `counterparty-edit-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-030 | `src/finik/features/counterparties/ui/counterparty-form-modal.tsx` | 209 | CounterpartyFormModal | `counterparty-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-031 | `src/finik/features/currency/ui/currency-rate-form-modal.tsx` | 137 | CurrencyRateFormModal | `currency-rate-modal` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-032 | `src/finik/features/custom-fields/ui/custom-field-form-modal.tsx` | 490 | CustomFieldFormModal | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-033 | `src/finik/features/deals/ui/deal-document-modal.tsx` | 57 | DealDocumentModal | `deal-document-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-034 | `src/finik/features/deals/ui/deal-export-modal.tsx` | 55 | DealExportModal | `deal-export-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-035 | `src/finik/features/deals/ui/deal-form-modal.tsx` | 345 | DealFormModal | `deal-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-036 | `src/finik/features/deals/ui/deal-import-modal.tsx` | 40 | DealImportModal | `deal-import-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-037 | `src/finik/features/deals/ui/deal-onec-modal.tsx` | 76 | DealOneCModal | `deal-onec-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-038 | `src/finik/features/deals/ui/deal-payment-dialog.tsx` | 357 | DealPaymentDialog | `deal-payment-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-039 | `src/finik/features/document-template/ui/document-template-form-modal.tsx` | 179 | DocumentTemplateFormModal | `document-template-modal` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-040 | `src/finik/features/document-template/ui/document-template-replace-file-modal.tsx` | 82 | DocumentTemplateReplaceFileModal | `document-template-replace-modal` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-041 | `src/finik/features/documents/ui/create-document-dialog.tsx` | 88 | CreateDocumentDialog | `document-kind` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-042 | `src/finik/features/documents/ui/document-edit-dialog.tsx` | 125 | DocumentEditDialog | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-043 | `src/finik/features/employee/ui/staffing/staffing-confirm-dialog.tsx` | 46 | StaffingConfirmDialog | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-044 | `src/finik/features/fixed-asset/ui/fixed-asset-form-modal.tsx` | 313 | FixedAssetFormModal | `fixed-asset-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-045 | `src/finik/features/funds/ui/fund-allocation-modal.tsx` | 98 | FundAllocationModal | `fund-allocation-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-046 | `src/finik/features/funds/ui/fund-allocations-dialog.tsx` | 137 | FundAllocationsDialog | `fund-allocations-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-047 | `src/finik/features/funds/ui/fund-form-modal.tsx` | 162 | FundFormModal | `fund-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-048 | `src/finik/features/import/ui/import-wizard-modal.tsx` | 231 | ImportWizardModal | `import-wizard-modal` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-049 | `src/finik/features/inventory/ui/product-form-modal.tsx` | 165 | ProductFormModal | `product-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-050 | `src/finik/features/inventory/ui/stock-movement-form-modal.tsx` | 274 | StockMovementFormModal | `stock-movement-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-051 | `src/finik/features/inventory/ui/warehouse-form-modal.tsx` | 113 | WarehouseFormModal | `warehouse-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-052 | `src/finik/features/invoices/ui/invoice-form-modal.tsx` | 511 | InvoiceFormModal | `invoice-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-053 | `src/finik/features/invoices/ui/invoice-payment-modal.tsx` | 116 | InvoicePaymentModal | `invoice-payment-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-054 | `src/finik/features/legal-entity/ui/legal-entity-access-modal.tsx` | 148 | LegalEntityAccessModal | `legal-entity-access-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-055 | `src/finik/features/legal-entity/ui/legal-entity-form-modal.tsx` | 161 | LegalEntityFormModal | `legal-entity-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-056 | `src/finik/features/modules/ui/modules-settings-tab.tsx` | 732 | ModulesSettingsTab | `module-details-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-057 | `src/finik/features/notifications/ui/notification-rule-form-modal.tsx` | 276 | NotificationRuleFormModal | `notification-rule-modal` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-058 | `src/finik/features/payment-calendar/ui/mark-paid-modal.tsx` | 113 | MarkPaidModal | `mark-paid-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-059 | `src/finik/features/payment-calendar/ui/payment-form-modal.tsx` | 163 | PaymentFormModal | `scheduled-payment-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-060 | `src/finik/features/payment-requests/ui/payment-request-decide-modal.tsx` | 82 | PaymentRequestDecideModal | `payment-request-decide-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-061 | `src/finik/features/payment-requests/ui/payment-request-detail-modal.tsx` | 322 | PaymentRequestDetailModal | `payment-request-detail-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-062 | `src/finik/features/payment-requests/ui/payment-request-form-modal.tsx` | 255 | PaymentRequestFormModal | `payment-request-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-063 | `src/finik/features/payment-requests/ui/payment-request-pay-modal.tsx` | 105 | PaymentRequestPayModal | `payment-request-pay-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-064 | `src/finik/features/payroll/ui/employee-form-modal.tsx` | 261 | EmployeeFormModal | `employee-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-065 | `src/finik/features/payroll/ui/payroll-calendar-panel.tsx` | 432 | PayrollCalendarPanel | `payroll-calendar-day-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-066 | `src/finik/features/payroll/ui/payroll-calendar-panel.tsx` | 473 | PayrollCalendarPanel | `payroll-calendar-day-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-067 | `src/finik/features/payroll/ui/payroll-calendar-panel.tsx` | 1065 | PayrollCalendarPanel | `payroll-calendar-conflict-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-068 | `src/finik/features/payroll/ui/payroll-details-modal.tsx` | 341 | PayrollDetailsModal | `payroll-details-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-069 | `src/finik/features/payroll/ui/payroll-enforcement-panel.tsx` | 270 | EnforcementPanel | `enforcement-document-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-070 | `src/finik/features/payroll/ui/payroll-enforcement-panel.tsx` | 449 | EnforcementPanel | `enforcement-withholding-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-071 | `src/finik/features/payroll/ui/payroll-form-modal.tsx` | 164 | PayrollFormModal | `payroll-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-072 | `src/finik/features/payroll/ui/payroll-pay-modal.tsx` | 109 | PayrollPayModal | `payroll-pay-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-073 | `src/finik/features/payroll/ui/payroll-settings-panels.tsx` | 304 | PayrollPoliciesPanel | `payroll-policy-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-074 | `src/finik/features/payroll/ui/payroll-settings-panels.tsx` | 757 | PayrollPoliciesPanel | `payroll-adjustment-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-075 | `src/finik/features/payroll/ui/sick-leaves-panel.tsx` | 138 | SickLeaveBreakdownSummary | `sick-leave-details-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-076 | `src/finik/features/payroll/ui/stage8-panels.tsx` | 191 | VacationsPanel | `stage8-pay-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-077 | `src/finik/features/payroll/ui/stage8-panels.tsx` | 333 | VacationsPanel | `vacation-create-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-078 | `src/finik/features/payroll/ui/stage8-panels.tsx` | 831 | VacationsPanel | `benefit-create-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-079 | `src/finik/features/payroll/ui/stage8-panels.tsx` | 1364 | VacationsPanel | `severance-create-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-080 | `src/finik/features/pdf/ui/pdf-template-dialog.tsx` | 44 | PdfTemplateDialog | `pdf-template-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-081 | `src/finik/features/procurement/ui/create-batch-modal.tsx` | 196 | CreateBatchModal | `purchase-batch-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-082 | `src/finik/features/procurement/ui/purchase-batch-email-dialog.tsx` | 73 | PurchaseBatchEmailDialog | `purchase-batch-email-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-083 | `src/finik/features/projects/ui/project-form-modal.tsx` | 204 | ProjectFormModal | `project-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-084 | `src/finik/features/projects/ui/project-tasks-tab.tsx` | 950 | ProjectTasksTab | `project-task-create-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-085 | `src/finik/features/projects/ui/project-tasks-tab.tsx` | 1095 | ProjectTasksTab | `project-task-assign-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-086 | `src/finik/features/purchase-requests/ui/purchase-request-decide-dialog.tsx` | 107 | PurchaseRequestDecideDialog | `purchase-request-decide-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-087 | `src/finik/features/rbac/ui/role-form-modal.tsx` | 228 | RoleFormModal | `role-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-088 | `src/finik/features/recurring/ui/recurring-form-modal.tsx` | 288 | RecurringFormModal | `recurring-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-089 | `src/finik/features/reports/ui/account-card-modal.tsx` | 127 | AccountCardModal | `account-card-modal` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-090 | `src/finik/features/settings/ui/security-settings-tab.tsx` | 261 | SecuritySettingsTab | `db-purge-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-091 | `src/finik/features/settings/ui/setting-edit-modal.tsx` | 87 | SettingEditModal | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-092 | `src/finik/features/tasks/ui/task-history.tsx` | 234 | TaskHistory | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-093 | `src/finik/features/tasks/ui/task-stage-form-modal.tsx` | 88 | TaskStageFormModal | `task-stage-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-094 | `src/finik/features/tasks/ui/task-type-form-modal.tsx` | 90 | TaskTypeFormModal | `task-type-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-095 | `src/finik/features/tasks/ui/task-workspace-form-modal.tsx` | 110 | TaskWorkspaceFormModal | `task-workspace-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-096 | `src/finik/features/transactions/ui/transaction-category-modal.tsx` | 114 | TransactionCategoryModal | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-097 | `src/finik/features/transactions/ui/transaction-form-modal.tsx` | 417 | TransactionFormModal | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-098 | `src/finik/features/transactions/ui/transaction-form-modal.tsx` | 668 | TransactionFormModal | `transaction-template-name` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-099 | `src/finik/features/transactions/ui/transfer-form-modal.tsx` | 268 | TransferFormModal | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-100 | `src/finik/features/users/ui/user-form-modal.tsx` | 153 | UserFormModal | `user-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-101 | `src/finik/features/users/ui/user-view-modal.tsx` | 41 | UserViewModal | `user-view-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-102 | `src/finik/features/vat/ui/vat-retro-modal.tsx` | 246 | VatRetroModal | `vat-retro-modal` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-103 | `src/finik/features/wallets/ui/wallet-form-modal.tsx` | 120 | WalletFormModal | `wallet-form-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-104 | `src/finik/pages/accounting/accounting-page.tsx` | 354 | AccountingPage | `accounting-entry-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-105 | `src/finik/pages/accounting/accounting-page.tsx` | 740 | AccountingPage | `accounting-rule-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-106 | `src/finik/pages/articles/articles-page.tsx` | 224 | ArticlesPage | `article-name` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-107 | `src/finik/pages/budgets/budgets-page.tsx` | 202 | BudgetsPage | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-108 | `src/finik/pages/departments/departments-page.tsx` | 262 | DepartmentsPage | `department-name` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-109 | `src/finik/pages/imports/imports-page.tsx` | 183 | ImportsPage | `import-errors-modal` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-110 | `src/finik/pages/payroll/payroll-page.tsx` | 498 | PayrollPage | `payroll-calculate-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-111 | `src/finik/pages/tasks/task-detail-page.tsx` | 808 | TaskDetailPage | `task-subtask-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-112 | `src/finik/pages/tasks/tasks-page.tsx` | 585 | TasksPage | `task-create-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-113 | `src/finik/pages/transaction-templates/transaction-templates-page.tsx` | 1102 | TransactionTemplatesPage | `—` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |
| D-114 | `src/finik/shared/ui/confirm-dialog.tsx` | 51 | ConfirmDialog | `confirm-dialog` | Gravity Dialog | Переведено на `AppDialog` (`Dialog`-совместимость, native `<dialog>`) |

## Реестр: `Drawer`

| ID | Файл | Строка | Компонент | QA | Статус |
|---|---|---:|---|---|---|
| R-001 | `packages/feature-bizon365/src/pages/bizon365-webinars-page.tsx` | 256 | Bizon365WebinarsPage | `—` | Переведено на `AppDrawer` → `AppDialog variant="offcanvas"` |
| R-002 | `packages/feature-crm-automation/src/ui/automation-logs.tsx` | 132 | AutomationLogsTable | `automation-webhook-drawer` | Переведено на `AppDrawer` → `AppDialog variant="offcanvas"` |
| R-003 | `packages/feature-crm-automation/src/ui/automation-logs.tsx` | 222 | AutomationLogsTable | `automation-log-drawer` | Переведено на `AppDrawer` → `AppDialog variant="offcanvas"` |
| R-004 | `packages/feature-crm-automation/src/ui/rule-dry-run-drawer.tsx` | 31 | RuleDryRunDrawer | `automation-test-drawer` | Переведено на `AppDrawer` → `AppDialog variant="offcanvas"` |
| R-005 | `packages/feature-imbox/src/pages/imbox-page.tsx` | 2875 | ImboxPage | `imbox-properties-drawer` | Переведено на `AppDrawer` → `AppDialog variant="offcanvas"` |
| R-006 | `packages/feature-salebot/src/pages/salebot-clients-page.tsx` | 217 | SalebotClientsPage | `salebot-client-drawer` | Переведено на `AppDrawer` → `AppDialog variant="offcanvas"` |
| R-007 | `src/finik/features/audit/ui/audit-row-details.tsx` | 46 | AUDIT_DETAILS_ID | `audit-detail-drawer` | Переведено на `AppDrawer` → `AppDialog variant="offcanvas"` |
| R-008 | `src/finik/features/employee/ui/staffing/position-form-drawer.tsx` | 190 | PositionFormDrawer | `staffing-position-drawer` | Переведено на `AppDrawer` → `AppDialog variant="offcanvas"` |
| R-009 | `src/finik/features/employee/ui/staffing/unit-form-drawer.tsx` | 257 | UnitFormDrawer | `staffing-unit-drawer` | Переведено на `AppDrawer` → `AppDialog variant="offcanvas"` |
| R-010 | `src/finik/features/transaction-templates/ui/apply-template-dialog.tsx` | 179 | ApplyTemplateDialog | `transaction-template-apply-drawer` | Переведено на `AppDrawer` → `AppDialog variant="offcanvas"` |
| R-011 | `src/finik/features/transaction-templates/ui/template-form-dialog.tsx` | 228 | TemplateFormDialog | `transaction-template-form` | Переведено на `AppDrawer` → `AppDialog variant="offcanvas"` |

## Реестр: `Sheet`, native-окна, самописный drawer

| ID | Файл | Строка | Компонент | Тип / триггер | Статус |
|---|---|---:|---|---|---|
| S-001 | `src/finik/pages/fixed-assets/fixed-assets-page.tsx` | 685 | FixedAssetsPage | Gravity Sheet (`visible`) | Переведено на `AppDialog variant="offcanvas"` (native `<dialog>`) |
| C-002 | `src/finik/app/app-shell.tsx` | 152 | AppShell | CSS fixed drawer, backdrop, Escape listener | Переведено на `AppDrawer` (`AppDialog variant="offcanvas"`, left) |
| N-003 | `src/finik/features/employee/ui/employee-documents-panel.tsx` | 135 | EmployeeDocumentsPanel | window.confirm(&#x27;Удалить документ?&#x27;)) deleteMutation.mutate(doc.id); }}&gt;Удалить&lt;/Butto | Заменено на `ConfirmDialog` / `AppDialog` с формой и валидацией |
| N-004 | `src/finik/pages/tax/tax-page.tsx` | 67 | TaxPage | window.prompt(&#x27;ID расходной операции в RUB для оплаты&#x27;); | Заменено на `ConfirmDialog` / `AppDialog` с формой и валидацией |
| N-005 | `src/finik/pages/tax/tax-page.tsx` | 88 | TaxPage | window.prompt(&#x27;День уплаты (1..31)&#x27;, String(rule.dueDay)); | Заменено на `ConfirmDialog` / `AppDialog` с формой и валидацией |

## Немодальные Popover (осознанно не на `<dialog>`)

| ID | Файл | Строка | Компонент | QA | Решение |
|---|---|---:|---|---|---|
| P-001 | `src/finik/features/contacts/ui/contacts-columns-settings.tsx` | 33 | ContactsColumnsSettings | `contacts-columns-popover` | Оставлен немодальным `Popover` (columns/filters), не диалог |
| P-002 | `src/finik/features/modules/ui/modules-settings-tab.tsx` | 543 | ModulesSettingsTab | `module-filters-open` | Оставлен немодальным `Popover` (columns/filters), не диалог |
| P-003 | `src/finik/shared/ui/columns-settings/columns-settings-popover.tsx` | 42 | ColumnsSettingsPopover | `columns-settings-popover` | Оставлен немодальным `Popover` (columns/filters), не диалог |
| P-004 | `src/finik/shared/ui/data-table.tsx` | 294 | SortableHeader | `—` | Оставлен немодальным `Popover` (columns/filters), не диалог |

## Использование `AppDialog`

```tsx
import { Button } from '@gravity-ui/uikit';
import { AppDialog, ConfirmDialog, useDialog } from '@/finik/shared/ui/app-dialog';

export function WalletDialog() {
  const dialog = useDialog();
  return (
    <>
      <Button onClick={dialog.openDialog}>Добавить кошелёк</Button>
      <AppDialog
        open={dialog.open}
        onClose={dialog.closeDialog}
        title="Новый кошелёк"
        size="s"
        qa="wallet-form-dialog"
        footer={<><Button view="flat" onClick={dialog.closeDialog}>Отмена</Button><Button view="action">Сохранить</Button></>}
      >
        <form>...</form>
      </AppDialog>
    </>
  );
}
```

- `variant="offcanvas"` (`left`/`right`) + `placement` — боковая панель (`AppDrawer` — совместимая обёртка).
- `open` / `onClose` — controlled API; закрытие по `Esc` (`cancel`/keydown), клик по backdrop (target === dialog), клик по кнопке закрытия.
- `preventClose` / `disableEscapeKeyDown` / `disableOutsideClick` — блокировка закрытия (в т.ч. при `loading`).
- `initialFocus` (ref или `apply`/`cancel`), `returnFocus` — управление фокусом; в браузере фокус-трап и top-layer обеспечивает `showModal()`.
- `aria-modal="true"`, `role="dialog"`, `aria-labelledby`/`aria-label`/`aria-describedby`; `qa` кладётся в `data-qa` для E2E.
- `ConfirmDialog` — единая замена `window.confirm`: `open`, `title`, `message`, `confirmLabel`, `cancelLabel`, `danger`, `loading`, `onConfirm`, `onClose`, `qa="confirm-dialog"`.

## Тесты и проверка

- Unit: `frontend/src/finik/shared/ui/app-dialog/AppDialog.test.tsx` — showModal/onClose, Esc/backdrop/focus return, preventClose, offcanvas, вложенные диалоги, `useDialog`, `ConfirmDialog`.
- Unit payroll: `payroll-calendar-panel.test.tsx` проходит с нативным `<dialog>` (`getByRole('dialog')` / `aria-modal`); ручной `aria-modal` hack удалён из `payroll-calendar-panel.tsx`.
- E2E: селекторы `.g-dialog` переведены на `getByRole('dialog')`; сохранены `data-qa`-атрибуты для procurement/modules/staffing/payroll.
- `window.confirm`/`window.alert`/`window.prompt` в `src/finik` и `packages` не используются.

