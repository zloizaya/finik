# TODO — обгон Fin.IQ (этапы N1–N6 по TZ.md)

Порядок: N1 → N2 → N3, N4 независим (лучше после N3), N5 зависит от N1/N2, N6 зависит от N1/N4.
Финал каждого этапа: миграции → `admin:sync` → тесты → Psalm/PHPStan → фронт typecheck/lint → документация → коммит → доклад с цифрами.

---

## Этап N1 — Проекты (сквозная проектная аналитика)

### Бэкенд
- [x] Модуль `src/Module/Project/`: сущности `Project` (name unique, code nullable unique, status `active|paused|completed|archived` строковым полем + enum, startsAt/endsAt, budgetAmount nullable копейки, currency, customerId FK→counterparties SET NULL, responsibleUserId FK→users SET NULL, description, `deleted_at` soft delete, created_at/updated_at) и `ProjectMember` (project_id FK CASCADE, user_id FK CASCADE, role `manager|member|viewer`, unique(project_id, user_id)).
- [x] Enum `ProjectStatus`, `ProjectMemberRole` (string-backed, `::from()`).
- [ ] Миграция `create_projects` + `create_project_members` (FK/unique — руками, генератор их не переносит); nullable FK `project_id` в `transactions`, `budgets`, `contracts`, `invoices`, `scheduled_payments`, `fixed_assets`, `stock_movements` (отдельная миграция-расширение, `SET NULL`).
- [x] Репозитории `ProjectRepositoryInterface` / `ProjectMemberRepositoryInterface` → Cycle-реализации (`findById/findWithDeleted/findByName/findByCode/findAll/findByIds/findPage/save/delete`; `findByProject/findByProjectAndUser/findProjectIdsByUser/save/delete`).
- [x] `ProjectServiceInterface` → `ProjectService`: CRUD + `restore` + `planVsFact(projectId, from, to)` + `members`/`addMember`/`removeMember` (автор — автоучастник role `manager`; доступ — через `ProjectAccessServiceInterface::memberProjectIds`, RBAC-спецкейс).
- [x] VO `ProjectPlanVsFact`: план (budgetAmount, разнесённый по периодам, либо из привязанных Budget) vs факт (SQL-агрегат транзакций с project_id) по категориям, `margin`, `marginPercent`, блок операций вне плана.
- [x] API: `GET/POST /projects`, `GET/PATCH/DELETE /projects/{id}`, `POST /projects/{id}/restore`, `GET /projects/{id}/plan-vs-fact?from=&to=`, `GET/POST /projects/{id}/members`, `DELETE /projects/{id}/members/{userId}`; маршруты `project/*` подключены в `config/common/routes.php`; `#[OA\Get]` + обязательные `#[OA\Response]`, Swagger-тег `Project`.
- [x] Исключения `#[UserException] + extends \RuntimeException` (404/409/422), явный catch в контроллере для статусов.
- [x] RBAC: префикс `project` у admin + manager; accountant — точечно `project/index|view|plan-vs-fact`; `admin:sync` → 58 items.
- [x] Объектные ограничения: `allowedProjectIds` из роли (∪ `memberProjectIds` через `ProjectAccessServiceInterface`) — AccessControlMiddleware + `OBJECT_ROUTES`, доступ/403, фильтрация списков транзакций/бюджетов.
- [ ] **Сквозной фильтр `?projectId=`**: в отчёты + `payment-calendar` (сделано N1-фильтрацией списков транзакций/бюджетов; сквозной — этап N2/N5).

