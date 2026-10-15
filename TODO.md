# TODO — реализация TZ.md (этапы P1–P7)

Порядок взят из раздела «Порядок реализации» TZ (от «быстро к ценности»):
**P5 → P1 → P4 → P6 → P3 → P2 → P7**.

## Общие правила (проверять в каждом этапе)

- `declare(strict_types=1)` во всех новых файлах.
- Raw SQL запрещён (исключение — SQL-агрегаты в `Cycle*Repository` через Cycle DBAL, `:named`-плейсхолдеры).
- Сущности Cycle НЕ `final`, PK `private ?int $id = null`, `getId(): ?int`.
- `findAll/findRoot/findChildren` — всегда со стабильной сортировкой (`['id' => 'ASC']`).
- Списки — через `PaginationParams`/`PaginatedResult` + `ResponseFactory::paginated()`.
- Валидация — вручную через `ValidatorInterface` в контроллере; `Date(format: 'php:Y-m-d')`; `StringValue` без `max` (длина — отдельным `Length`); опциональные поля — `skipOnEmpty: true`; очистка в null — через `array_key_exists` (не `isset`).
- Доменные исключения: `extends \RuntimeException` + `#[UserException]` + явный catch в контроллере (404/409/422). `UserException` не наследовать.
- Деньги — целые копейки, `Money` VO, округление `Rounding::halfUp()`, без float.
- Мультивалютность: агрегации через `toBase()` с **локальным** `$rateCache` (не свойство сервиса!) + `ReportWarningCollector` (нет курса → `warnings[]`, не 422).
- Маршруты — в `config/common/routes.php`; литеральные пути ДО параметрических (`{id}`).
- OpenAPI: каждая операция имеет ≥1 `#[OA\Response]` (иначе весь `/swagger/json-url` отдаёт 500).
- `Idempotency-Key` — на POST-эндпоинтах, создающих ресурсы.
- RBAC: новые префиксы/маршруты в `RbacService::DEFAULT_ROLES`, затем `admin:sync`.
- `#[Column(type: 'enum')` НЕ использовать — только string-backed свойства (`Invoice::$status`).
- Тесты: `tests/Api/*Cest.php` (Bearer admin через Helper Auth), `tests/Unit/**`; не полагаться на seeded id, подчищать за собой (общая БД).
- Общие критерии приёмки этапа: `make test -- Api <NewCest>` зелёный; `make codecept -- run Unit` зелёный; Psalm `--no-cache` чисто; PHPStan level 6 чисто; фронт `typecheck`/`lint`/`build` без errors; Swagger — 0 операций без `responses`; API.md (§ + TOC + таблица ролей), CHANGELOG `[Unreleased]`, README (если новый модуль), Postman — папка; секретов в коде нет.

---

## ЭТАП P5. Импорт из Excel / CSV — ВЫПОЛНЕНО (2026-10-12)

- [x] Модуль `src/Module/Import/`: VO (`ImportMapping`/`ImportRow`/`ImportPreview`/`ImportResult`/`ImportEncoding`/`ImportDelimiter`), CsvParser (BOM, `;`,`,`,`\t`,`|`, cp1251), XlsxParser (PhpSpreadsheet: даты по серийнику/формату), `ImportSession` + миграция `20261012.100000`, `ImportService` (preview/commit/purge), стейдж-хранилище `IMPORT_STORAGE_PATH` (дефолт `/data/imports`, том `import_data`).
- [x] API: `POST /imports/preview` (201), `POST /imports/commit` (`Idempotency-Key`), `GET /imports` (пагинация), `GET /imports/{id}`; `import:purge --days=N`; RBAC префикс `import` (admin+manager), `admin:sync` 12 items.
- [x] Тесты: Unit 4 файла (358 Unit OK всего), `ImportCest` 21 test / 82 assertions OK. Psalm/PHPStan чисто.
- [x] Фронтенд: `#/imports` (группа «Аналитика», иконка `ArrowDownFromLine`), `ImportWizardModal` (file → mapping → result), секция/пробы RBAC, e2e `DENIED_PREFIXES.accountant`.
- [x] Документация: API.md §38 (+TOC+роли), CHANGELOG, README, Postman папка Import (5 запросов, `importSessionId`).
- Отклонения от черновика: API.md §38 (не §39), NAV_ITEM в «Аналитика» (не «Финансы»), `docs/import.md` не создавался (секции API.md/README достаточно), `Idempotency-Key` только на commit (preview — multipart, хеш тела всегда различается).
- [x] **Банковские выписки (2026-10-12):** `ClientBankExchangeParser` (1С «Клиент-Банк», CP1251) + `BankStatementXlsxParser` (Statement XLSX) — оба нормализуются в стандартные колонки, `suggestedMapping` работает без правок. DI-порядок: специализированные парсеры до универсальных CSV/XLSX. Тесты: unit +11 (47 в Import), `ImportCest` 24 tests OK (preview/commit на реальных файлах из `files_demo/`, 155 строк). Итог проверок: Unit 370 OK, Psalm/PHPStan чисто, Swagger 191 пути / 0 без responses, фронт typecheck 0 / lint 0 errors / vitest 34 OK.

