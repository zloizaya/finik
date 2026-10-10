# TODO — обгон Fin.IQ (этапы N1–N6 по TZ.md)

Порядок: N1 → N2 → N3, N4 независим (лучше после N3), N5 зависит от N1/N2, N6 зависит от N1/N4.
Финал каждого этапа: миграции → `admin:sync` → тесты → Psalm/PHPStan → фронт typecheck/lint → документация → коммит → доклад с цифрами.

---

## Этап N1 — Проекты (сквозная проектная аналитика)

### Бэкенд
- [x] Модуль `src/Module/Project/`: сущности `Project` (name unique, code nullable unique, status `active|paused|completed|archived` строковым полем + enum, startsAt/endsAt, budgetAmount nullable копейки, currency, customerId FK→counterparties SET NULL, responsibleUserId FK→users SET NULL, description, `deleted_at` soft delete, created_at/updated_at) и `ProjectMember` (project_id FK CASCADE, user_id FK CASCADE, role `manager|member|viewer`, unique(project_id, user_id)).
- [x] Enum `ProjectStatus`, `ProjectMemberRole` (string-backed, `::from()`).
- [x] Миграция `create_projects` + `create_project_members` (FK/unique — руками, генератор их не переносит); nullable FK `project_id` в `transactions`, `budgets`, `contracts`, `invoices`, `scheduled_payments`, `fixed_assets`, `stock_movements` (отдельная миграция-расширение, `SET NULL`).
- [x] Репозитории `ProjectRepositoryInterface` / `ProjectMemberRepositoryInterface` → Cycle-реализации (`findById/findWithDeleted/findByName/findByCode/findAll/findByIds/findPage/save/delete`; `findByProject/findByProjectAndUser/findProjectIdsByUser/save/delete`).
- [x] `ProjectServiceInterface` → `ProjectService`: CRUD + `restore` + `planVsFact(projectId, from, to)` + `members`/`addMember`/`removeMember` (автор — автоучастник role `manager`; доступ — через `ProjectAccessServiceInterface::memberProjectIds`, RBAC-спецкейс).
- [x] VO `ProjectPlanVsFact`: план (budgetAmount, разнесённый по периодам, либо из привязанных Budget) vs факт (SQL-агрегат транзакций с project_id) по категориям, `margin`, `marginPercent`, блок операций вне плана.
- [x] API: `GET/POST /projects`, `GET/PATCH/DELETE /projects/{id}`, `POST /projects/{id}/restore`, `GET /projects/{id}/plan-vs-fact?from=&to=`, `GET/POST /projects/{id}/members`, `DELETE /projects/{id}/members/{userId}`; маршруты `project/*` подключены в `config/common/routes.php`; `#[OA\Get]` + обязательные `#[OA\Response]`, Swagger-тег `Project`.
- [x] Исключения `#[UserException] + extends \RuntimeException` (404/409/422), явный catch в контроллере для статусов.
- [x] RBAC: префикс `project` у admin + manager; accountant — точечно `project/index|view|plan-vs-fact`; `admin:sync` → 58 items.
- [x] Объектные ограничения: `allowedProjectIds` из роли (∪ `memberProjectIds` через `ProjectAccessServiceInterface`) — AccessControlMiddleware + `OBJECT_ROUTES`, доступ/403, фильтрация списков транзакций/бюджетов.
- [x] **Сквозной фильтр `?projectId=`**: во всех 6 основных отчётах и `payment-calendar` — query-параметр + валидация в контроллерах (`/reports/vat` и `/reports/payroll` — без projectId).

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
- [x] Фильтр `projectId` на страницах отчётов (бэкенд — N2/N5, фронт-фильтры вместе с ними).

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
- [x] Таблица `approval_tokens`: token unique (`bin2hex(random_bytes(32))`), request_id FK, approverId FK, expiresAt (24 ч), usedAt; миграция.
- [x] Шаблон уведомления `payment_request.pending` со ссылкой-токеном (`NotificationEvent::PAYMENT_REQUEST_PENDING` + `NotificationMessageFactory::paymentRequestPending`; `ApprovalNotifier` шлёт `in_app` + `email`).
- [x] HTML-страница одобрения: `GET /approval/{token}` — публичный маршрут, рендер через `Yiisoft\View`, шаблон `resources/templates/approval/` (детали заявки; светофор на странице не показывается).
- [x] `POST /approval/{token}/approve`, `/reject` — публичные, проверка токена: срок (410), использование (409), соответствие approver (403); `decidedVia = email` (публичные), `web` (внутренний API).
- [x] Входящие webhook'и: `POST /webhooks/telegram` (проверка `X-Telegram-Bot-Api-Secret-Token`), `POST /webhooks/max` (`X-Max-Bot-Secret`) — парсят `finik;approve|<token>` / «Согласовать <token>», вызывают решение от имени approver, `decidedVia = telegram|max`; публичные (`PUBLIC_ROUTES`), неверный секрет → 403, ошибки решения → `200 {ok:false}` (без ретраев мессенджера).
- [x] Выдача токенов при переводе заявки в `pending` (на каждого approver текущего шага, повторный выпуск сжигает прежние), повторная отправка — `POST /payment-requests/{id}/resend-approval` (purge всех токенов заявки + новые уведомления, ответ `{resent: N}`).
- [x] Аудит: IP/User-Agent решения в `AuditAction::approve|reject` (фронт аудита рендерит «Старое → Новое»).
- [x] RBAC: новые маршруты в `PUBLIC_ROUTES` AccessControlMiddleware; `admin:sync` выполнен (`payment-request/resend-approval` — admin+manager, accountant 403).