### Сквозной `projectId` в API-модулях (подготовка к фильтрам)
- [x] `projectId` добавлен в сущности 5 модулей (Transaction, Budget, Contract, Invoice, ScheduledPayment) + FixedAsset, StockMovement (только сущности): `bigInteger` nullable, `getProjectId()`, `changeProject()`.
- [x] Transaction: `TransactionRepositoryInterface`/`CycleTransactionRepository` — `findPage(+projectId)`, `aggregatePeriodTotals(+projectId)`, `findExpensesByProject`; `TransactionServiceInterface`/`TransactionService` — `findPage(+projectId)`, `createIncome`/`createExpense`/`create(+projectId)` (после vatIncluded); `TransactionController::index` — query-параметр `projectId`, `create` — поле `projectId`; `TransactionPresenter` += `projectId`.
- [x] Budget: `BudgetServiceInterface`/`BudgetService` — `create(+projectId)`, `update(+projectId, +replaceProject)`; `BudgetController` (OA/валидация/pass-through/404); `BudgetPresenter` += `projectId`.
- [x] Contract: `ContractServiceInterface`/`ContractService` — `create(+projectId)`, `update(+projectId)`, `changeProject`; `ContractController` (OA/валидация/pass-through/404); `ContractPresenter` += `projectId`.
- [x] Invoice: `InvoiceServiceInterface`/`InvoiceService` — `create(+projectId)`, `update(+projectId)`, `changeProject`; платёж наследует `projectId` счёта (`registerPayment`); `InvoiceController`; `InvoicePresenter` += `projectId`.
- [x] ScheduledPayment: интерфейс/сервис — `create(+projectId)`, `update(+projectId)` (`ScheduledPayment::changeDetails` += projectId); контроллер; презентер += `projectId`.
- [x] Во все сервисы (Transaction/Budget/Contract/Invoice/ScheduledPayment) внедрён `ProjectRepositoryInterface`; проектного id нет → `ProjectNotFoundException` (404 'Project not found.'). DI-привязки Project внесены в `config/common/di/modules.php`.

### Фронт
- [x] `SectionKey 'projects'` + `emptyGrants` + проба `GET /projects` в `rbac.ts`; `RouteName 'projects'`, `NAV_ITEMS` (группа «Финансы», после «Бюджеты»), `app-root`/`app-shell`.
- [x] Страница `#/projects`: карточки с фильтром статуса и поиском, delete через ConfirmDialog, `isInteractiveRowClick`.
- [x] Карточка проекта с вкладками «План-факт», «Операции», «Бюджеты», «Команда» (+ «Заявки» — появится в N2).
- [x] Модалка `project-form-modal` (RHF+zod, `applyServerErrors`, `form.reset`); участник добавляется формой в «Команде» через `POST /projects/{id}/members` (отдельной `project-member-form-modal` нет).
- [x] Селектор проекта в формах: транзакция, бюджет, договор, счёт, плановый платёж; колонка «Проект» в таблицах и карточках.
- [ ] Фильтр `projectId` на страницах отчётов (бэкенд — N2/N5, фронт-фильтры вместе с ними).

### Тесты и качество
- [x] `tests/Api/ProjectCest.php`: CRUD, plan-vs-fact, рентабельность, операции вне плана, доступ только к своим проектам, 403/404/409.
- [x] `tests/Unit/Project/ProjectPlanVsFactCalculatorTest.php`.
- [x] Psalm level 1 чисто, PHPStan level 6 чисто; фронт `bun run typecheck` 0 / `lint` 0 errors (baseline RHF-`watch()` warnings).
- [x] Прогон `make test -- Api ProjectCest` (17 tests / 180 assertions OK) + Unit (168 tests / 652 assertions OK).

### Документация
- [x] API.md: новый раздел + оглавление + таблица ролей; README (возможности + дерево); CHANGELOG; Postman (папка Projects + `projectId`).

---

## Этап N2 — Заявки на оплату с бюджетным светофором

### Бэкенд
- [x] Модуль `src/Module/PaymentRequest/`: сущности `PaymentRequest` (number unique, status `draft|pending|approved|rejected|paid|cancelled`, amount, currency, projectId/budgetId/counterpartyId/walletId/categoryId FK SET NULL, dueDate, description, createdBy FK users, decidedAt, paidAt, scheduledPaymentId FK SET NULL), `PaymentRequestApproval` (request_id FK CASCADE, approverId, order, status, comment, decidedAt, decidedVia `web|email|telegram|max`, unique(request_id, approverId)), `ApprovalRoute` (name, condition jsonb, steps jsonb `{order, role|userId, mode: all|any}`, isActive).
- [x] Миграции (FK/unique/индексы руками).
- [x] Репозитории + `ApprovalRouteRepositoryInterface`.
- [x] VO `BudgetTrafficLight`: `level green|yellow|red`, `budgetAmount, spent, committed, available, requestedAmount, availableAfter`; порог из `SettingKey::budget.warning_threshold` = 30 (+ `SettingsService`).
- [x] `PaymentRequestServiceInterface`: CRUD, `submit`/`approve`/`reject` (порядок шагов: нельзя решить шаг 2, пока шаг 1 pending; повторное решение → 409; approverId из Bearer), `pay` (создаёт ScheduledPayment или Transaction, заполняет scheduledPaymentId), `getTrafficLight(id)` — остаток бюджета на dueDate **с учётом committed** (согласованные неоплаченные заявки).
- [x] `ApprovalRouteResolver` (unit-тестируемый): подбор маршрута по condition, построение шагов.
- [x] API: `GET/POST /payment-requests`, `GET/PATCH/DELETE /payment-requests/{id}`, `POST .../submit|approve|reject|pay`, `GET .../traffic-light`; CRUD `/approval-routes`; маршруты `payment-request/*`, `approval-route/*`; Swagger.
- [x] RBAC: `payment-request/*` — admin + manager, accountant — `index|view|approve|reject|pay`; `approval-route/*` — admin + manager (уточнено в TZ.md); `admin:sync`.
- [x] Валидация тела (правила по `array_key_exists` в PATCH), светофор включать в ответ заявки.
- [x] Селект проекта/бюджета в форме (фронт), вкладка «Заявки» в карточке проекта (N1).