---

## ЭТАП P1. Рентабельность по клиентам + когортный анализ / LTV

- [x] Прочитать AGENTS.md (этап K: SQL-агрегация отчётов, ReportRateResolver, warnings).
- [x] Модуль: добавить в `src/Module/Report/` (или новый `CustomerAnalytics`, если разрастётся):
  - [x] VO `CustomerProfitability` (`counterpartyId, counterpartyName, income, directExpense, margin, marginPercent, invoiceCount, avgInvoiceAmount, firstIncomeAt, lastIncomeAt, lifetimeDays, currency, warning`).
  - [x] VO `CustomerCohort` (`cohortMonth (Y-m-01), newCustomers, activeCustomers, retainedCustomers, retentionPercent, income, margin, ltv`).
  - [x] VO `CustomerProfitabilityReport` (`{from, to, baseCurrency, totals, byCounterparty[], warnings[]}`).
  - [x] VO `CustomerCohortReport` (`{cohorts[], baseCurrency, warnings[]}`).
- [x] Методология (закрепить в коде и API.md): доход = SUM income по `counterparty_id`; прямые расходы = SUM expense по `counterparty_id`; переводы исключены; косвенные не распределяются; `methodology: "direct_costs_only"`.
- [x] Репозиторий: `TransactionRepositoryInterface::aggregateByCounterpartyPeriod(from, to, ?counterpartyIds, ?walletIds): list<CounterpartyPeriodAggregate>` (JOIN counterparties, `transfer_group_id IS NULL`, GROUP BY counterparty+type+currency, `SUM::bigint`).
- [x] Сервис `CustomerAnalyticsServiceInterface` → `CustomerAnalyticsService`:
  - [x] `profitability(from, to, ?baseCurrency, ?projectId, ?legalEntityId)`; конвертация через `ReportRateResolver` (локальный кэш + warnings).
  - [x] `cohorts(monthsBack = 12, ?baseCurrency)` — когорта = месяц первой income; retention M+N; LTV = SUM(margin) / COUNT(DISTINCT counterparty).
- [x] API:
  - [x] `GET /reports/customer-profitability?from=&to=&baseCurrency=&projectId=&legalEntityId=&page=&perPage=` — `success()` с `totals` + пагинация внутри `data.byCounterparty` (не `paginated()`).
  - [x] `GET /reports/customer-cohorts?months=12&baseCurrency=&legalEntityId=`.
  - [x] Сортировка `margin ASC` по умолчанию, параметр `?sort=margin|income|ltv`.
  - [x] RBAC: accountant (через `report/*`) + manager (явные маршруты); `admin:sync`.
- [x] Тесты:
  - [x] Unit: `CustomerProfitabilityCalculatorTest` (маржа, %, клиент без расходов, отрицательная маржа, warning без курса, retention).
  - [x] Api: `CustomerAnalyticsCest` — 8–10 тестов (два клиента — прибыльный/убыточный, фильтр по проекту, пагинация, `baseCurrency=USD` через POST/DELETE `/currency/rates`, cohorts, RBAC manager/accountant 200, 401).