### Фронт
- [x] В карточке заявки (N2): отображение ссылки-токена (`approvalUrl` — только для своего нерешённого шага) с кнопкой «Копировать».
- [x] Повторная отправка ссылок: пункт «Повторно отправить ссылки» в меню строки заявки (status `pending`) через ConfirmDialog.
- [x] Email-шаблон письма (текст со ссылкой) — тело уведомления `payment_request.pending` из `NotificationMessageFactory`.

### Тесты и качество
- [x] `tests/Api/ExternalApprovalCest.php`: валидный токен → approve/reject, использованный → 409, Telegram webhook верный/неверный секрет, MAX webhook, resend (свой шаг/чужой токен/статус/403); статусы 410 (истёкший) и 403 (не тот approver) закрыты unit `tests/Unit/PaymentRequest/ExternalApprovalControllerTest.php`.
- [x] Psalm/PHPStan чисто; фронт typecheck 0 / lint 0 errors; полный Api-сьют OK (689 tests, 4421 assertions), Unit OK (202 tests, 761 assertions).
- [x] Документация: API.md §32 (подраздел «Внешнее согласование»), README, CHANGELOG, Postman (папка External Approval, 7 запросов).

---

## Этап N4 — Группа компаний (несколько юрлиц)

### Бэкенд
- [x] Модуль `src/Module/LegalEntity/`: сущность `LegalEntity` (name, inn, kpp, ogrn, taxRegime — переиспользовать enum `TaxRegime` из Tax, taxRate, region, currency, isActive, created_at/updated_at); `UserLegalEntityAccess` (user_id, legal_entity_id, unique).
- [x] Миграции: `legal_entities`, `user_legal_entity_access`, nullable FK `legal_entity_id` в `wallets`, `counterparties`, `contracts`, `invoices`, `fixed_assets`, `employees` (+ транзакции — через кошелёк, либо прямой FK если TZ требует); **миграция данных**: создать юрлицо «Основное» и привязать существующие записи (обратная совместимость).
- [x] Репозитории + `LegalEntityServiceInterface`: CRUD + `consolidatedReport(from, to)` — сводка (ДДС, P&L, баланс, остатки) по доступным юрлицам, с разбивкой по юрлицам и по налоговым режимам + консолидированный итог.
- [x] **Tax-модуль:** `TaxProfile` получает `legalEntityId` FK; «один активный профиль на юрлицо»; `GET /tax/calculation?legalEntityId=`; `GET /tax/calculation/consolidated`.
- [x] Фильтр `?legalEntityId=` во всех отчётах (вместе/вместо `projectId`), платёжном календаре, `GET /tax/calculation`. **Отклонение:** `budget/plan-vs-fact` остался без `legalEntityId` — эндпоинт объектно-скоупится по бюджету (`allowedBudgetIds`), фактический фильтр там `projectId`.
- [x] API: `GET/POST /legal-entities`, `GET/PATCH/DELETE /legal-entities/{id}`, `GET .../consolidated-report?from=&to=`, `GET/POST/DELETE /legal-entities/{id}/access`; маршруты `legal-entity/*`; Swagger.
- [x] RBAC: `legal-entity/*` — admin; accountant — `index|view|consolidated-report`; manager — `index|view` (только доступные); объектные ограничения `getAllowedResourceIds(userId, 'legal-entity')`; `admin:sync`.
- [x] Изоляция данных: выборка сущностей/отчётов с учётом доступа пользователя к юрлицам.

### Фронт
- [x] Раздел `#/legal-entities` (только admin), CRUD + управление доступом пользователей (модалка «Доступ» — только admin).
- [x] Селектор юрлица в навбаре — глобальный фильтр («одно окно»), передаётся в отчёты (выбор не применяется к спискам — они серверно ограничены доступом).
- [x] Дашборд: консолидированная картина + разбивка по юрлицам; колонка «Юрлицо» в таблицах (кошельки, контрагенты, договоры, счета).
- [x] Проба секции, NAV-группа.