### Фронт
- [x] `SectionKey`/RouteName `payment-requests`, проба `GET /payment-requests`, пункт в NAV (группа «Планирование»/«Документы»).
- [x] Страница: список со светофором (Label green/yellow/red), карточка с маршрутом согласования и историей решений.
- [x] Форма создания с селектором проекта/бюджета и **живым превью светофора** (`GET .../traffic-light` при изменении суммы/проекта/даты — `enabled` по заполненности).
- [x] Модалки + `form.reset`, `isInteractiveRowClick`, `Table width="max"`.

### Тесты и качество
- [x] `tests/Api/PaymentRequestCest.php`: создание, submit → pending, approve по шагам, reject, 409 повтор/нарушение порядка, pay создаёт транзакцию, светофор green/yellow/red с committed, 403 для accountant на создание.
- [x] Unit: `BudgetTrafficLightTest`, `ApprovalRouteResolverTest`.
- [x] Psalm/PHPStan чисто; фронт typecheck/lint.
- [x] Документация: API.md, README, CHANGELOG, Postman (папка Payment Requests + `paymentRequestId`, `approvalRouteId`).

---

## Этап N3 — Внешнее согласование (email / Telegram / MAX / webhook)

### Бэкенд
- [ ] Таблица `approval_tokens`: token unique (`bin2hex(random_bytes(32))`), request_id FK, approverId FK, expiresAt (24 ч), usedAt; миграция.
- [ ] Шаблон уведомления `payment_request.pending` со ссылкой-токеном (расширить `NotificationMessageFactory`/правила, `NotificationEvent` — новое событие `payment_request.pending` или переиспользовать контекст).
- [ ] HTML-страница одобрения: `GET /approval/{token}` — публичный маршрут, рендер через `Yiisoft\View`, шаблон `resources/templates/approval/` (детали заявки + светофор).
- [ ] `POST /approval/{token}/approve`, `/reject` — публичные, проверка токена: срок (410), использование (409), соответствие approver (403); `decidedVia = email|web`.
- [ ] Входящие webhook'и: `POST /webhooks/telegram` (проверка `X-Telegram-Bot-Api-Secret-Token`), `POST /webhooks/max` — парсят callback «Согласовать»/«Отклонить», вызывают `PaymentRequestService::approve/reject` от имени approver, `decidedVia = telegram|max`; публичные (`PUBLIC_ROUTES`) но с проверкой секрета (неверный секрет → 403).
- [ ] Выдача токенов при переводе заявки в `pending` (на каждого approver текущего шага), повторная отправка/генерация.
- [ ] Аудит: IP/User-Agent решения в AuditAction (расширить пейлоад, если нужно).
- [ ] RBAC: новые маршруты в `PUBLIC_ROUTES` AccessControlMiddleware; `admin:sync` (webhook-роуты — публичные, права не нужны, но синк сделать).

### Фронт
- [ ] В карточке заявки (N2): кнопки «Отправить на согласование внешне»/история токенов — минимум: отображение ссылки-токена для email.
- [ ] Email-шаблон письма (текст со ссылкой).

### Тесты и качество
- [ ] `tests/Api/ExternalApprovalCest.php`: валидный токен → approve, истёкший → 410, использованный → 409, чужой approver → 403, Telegram webhook верный/неверный секрет, MAX webhook.
- [ ] Psalm/PHPStan; фронт typecheck/lint.
- [ ] Документация: API.md (публичные эндпоинты), README, CHANGELOG, Postman (папка External Approval).