- [x] Фронтенд:
  - [x] Вкладка «Клиенты» в `pages/reports/reports-page.tsx` (Tabs legacy): таблица по контрагентам (маржа отрицательная — `styles.negative`, ссылка на `#/counterparties/{id}`).
  - [x] Блок «Когорты»: таблица месяц × доход/маржа/LTV + retention; `Bar` из `@gravity-ui/charts`.
  - [x] `features/customer-analytics/api/*` (`useCustomerProfitabilityQuery`, `useCustomerCohortsQuery`), `entities/customer-analytics.ts`, `qk.customerProfitability/customerCohorts`.
  - [x] Вкладка «Рентабельность» в карточке контрагента (мини-виджет).
  - [x] typecheck/lint/build.
- [x] Документация: API.md §39 (+TOC+роли) — §36 занят ассистентом, CHANGELOG, Postman «Report → Customer profitability/cohorts».

---
- [x] **Выполнено (2026-10-12):** модуль в `Report` (VO + `CustomerAnalyticsCalculator` + `CustomerAnalyticsService`), SQL-агрегаты `aggregateByCounterpartyPeriod`/`firstIncomeByCounterparty`, `GET /reports/customer-profitability` (пагинация внутри `data`, `sort=margin|income|ltv`) и `GET /reports/customer-cohorts`, RBAC manager-явные/accountant-по-`report/*`, `admin:sync`. Фронт: вкладка «Клиенты» (итоги, таблица, пагинация, когорты + bar-x LTV) и вкладка «Рентабельность» в карточке контрагента. Тесты: unit `CustomerAnalyticsCalculatorTest` 10 (фейки 3 репо дополнены методами), Api `CustomerAnalyticsCest` 9. Итог проверок: полный Api-сьют **OK (833 tests, 5588 assertions)**, Unit **OK (380 tests, 1464 assertions)**, Psalm (no-cache) чисто, PHPStan `[OK] No errors`, Swagger 193 пути / 287 операций / 0 без responses, фронт typecheck 0 / lint 0 errors / build OK (vitest: известный флейк transfer-теста, воспроизводится на чистом чекауте).

---

## ЭТАП P4. Дашборд собственника («Сколько я могу вывести»)

- [x] Прочитать AGENTS.md (отчёты: vat/payroll/payables, scheduled_payments, approvals, warnings).
- [x] Домен `src/Module/Report/` (или новый модуль):
  - [x] VO/калькулятор `OwnerDashboardCalculator`: чистая прибыль (income-statement); свободный кэш = остаток кошельков − резерв (НДС `payableVat` за квартал; НДФЛ/взносы ФОТ `totalCost` за месяц; ФОТ net невыплаченных; плановые платежи 30 дней; approved `payment_requests`; кредиторка `payables` dueAt ≤ +30 дней); запас прочности = свободный кэш / средний месячный операционный расход за 3 месяца; дивидендный потенциал = min(YTD-прибыль − выплаченные дивиденды, свободный кэш × safeRatio).
- [x] Настройка `dividend.safe_ratio` (дефолт 0.5) в `SettingKey`; опционально кошелёк «дивиденды» + категория типа `dividend` в `db:seed`.
- [x] API `GET /reports/owner-dashboard?asOf=&baseCurrency=&legalEntityId=` → `{asOf, baseCurrency, cash {total, byWallet[], reserved {...}}, freeCash, profit {...}, dividends {declared, paid, potential, safeRatio}, safetyMonths, warnings[], methodology}`.
  - [x] RBAC: только admin + accountant (явная строка маршрута `report/owner-dashboard` у accountant; manager — нет); `admin:sync`.
- [x] Тесты:
  - [x] Unit: `OwnerDashboardCalculatorTest` (резерв из моков отчётов, safeRatio, пустой период).
  - [x] Api: `OwnerDashboardCest` — 6 тестов (базовый расчёт; нет долгов → свободный кэш = cash; approved approvals → резерв растёт; нет курса → warnings; manager 403; accountant 200).
- [x] Фронтенд:
  - [x] Секция `owner` (`#/owner-dashboard`, видна при `roles.admin || roles.accountant`).
  - [x] Карточки: «Свободные деньги», «Чистая прибыль (YTD)», «Можно вывести», «Запас прочности, мес»; stacked bar cash vs reserved; блок «Из чего состоит резерв».
  - [x] Кнопка «Сформировать решение о дивидендах» → PDF (добавить вид `dividend-decision` в `document-template`).