### Тесты и качество
- [x] `tests/Api/LegalEntityCest.php`: CRUD, доступ по юрлицам, консолидированный отчёт, изоляция (менеджер одного юрлица не видит операции другого).
- [x] Unit: `ConsolidatedReportCalculatorTest`.
- [x] Psalm/PHPStan; фронт typecheck/lint.
- [x] Документация: API.md 33, README, CHANGELOG, Postman (папка Legal Entities + `legalEntityId`).

---

## Этап N5 — Финансовый аналитик (без ИИ)

Общее: никаких внешних API/ML/MCP; только правила, статистика, регекспы, SQL-агрегаты.

### N5.1 Авторазнесение (расширение Categorization)
- [x] Приоритеты правил + `confidence` (доля совпавших условий); условия: описание (contains/regex), контрагент (counterpartyId/inn), сумма (диапазон), тип, счёт, юрлицо.
- [x] `POST /categorization/dry-run` → `{suggestions: [{transactionId, categoryId, projectId, confidence, matchedRules}], summary}`.
- [x] `POST /categorization/apply` (батч `transactionIds`, идемпотентно).
- [x] Миграция расширения `categorization_rules` (новые поля условий/приоритета).
- [x] ValueObjects: `MatchedRuleRef`, `AutoCategorizationSuggestion`, `DryRunResult`, `ApplyResult`.
- [x] `AutoCategorizationService` (Application) + интерфейс: фильтры (wallet/legalEntity/type/counterparty/amount range), `conditions[]` (description contains/regex, counterpartyInn equals/contains/startsWith/regex, counterpartyId), приоритет `priority ASC, id ASC`, `confidence = matched/total`.
- [x] `CategorizationController` (`dryRun`, `apply`) + роуты `categorization/dry-run`, `categorization/apply`.
- [x] `CategorizationRuleRepositoryInterface::findAllActive()` + реализация в `CycleCategorizationRuleRepository`.
- [x] Исправить PHPStan-ошибки в `AutoCategorizationService` (getProject→getProjectId, getCategoryId, типизация buildContext, usort).
- [x] Тесты: `CategorizationDryRunCest` (API), `AutoCategorizationServiceTest` (Unit).

### N5.2 Прогноз кассовых разрывов
- [x] `CashFlowForecastService` + `CashFlowForecastCalculator` (unit): скользящее среднее по дням недели (90 дней) + ScheduledPayment + RecurringRule + Invoice (dueAt) + PaymentRequest (approved, unpaid — из N2).
- [x] Горизонт 30/60/90, по кошельку и суммарно; ответ `{days: [{date, openingBalance, inflow, outflow, closingBalance, riskLevel}], firstNegativeDate, minBalance, culprits: [...]}`; riskLevel ok/warning/critical.
- [x] API `GET /reports/cash-flow-forecast?from=&to=&walletId=&horizon=`.
- [x] Консоль `forecast:scan` → `BusinessEvent(balance.forecast_risk)` → `Notification` (новое событие `NotificationEvent`).

### N5.3 Детектор аномалий
- [x] `AnomalyDetector`: среднее/σ по категориям/контрагентам за 90 дней (SQL-агрегаты), аномалия `|amount−mean| > k·σ` (k=3, настраивается) или всплеск частоты; ответ с объяснением `{transactionId, ..., reason}`.
- [x] API `GET /reports/anomalies?from=&to=&k=&categoryId=`.
- [x] Консоль `anomaly:scan` → Notification (правило `anomaly.detected`).

### N5.4 Ретро-разбор НДС
- [x] `VatRetroService` + правила приоритета из `SettingKey: vat.retro_rules` (jsonb): контрагент → категория → регексп описания → кратность суммы.
- [x] `POST /vat/retro-analyze` (обязательный dry-run) → suggestions с `matchedRule`/`reason`/`confidence`; `POST /vat/retro-apply` (`{transactionIds}` — только выбранные).
- [x] Консоль `vat:retro-analyze [--from=] [--to=]`.

### N5.5 Ассистент-навигатор
- [x] `AssistantServiceInterface` + `AssistantIntentParser` (регекспы/ключевые слова: период, категория, сумма) + обработка интентов в `AssistantService` (траты за период, кто должен, прогноз, топ-5 контрагентов, аномалии, остатки).
- [x] `POST /assistant/ask` → `{intent, answer, data, sourceEndpoint}`; нераспознанный → 422 со списком интентов.