---

## Этап N4 — Группа компаний (несколько юрлиц)

### Бэкенд
- [ ] Модуль `src/Module/LegalEntity/`: сущность `LegalEntity` (name, inn, kpp, ogrn, taxRegime — переиспользовать enum `TaxRegime` из Tax, taxRate, region, currency, isActive, created_at/updated_at); `UserLegalEntityAccess` (user_id, legal_entity_id, unique).
- [ ] Миграции: `legal_entities`, `user_legal_entity_access`, nullable FK `legal_entity_id` в `wallets`, `counterparties`, `contracts`, `invoices`, `fixed_assets`, `employees` (+ транзакции — через кошелёк, либо прямой FK если TZ требует); **миграция данных**: создать юрлицо «Основное» и привязать существующие записи (обратная совместимость).
- [ ] Репозитории + `LegalEntityServiceInterface`: CRUD + `consolidatedReport(from, to)` — сводка (ДДС, P&L, баланс, остатки) по доступным юрлицам, с разбивкой по юрлицам и по налоговым режимам + консолидированный итог.
- [ ] **Tax-модуль:** `TaxProfile` получает `legalEntityId` FK; «один активный профиль на юрлицо»; `GET /tax/calculation?legalEntityId=`; `GET /tax/calculation/consolidated`.
- [ ] Фильтр `?legalEntityId=` во всех отчётах (вместе/вместо `projectId`), платёжном календаре, `budget/plan-vs-fact`.
- [ ] API: `GET/POST /legal-entities`, `GET/PATCH/DELETE /legal-entities/{id}`, `GET .../consolidated-report?from=&to=`, `GET/POST/DELETE /legal-entities/{id}/access`; маршруты `legal-entity/*`; Swagger.
- [ ] RBAC: `legal-entity/*` — admin; accountant — `index|view|consolidated-report`; manager — `index|view` (только доступные); объектные ограничения `getAllowedResourceIds(userId, 'legal-entity')`; `admin:sync`.
- [ ] Изоляция данных: выборка сущностей/отчётов с учётом доступа пользователя к юрлицам.

### Фронт
- [ ] Раздел `#/legal-entities` (только admin), CRUD + управление доступом пользователей.
- [ ] Селектор юрлица в навбаре — глобальный фильтр («одно окно»), передаётся в отчёты/списки.
- [ ] Дашборд: консолидированная картина + разбивка по юрлицам; колонка «Юрлицо» в таблицах (кошельки, контрагенты, договоры, счета).
- [ ] Проба секции, NAV-группа.

### Тесты и качество
- [ ] `tests/Api/LegalEntityCest.php`: CRUD, доступ по юрлицам, консолидированный отчёт, изоляция (менеджер одного юрлица не видит операции другого).
- [ ] Unit: `ConsolidatedReportCalculatorTest`.
- [ ] Psalm/PHPStan; фронт typecheck/lint.
- [ ] Документация: API.md, README, CHANGELOG, Postman (папка Legal Entities + `legalEntityId`).

---

## Этап N5 — Финансовый аналитик (без ИИ)

Общее: никаких внешних API/ML/MCP; только правила, статистика, регекспы, SQL-агрегаты.

### N5.1 Авторазнесение (расширение Categorization)
- [ ] Приоритеты правил + `confidence` (доля совпавших условий); условия: описание (contains/regex), контрагент (counterpartyId/inn), сумма (диапазон), тип, счёт, юрлицо.
- [ ] `POST /categorization/dry-run` → `{suggestions: [{transactionId, categoryId, projectId, confidence, matchedRules}], summary}`.
- [ ] `POST /categorization/apply` (батч `transactionIds`, идемпотентно).
- [ ] Миграция расширения `categorization_rules` (новые поля условий/приоритета).