- [x] Документация: API.md §40 (+TOC+роли), `docs/owner-dashboard.md` (методология), CHANGELOG, Postman.

---

## ЭТАП P6. Боты для Telegram и MAX (ввод операций) — ВЫПОЛНЕН

- [x] Прочитать AGENTS.md (этап 27: BankProviderRegistry; J1: CategorizationService; security: webhook-секреты, rate limit).
- [x] Модуль `src/Module/Bot/` по структуре из TZ (Enum BotProvider, VO IncomingMessage/BotReply/BotUserLink, BotProviderInterface, BotServiceInterface, ...).
- [x] Таблицы `bot_user_links` (unique `(provider, external_user_id)`) и `bot_link_codes` (код, TTL 10 мин); миграция.
- [x] Реализация общего `CommandParser` (знак −/+/по умолчанию; суммы «5000», «5 000,50», «5к», «5к500»; параметры `/категория`, `/кошелёк`, `/проект`, `/дата`; автокатегоризация через `CategorizationServiceInterface`).
- [x] Провайдеры: `TelegramBotProvider` + `TelegramApiClient` (PSR-18), `MaxBotProvider` + `MaxApiClient`; `BotProviderRegistry`.
- [x] Settings: `bot.provider.enabled.{telegram|max}`, `bot.webhook_secret.{provider}` (генерация в setup), `bot.bot_token.{provider}` (шифрование как bank credentials), `bot.default_wallet_id`, `bot.default_direction`, `bot.allowed_chat_ids`.
- [x] API:
  - [x] `POST /bot/webhook/{provider}/{secret}` — публичный bypass в `AccessControlMiddleware` по префиксу `bot/webhook/`, всегда 200.
  - [x] `POST /bot/link-code` (аутентифицированный), `DELETE /bot/link`, `GET /bot/links` (admin).
  - [x] Маршруты `bot/webhook|link-code|link-delete|link-list`; RBAC + `admin:sync`.
- [x] Консоль: `bot:webhook:setup {provider}` (setWebhook + секрет), `bot:webhook:delete {provider}`.
- [x] Тесты:
  - [x] Unit: `CommandParserTest` (29 кейсов), `TelegramUpdateParserTest` (8), `MaxUpdateParserTest` (7).
  - [x] Api: `BotCest` — 31 тест (telegram/max создают транзакцию; неверный secret → 401; непривязанный пользователь → подсказка; `/link`, `/balance`, `/unlink`; автокатегоризация; повтор `update_id` → без дубля; RBAC; неподдерживаемый provider → 404; настройки).
- [x] Фронтенд:
  - [x] Вкладка «Мессенджеры» в `#/settings`: таблица провайдеров (вкл/выкл, токен, webhook, дефолтный кошелёк/направление, разрешённые чаты).
  - [x] В `#/profile` — блок «Мессенджеры»: генерация кода привязки, отвязка, admin-список привязок.
  - [x] typecheck/lint/build.
- [x] Документация: `docs/bots.md` (BotFather, MAX бизнес-кабинет, setup, команды для сотрудников), API.md §41 (+TOC+роли), CHANGELOG, Postman.

> **Дополнительно сверх ТЗ:** идемпотентность webhook'а — повтор того же
> `update_id`/`event_id` (мессенджер ретраит вызов, пока не получил быстрый 200)
> не создаёт дубликат транзакции: таблица `bot_processed_updates` с уникальным
> индексом `(provider, update_id)`, захват записи до обработки, очистка —
> `bot:updates:purge [--days=30]`. Семантика поля `ok`: `true` — сообщение
> обработано ботом (в т.ч. штатные отказы с подсказкой), `false` — ошибка
> конфигурации/разбора; вебхук отвечает 200 всегда, кроме 401/404.

---

## ЭТАП P3. Передача платежей в банк «на исполнение» (без ЭЦП)

