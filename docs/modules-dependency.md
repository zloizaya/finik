# Матрица модулей и зависимостей

Источник истины — `config/common/modules.php`. Ниже — снимок Phase 1.

## Ядро (отключить нельзя)

`auth`, `rbac`, `settings`, `module`, `audit`, `notification`, `job`, `health`, `idempotency`, `pdf`, `attachment`, `document-template`, `legal-entity`, `currency`, `wallet`, `transaction`, `user`.

## Опциональные модули

| Модуль | Backend | Префиксы маршрутов | Soft deps | Hard deps |
|---|---|---|---|---|
| counterparty | Counterparty | counterparty, counterparty-custom-field | — | — |
| contact | Contact | contact, contact-comment, contact-custom-field | counterparty | — |
| deal | Deal | deal, deal-comment, deal-custom-field, deal-document, deal-pipeline, deal-stage, deal-tag, deal-type | counterparty | — |
| contract | Contract | contract | counterparty, contact | — |
| crm | Crm | crm | counterparty | — |
| crm-automation | CrmAutomation | crm-automation | crm, deal, invoice, contract, counterparty, payment-schedule, notification, task, document-template, document, attachment, payment-request | — |
| project | Project | project | counterparty | — |
| task | Task | task, task-type | project | — |
| document | Document | document | counterparty | — |
| invoice | Invoice | invoice | counterparty, contact | — |
| payment-request | PaymentRequest | payment-request | counterparty, wallet | — |
| payment-schedule | PaymentSchedule | scheduled-payment, payment-calendar | wallet | — |
| payment-execution | PaymentExecution | payment-submission, payment-export | wallet, bank | payment-request |
| approval | Approval | approval, approval-route, external-approval | — | — |
| bank | Bank | bank | wallet, counterparty, contact | — |
| recurring | Recurring | recurring-rule | transaction | — |
| accounting | Accounting | accounting-*, deal-accounting | — | — |
| tax | Tax | tax, calendar-rule | — | — |
| vat | Vat | vat, vat-invoice | invoice, counterparty, contact | invoice |
| fixed-asset | FixedAsset | fixed-asset | — | — |
| payroll | Payroll | payroll, payroll-policy, payroll-calendar, employee | wallet | — |
| inventory | Inventory | stock, warehouse, product | — | — |
| budget | Budget | budget | — | — |
| fund | Fund | fund | — | — |
| category | Category | category | — | — |
| transaction-template | TransactionTemplate | transaction-template | transaction | — |
| department | Department | department | — | — |
| report | Report | report | — | — |
| import | Import | import | — | — |
| export | Export | export | — | — |
| bot | Bot | bot | notification | — |
| dadata | DaData | dadata | counterparty | — |
| onec | Onec | onec | counterparty, invoice | — |
| categorization | Categorization | categorization, categorization-rule | transaction, category | — |
| assistant | Assistant | assistant | report | — |
| owner-dashboard | Report | — | report | — |
| customer-analytics | Report | — | report, counterparty | — |

## Правила

- `crm-automation` читает и пишет custom-поля сделок и контрагентов через общий `CustomFieldServiceInterface`; контакт не является сущностью автоматизации.
- Включённый модуль не даёт отключить модуль из своих `hardDeps` (`409 module_in_use`).
- `softDeps` не блокируют переключение и нужны для навигации/подсказок.
- Backend-модули без собственных маршрутов (`owner-dashboard`, `customer-analytics`, `idempotency`, `pdf`) управляются через сервисы и наследуют ядро/отчёты.
- После изменения реестра выполнить `make yii CLI_ARGS='admin:sync'` (RBAC + `module:sync`).


## Counterparty ↔ документы и PDF

Модуль Counterparty предоставляет `CounterpartyRequisiteRepositoryInterface`
и `CounterpartyRequisiteServiceInterface`. Invoice, Contract, DocumentFlow и
Pdf зависят от них только через интерфейсы (явный выбор реквизита
контрагента, fallback на default/legacy); Pdf-провайдер
`RepositoryPartyRequisitesProvider` получает репозиторий реквизитов
контрагента через DI. Импортёры Bank и OneC зависят от
`CounterpartyRequisiteSynchronizer` для идемпотентной записи default-
реквизита из legacy-полей. RBAC: read-маршруты новых реквизитов включены в
дефолтные роли accountant и manager, mutations — admin-only по умолчанию.