### Общее N5
- [x] RBAC для новых маршрутов + `admin:sync`; Swagger (все операции с `responses`: 187 путей / 0 без responses).
- [x] Фронт: дашборд-виджеты/секции (прогноз разрывов, аномалии, ассистент-чат с кнопками-интентами), dry-run интерфейсы категоризации и ретро-НДС (список предложений с чекбоксами → apply).
- [x] Тесты: Unit — `AutoCategorizationServiceTest`, `CashFlowForecastCalculatorTest`, `AnomalyDetectorTest`, `VatRetroAnalyzerTest`, `AssistantIntentParserTest`; API — `CategorizationDryRunCest`, `ForecastCest`, `AnomalyCest`, `VatRetroCest`, `AssistantCest` (все существуют; итоговый прогон — в «Финальной сверке»).
- [x] Документация: API.md §34–§37, README, CHANGELOG (N5.1–N5.5), Postman (VAT: retro-analyze/apply).

---

## Этап N6 — Метод начисления в P&L

- [x] `ReportServiceInterface::incomeStatement(from, to, baseCurrency, method='cash'|'accrual', projectId, legalEntityId)` — расширить сигнатуру (и остальные отчёты — фильтры N1/N4).
- [x] Accrual: выручка/расход по `Invoice.issuedAt`; авансы/частичные оплаты через `InvoicePayment`; операции без счёта — accrual = cash; использовать связи invoice_payments (этап A).
- [x] Расширить `VatReport` методом (книга продаж/покупок).
- [x] `?method=accrual` во всех 6 отчётах + `report/vat` (валидация: cash|accrual, иначе 422).
- [x] **Документировать допущения методологии явно в API.md** (отдельный подраздел).
- [x] Unit: `AccrualIncomeStatementTest` (сверка cash vs accrual на фикстурах со счетами и предоплатами).
- [x] Фронт: переключатель метода на страницах отчётов (Tabs/Select), сохранение выбора.
- [x] Финальный прогон: Psalm/PHPStan, typecheck/lint, полный `make test -- Api` — **OK (783 tests, 5268 assertions)**; Swagger: 187 путей / 281 операция / без responses: 0.

---

## Финальная сверка (после всех этапов)

- [x] Полный прогон: **Api `OK (783 tests, 5268 assertions)`** (detached-контейнер после `tests/prepare-db.sh`), **Unit `OK (290 tests, 1129 assertions)`**, Psalm «No errors found!», PHPStan `[OK] No errors`, фронт: typecheck 0 ошибок, lint 0 errors / 33 warnings (известный паттерн RHF `watch()`), build OK.
- [x] Swagger: `путей: 187 | операций: 281 | без responses: 0` (проверено по спецификации `/swagger/json-url`, не грепом).
- [x] `migrate:generate` — diff обнаружен, но это **известный шум генератора** (804 строки: `CURRENT_TIMESTAMP` в `created_at`, drift размеров varchar, комментарии — тот же паттерн, что зафиксирован для contracts/invoices/budget_plans); ручные миграции авторитетны, сгенерированный файл удалён. Схема согласована: полный прогон миграций + все тесты зелёные.
- [x] API.md (§34–§37 + «Методы учёта»), README, CHANGELOG (N5.1–N5.6 + фикс сидов курсов), Postman (VAT retro-analyze/apply, отчётный `method`, 284+ запроса) — согласованы; таблица ролей в API.md обновлена.
- [x] Доклад по этапам с фактическими цифрами прогонов — выдан (2026-10-10/11).

### Итоговый фикс тестовой изоляции (предфинальный, 2026-10-10)

Полный прогон до починки падал на 4 сценариях (shuffle-зависимость): `AssistantCest` (фикстура «Аренда-<suffix>» совпадала подстрочным правилом авторазнесения с сидовой «Аренда») и три падения из-за глобальной чистки курсов (`yii currency:rates:clear` в `CurrencyCest`/`MultiCurrencyCest` уничтожал демобазу: у валютной транзакции сидов не оставалось курса → `warnings` в балансовом/консолидированном отчётах). Лечение: (1) `db:seed` создаёт исторический курс USD на дату валютного поступления сидов (`seedCurrencyRatesForHistory`); (2) тесты восстанавливают демобазу после чистки (`tests/Support/Helper/DemoRateBaseline.php`); (3) сценарий «предупреждений о курсе» переведён на период 2020-01 (раньше демобазы); (4) `ForecastCest` ставит тестовый курс на сегодня (upsert поверх сидового); (5) фикстура `AssistantCest` переименована в `OfficeCost-<suffix>`. Подмножество `AssistantCest|MultiCurrencyCest|LegalEntityCest|TaxLegalEntityCest|ForecastCest|CurrencyCest|ReportCest` — 84 tests, 821 assertions OK; полный сьют — зелёный (см. выше). Подробности — в AGENTS.md, раздел «ГРАБЛЯ (курсы в API-тестах)».