- [x] Прочитать AGENTS.md (этап 27: Bank; Approval; OneC 1CClientBankExchange; security: секреты, шифрование).
- [x] Зафиксировать границы: ЭЦП НЕ реализуется; подпись — в интернет-банке; API-интеграция только для 1–2 банков (Точка приоритет), остальное — файл `1CClientBankExchange`.
- [x] Модуль `src/Module/PaymentExecution/`:
  - [x] VO `PaymentOrder` (плательщик/получатель с реквизитами, purpose, vatRate/vatAmount, связи).
  - [x] Enum `PaymentStatus` (`pending_signature|signed|executed|rejected|failed`), VO `PaymentSubmissionResult`.
  - [x] `PaymentChannelInterface` (`getCode/getDisplayName/submit/status`).
  - [x] Сущности `PaymentSubmission` и `PaymentExport` + миграции.
  - [x] Каналы: `FileExportChannel` (`file_1c`), `BankApiChannel` (`bank_api:{providerCode}`, добавить `submitPayment()` в `BankProviderInterface` — Точка реальная, остальные `NotImplemented`), `WebhookChannel` (`webhook`).
- [x] Расширить `LegalEntity`: миграция + сущность + PATCH/GET + `LegalEntityPresenter` — `bank_account`, `bank_bik`, `bank_name`.
- [x] API:
  - [x] `POST /payment-requests/{id}/submit` (file_1c → сырой файл + `PaymentExport`, статус `sent`; bank_api:* → 202 + `PaymentSubmission` `pending_signature`).
  - [x] `POST /payment-requests/{id}/unsubmit` (409, если уже signed|executed).
  - [x] `GET /payment-submissions`, `GET /payment-exports` (постранично, admin+accountant).
  - [x] `POST /bank/webhook/{provider}/{secret}` — публичный bypass; секрет в settings (шифрование).
  - [x] Маршруты `payment-request/submit|unsubmit`, `payment-submission/index`, `payment-export/index`, `bank/webhook`; RBAC + `admin:sync`.
- [x] Настройки: `payment.execution.default_channel` (file_1c), `payment.execution.channels`, `bank.webhook_secret.{provider}`.
- [x] Консоль: `payment:status:poll` (опрос pending_signature → при executed: заявка `paid` + Transaction expense), `bank:webhook:generate {provider}`.
- [x] Тесты:
  - [x] Unit: `OneCClientBankExchangeFormatterTest` (секции, кириллица, НДС, рубли с копейками), `PaymentOrderBuilderTest`, `PaymentStatusTransitionTest`.
  - [x] Api: `PaymentExecutionCest` — 10 тестов (submit файлом из approved; 409 из paid; unsubmit; bank_api → pending_signature; webhook executed → paid + транзакция; RBAC; постраничный журнал; повтор с тем же Idempotency-Key → тот же ответ).
- [x] Фронтенд: кнопка «Передать в банк» с DropdownMenu (Файл 1С / Точка API / Webhook); раздел/вкладка «Платёжные поручения» (журналы submissions/exports); блок «Статус в банке» с externalId + «Обновить статус»; вкладка «Банки» — секция «Webhook от банка».
- [x] Документация: `docs/payment-execution.md`, API.md (+TOC+роли), CHANGELOG, Postman.

---

## ЭТАП P2. Интеграция с amoCRM / Битрикс24 («Сделка выиграна → план-факт в Finik»)

- [x] Прочитать AGENTS.md (этап 27: реестр провайдеров; security: webhook-секреты, rate limit, SSRF UrlGuard; Bank: resolveForOperation).
- [x] Зафиксировать: SDK CRM в ядро не тянуть; модуль `src/Module/Crm/` с реестром провайдеров.
- [x] Домен: `CrmProviderInterface` (`getCode/getDisplayName/verifySignature/normalizeWebhook`), `CrmProviderRegistry`, VO `CrmEvent` (`providerCode, externalId, type deal_won|deal_lost|deal_stage_changed, amount, currency, counterparty {...}, dealName, closesAt, rawPayload`).
- [x] Таблица `crm_events` с unique-индексом (`externalId + provider + eventType`) — идемпотентность ретраев CRM.
- [x] Поведение: `deal_won` → `ScheduledPayment` (in, dueDate = closesAt или +`crm.default_due_days`), контрагент через `resolveForOperation(name, inn, email)` (расширить резолв по email/телефону — unique-индекс `counterparties.email` или справочник контактов); `deal_lost` → отмена `planned`-платежа; `deal_stage_changed` → опционально по настройке.
- [x] Настройки: `crm.provider.enabled.{amocrm|bitrix24}` (false), `crm.webhook_secret.{provider}` (генерация консолью), `crm.default_due_days` (0), `crm.default_wallet_id`.
- [x] API:
  - [x] `POST /crm/webhook/{provider}/{secret}` — публичный (собственный bypass в `AccessControlMiddleware` по префиксу `crm/webhook/`), 202.
  - [x] `GET /crm/events` (admin), `GET /crm/providers` (admin).
  - [x] Маршруты + RBAC + `admin:sync`.