### N5.2 Прогноз кассовых разрывов
- [ ] `CashFlowForecastService` + `CashFlowForecastCalculator` (unit): скользящее среднее по дням недели (90 дней) + ScheduledPayment + RecurringRule + Invoice (dueAt) + PaymentRequest (approved, unpaid — из N2).
- [ ] Горизонт 30/60/90, по кошельку и суммарно; ответ `{days: [{date, openingBalance, inflow, outflow, closingBalance, riskLevel}], firstNegativeDate, minBalance, culprits: [...]}`; riskLevel ok/warning/critical.
- [ ] API `GET /reports/cash-flow-forecast?from=&to=&walletId=&horizon=`.
- [ ] Консоль `forecast:scan` → `BusinessEvent(balance.forecast_risk)` → `Notification` (новое событие `NotificationEvent`).

### N5.3 Детектор аномалий
- [ ] `AnomalyDetector`: среднее/σ по категориям/контрагентам за 90 дней (SQL-агрегаты), аномалия `|amount−mean| > k·σ` (k=3, настраивается) или всплеск частоты; ответ с объяснением `{transactionId, ..., reason}`.
- [ ] API `GET /reports/anomalies?from=&to=&k=&categoryId=`.
- [ ] Консоль `anomaly:scan` → Notification (правило `anomaly.detected`).

### N5.4 Ретро-разбор НДС
- [ ] `VatRetroService` + правила приоритета из `SettingKey: vat.retro_rules` (jsonb): контрагент → категория → регексп описания → кратность суммы.
- [ ] `POST /vat/retro-analyze` (обязательный dry-run) → suggestions с `matchedRule`/`reason`/`confidence`; `POST /vat/retro-apply` (`{transactionIds}` — только выбранные).
- [ ] Консоль `vat:retro-analyze [--from=] [--to=]`.

### N5.5 Ассистент-навигатор
- [ ] `AssistantServiceInterface` + `AssistantIntentParser` (регекспы/ключевые слова: период, категория, сумма) + `AssistantIntentHandler` по интентам (траты за период, кто должен, прогноз, топ-5 контрагентов, аномалии, остатки).
- [ ] `POST /assistant/ask` → `{intent, answer, data, sourceEndpoint}`; нераспознанный → 422 со списком интентов.

### Общее N5
- [ ] RBAC для новых маршрутов + `admin:sync`; Swagger (все операции с `responses`).
- [ ] Фронт: дашборд-виджеты/секции (прогноз разрывов, аномалии, ассистент-чат с кнопками-интентами), dry-run интерфейсы категоризации и ретро-НДС (список предложений с чекбоксами → apply).
- [ ] Тесты: Unit — `AutoCategorizationServiceTest`, `CashFlowForecastCalculatorTest`, `AnomalyDetectorTest`, `VatRetroAnalyzerTest`, `AssistantIntentParserTest`; API — `CategorizationDryRunCest`, `ForecastCest`, `AnomalyCest`, `VatRetroCest`, `AssistantCest`.
- [ ] Документация: API.md (разделы), README, CHANGELOG, Postman.

---

## Этап N6 — Метод начисления в P&L

- [ ] `ReportServiceInterface::incomeStatement(from, to, baseCurrency, method='cash'|'accrual', projectId, legalEntityId)` — расширить сигнатуру (и остальные отчёты — фильтры N1/N4).
- [ ] Accrual: выручка/расход по `Invoice.issuedAt`; авансы/частичные оплаты через `InvoicePayment`; операции без счёта — accrual = cash; использовать связи invoice_payments (этап A).
- [ ] Расширить `VatReport` методом (книга продаж/покупок).
- [ ] `?method=accrual` во всех 6 отчётах + `report/vat` (валидация: cash|accrual, иначе 422).
- [ ] **Документировать допущения методологии явно в API.md** (отдельный подраздел).
- [ ] Unit: `AccrualIncomeStatementTest` (сверка cash vs accrual на фикстурах со счетами и предоплатами).
- [ ] Фронт: переключатель метода на страницах отчётов (Tabs/Select), сохранение выбора.
- [ ] Финальный прогон: Psalm/PHPStan, typecheck/lint, полный `make test -- Api`, обновление Swagger-проверки (операции без responses = 0).

---

## Финальная сверка (после всех этапов)

- [ ] Полный прогон: Unit + API (`OK (N tests, M assertions)`), Psalm, PHPStan, фронт typecheck/lint/build.
- [ ] Swagger: `путей: N | операций: M | без responses: 0`.
- [ ] `migrate:generate` → «No database changes has been detected».
- [ ] API.md/README/CHANGELOG/Postman доведены до согласованности; таблица ролей обновлена.
- [ ] Доклад по этапам с фактическими цифрами прогонов.