- [x] Консоль: `crm:webhook:generate {provider}`, `crm:event:replay {eventId}`.
- [x] Тесты:
  - [x] Unit: `CrmWebhookNormalizerTest` (amo/bitrix payload → CrmEvent), `CrmEventProcessorTest` (won создаёт, lost отменяет, повтор externalId идемпотентен).
  - [x] Api: `CrmCest` — 10 тестов (webhook без секрета → 401; неверная подпись → 401; won создаёт плановую; lost отменяет; повтор без дубля; контрагент по ИНН; `GET /crm/events` admin 200 / manager 403).
- [x] Фронтенд: вкладка «CRM» в `#/settings` (таблица подключений, secret-маска `***`, «Скопировать URL вебхука», форма due_days/wallet); вкладка «Сделки из CRM» в карточке контрагента.
- [x] Документация: API.md §43 (+TOC+роли), `docs/crm-integration.md` (настройка webhooks в amoCRM и Bitrix24), CHANGELOG, Postman.

---

## ЭТАП P7. Прямая загрузка в 1С:Бухгалтерию (EnterpriseData)

- [x] Прочитать AGENTS.md (этап L3: OneC CommerceML; P3: `OneCClientBankExchangeFormatter` — переиспользовать).
- [x] Расширить `src/Module/OneC/` (реальный путь — `src/Module/Job/OneC/`):
  - [x] `OneCBuhExportServiceInterface` → `OneCBuhExportService` (`exportCounterparties/exportInvoices/exportBankDocuments`, каждый → `GeneratedDocument {fileName, content, contentType}`).
  - [x] Форматтеры: `EnterpriseDataFormatter` (подмножество XDTO: `Catalog_Контрагенты`, `Document_СчетФактураВыданный`, `Document_ПоступлениеНаРасчетныйСчет`), `OneCClientBankExchangeFormatter` (из P3).
  - [x] `OneCFormatRegistry`.
- [x] API:
  - [x] `GET /1c/export/enterprise-data?from=&to=&types=counterparties,invoices,payments` — сырой XML.
  - [x] `GET /1c/export/client-bank?from=&to=` — сырой текстовый файл.
  - [x] `POST /1c/push/{target}` — на webhook 1С (`1c.webhook_url` из настроек); без URL → 422.
  - [x] Маршруты `onec/enterprise-data|client-bank|push`; RBAC: префикс `onec` (admin+accountant); `admin:sync`.
- [x] Тесты:
  - [x] Unit: `EnterpriseDataFormatterTest`, `OneCClientBankExchangeFormatterTest`.
  - [x] Api: `OneCBuhExportCest` — 8 тестов (валидный формат, фильтр по типам, RBAC, пустой период, push без URL → 422).
- [x] Фронтенд: `#/settings` → вкладка «1С» (формат, период, «Выгрузить», список последних выгрузок).
- [x] Документация: `docs/1c-enterprise-data.md` (настройка обмена в 1С:Бухгалтерии, ограничения подмножества), API.md (+TOC+роли), CHANGELOG, Postman.

---

## Что важно НЕ делать (из TZ)

- `#[Column(type: 'enum')]` — только string-backed свойства.
- Кэш курсов в свойстве сервиса (FrankenPHP worker).
- `isset` для очистки в null — только `array_key_exists`.
- `StringValue` с `max` — длина через `Length`; не забывать `skipOnEmpty: true`.
- Полагаться на id из сидов в тестах.
- Наследовать `UserException` (`@final`) — только атрибут `#[UserException]`.
- Литеральные маршруты после `{id}`.
- Подписывать платежи / хранить ЭЦП (P3 только доводит документ).
- Дублировать логику ботов — общий `CommandParser`/`BotService`, различается только транспорт.
