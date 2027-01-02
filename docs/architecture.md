# Architecture

## DDD
- **Модули независимы**, взаимодействуют только через контракты (интерфейсы).
- Домен не зависит от инфраструктуры; инфраструктура реализует контракты домена.
- Общая база репозиториев — `src/Shared/Infrastructure/Repository/AbstractCycleRepository`
  (`persist()`, `deleteEntity()`, `repository()` возвращает `Select\Repository`).
- DI-привязки контрактов к реализациям — `config/common/di/modules.php`;
  вынесенные модули добавляют свои привязки через `extra.config-plugin`
  (`modules/backend/<Имя>/config/di.php`).
- Расширяемые наборы однотипных реализаций собираются DI-тегами
  (`TagReference::to(...)`), а не перечислением классов в фабрике. Например,
  CRM-провайдеры помечаются тегом `crm-provider`: `AmoCrmProvider` —
  в `finik/module-crm-amocrm`, `Bitrix24Provider` — в
  `finik/module-crm-bitrix24`, а `CrmProviderRegistry` получает оба через
  `TagReference`. Ядро `finik/module-crm` хранит только общие CRM-контракты и
  те сущности/репозитории amoCRM, которые нужны Imbox.

## Структура модуля
```
src/Module/<Имя>/
  Domain/
    Entity/          # Cycle-сущности (НЕ final — Proxy наследует)
    Repository/      # интерфейсы репозиториев
    Service/         # контракты сервисов (интерфейсы)
    Enum/            # enum-ы (string-backed в БД)
    ValueObject/     # VO с toArray()
    Exception/       # #[UserException] extends \RuntimeException
  Application/
    Service/         # реализации сервисов
    Listener/        # подписчики BusinessEvent
  Infrastructure/
    Repository/      # реализации репозиториев на Cycle
    Provider/        # внешние интеграции (Bank, CRM, Bot)
    Parser/          # парсеры файлов (Import, OneC)
  Api/
    Controller/
    Presenter/
    Middleware/
  Console/           # консольные команды модуля
  Migration/         # Cycle-миграции модуля (см. docs/ops.md)
```

Модуль, вынесенный в build-time пакет, повторяет ту же раскладку внутри
`modules/backend/<Имя>/`:

```
modules/backend/uis/
  src/               # Domain/Application/Infrastructure/Api/Console
  migrations/        # Cycle-миграции пакета
  config/            # di.php, routes.php, events.php
  composer.json      # extra.finik-module + extra.config-plugin
```

Namespace пакета остаётся `App\Module\<Имя>`; Composer подключает его через
path-репозиторий, а `extra.config-plugin` добавляет DI, маршруты и слушатели
в корневые группы. Cycle находит сущности пакетов через
`@root/modules/backend` в `entity-paths`, Swagger обходит их `Api`-каталоги, а
миграции попадают в `config/migrations.generated.php`. Примеры —
`modules/backend/uis` (`finik/module-uis`) и `modules/backend/imbox`
(`finik/module-imbox`), см. `docs/modules.md`.

## API-слой
- Базовые презентеры и фабрика ответов — `src/Api/Shared/`
  (`ResponseFactory`: `success()`, `fail()`, `notFound()`, `failValidation()`;
  для списков — `CollectionPresenter(new ItemPresenter())`).
- Маршруты — `config/common/routes.php`:
  `Route::get('/wallets/{id}')->action([WalletController::class, 'view'])->name('wallet/view')`.
  Маршруты вынесенного модуля лежат в `modules/backend/<Имя>/config/routes.php`
  и попадают в общую группу через `extra.config-plugin`.
- Параметры пути (`{id}`) внедрять **только** через `#[RouteArgument] int $id`.
- Валидация — `ValidatorInterface` с правилами в контроллере.
- JSON-тело — `getParsedBody()` (уже распарсено RequestBodyParser).
- Исключения домена — `#[UserException]` (`Yiisoft\ErrorHandler\Exception\UserException`
  `@final`, наследовать нельзя), мапятся в JSON fail-ответ.
  Доменные исключения в контроллерах ловить **явно** и маппить в нужный
  HTTP-код (`notFound()` / `fail(..., httpCode: Status::…)`), иначе всё
  отдаётся 400.

## Middleware (порядок)
`Group::middleware(CsrfProtectionMiddleware, AuthenticationMiddleware, AccessControlMiddleware)`
в `config/common/di/router.php`. Порядок важен:
1. CSRF — `Sec-Fetch-Site: cross-site` → 403; сверка Origin с X-Forwarded-Host/Host.
2. Authentication — Bearer ?? httpOnly-cookie → атрибут `userId`.
3. AccessControl — `PUBLIC_ROUTES` / `AUTHENTICATED_ROUTES` / RBAC + объектные
   ограничения (`allowedWalletIds`, `allowedBudgetIds`, `allowedProjectIds`,
   `allowedLegalEntityIds`).

## Модули (сводно)
| Модуль | Назначение |
|---|---|
| Auth | Логин, токены/cookie, пользователи, профиль |
| Rbac | Роли и права, объектные ограничения |
| Module | Реестр модулей, runtime-состояния, доступ к маршрутам |
| Wallet | Кошельки, баланс из операций (SQL-агрегат) |
| Category | Иерархические категории |
| Transaction | Доходы/расходы/переводы (в т.ч. мультивалютные) |
| Budget | Лимиты, план-факт, пороги |
| Report | P&L, Cash Flow, Balance Sheet, AR/AP, Aging, календарь, НДС, ФОТ, ассистент, аномалии, прогноз, owner-dashboard, рентабельность, когорты |
| Export | Выгрузка для 1С (CSV/JSON) |
| Counterparty | Справочник контрагентов |
| Contract | Договоры |
| Invoice | Счета на оплату, платежи, скидки (`InvoiceTotalsCalculator`), вкладки карточки и документы |
| PaymentSchedule | Плановые платежи, календарь |
| Recurring | Повторяющиеся операции |
| Notification | Уведомления и правила |
| Settings | Настройки (ключи + оверрайды) |
| Currency | Курсы валют |
| Vat | НДС, счета-фактуры, книга НДС |
| Attachment | Вложения, каскадное удаление |
| Pdf | PDF-формы из DOCX/XLSX/HTML-шаблонов (mPDF) |
| DocumentTemplate | Шаблоны печатных форм: Office (.docx/.xlsx) и HTML (.html/.htm) |
| OneC | Обмен CommerceML 3.1 |
| Tax | Налоговые режимы |
| Approval | Пороговое согласование |
| FixedAsset | ОС и амортизация |
| Payroll | Сотрудники и ФОТ |
| Absence | Отсутствия сотрудников: типы, календарь месяц/неделя, проверка пересечений, soft delete |
| Inventory | Товары, склады, движения, заявки на закупку и партии закупок |
| Project | Проекты и команды |
| LegalEntity | Юрлица и группа компаний |
| Import | Импорт CSV/XLSX/банковских выписок |
| Bank | Подключения к банкам (Sber, Modulbank, stub), импорт выписок и автосопоставление платежей со счетами (`BankInvoiceMatcher`) |
| Idempotency | Защита POST по ключу |
| Job | Фоновая очередь на Cycle |
| Categorization | Автокатегоризация операций |
| Bot | Telegram/MAX боты |
| Crm | amoCRM/Битрикс24 webhooks |
| Imbox | Лента диалогов из внешних каналов |
| PaymentRequest | Заявки на оплату, светофор, маршруты |
| PaymentExecution | Передача заявок в банк (file/API/webhook) |
| Health | Liveness/readiness |
| CrmAutomation | Правила «когда → если → тогда», 18 действий, dry-run, журнал и webhook-доставки |
| Deal | CRM-сделки, воронки, стадии, теги, типы, пользовательские поля и скидки позиций (`LineTotals`) |

### Build-time пакеты модулей

Реестр `config/common/modules.php` собирается из `config/modules/core.php`
(ручной список) и `config/modules/generated.php` (модули установленных
пакетов). Пакет объявляет `extra.finik-module` в `composer.json`; генератор
`bin/finik-modules` собирает реестр, каталоги миграций, карту консольных
команд, frontend-манифест, `transpilePackages` и `modules.lock.json`.

Пакет — это build-time единица. `module:enable`/`module:disable` управляют
только runtime-доступностью в `module_states`; код пакета появляется в образе
при сборке и исчезает из образа при пересборке без пакета. Таблица
`module_installations` фиксирует установленные пакеты и хеши манифестов.
Подробности — в `docs/modules.md`.

Опциональные интеграции не должны требовать своих классов в ядре. Пример —
метрики CRM-автоматизации: Salebot, Bizon365 и UIS регистрируют адаптеры через
DI-тег `crm-automation-metrics`, а `CrmAutomationEntityGateway` получает только
нейтральный реестр. Если пакет не установлен, его метрики просто отсутствуют и
автоматизация продолжает работать.

## Модули: интеграции (архитектурные решения)

### Counterparty
- Модуль **заменил** `SberCorrespondent` — контрагенты самостоятельный модуль.
- `Transaction` хранит **только FK** `counterparty_id` (nullable), имя резолвится
  презентером через `CounterpartyRepositoryInterface`.
- Справочник пополняется синхронизацией выписок + ручным `POST /counterparties`.
- Дубль name → 409, дубль inn/ogrn → 409 (уникальные индексы).
- `counterparty:clear` **удаляет всех** — после тестов `yii db:seed`.

### Bank
- `BankProviderRegistry`: `sber` (реальный), `modulbank` (реальный),
  `stub` (только APP_ENV=test).
- Контракт `BankProviderInterface`: `getCode/getDisplayName/getSettingFields/
  authenticate/fetchStatement/fetchIncrement/fetchCorrespondents/
  submitPayment/paymentStatus/supportsPaymentStatusPoll`.
- СберБизнес принимает РПП через `POST /fintech/api/v1/payments` **без**
  `digestSignatures` (черновик `CREATED`, подпись — в интернет-банке) и
  отдаёт статус через `GET .../payments/{externalId}/state`; `externalId` —
  UUID v4, генерируется провайдером. Суммы уходят строкой рублей (из копеек,
  без float). OAuth refresh Сбера не документирует scope: согласия
  `GET_STATEMENT_ACCOUNT` и `PAY_DOC_RU` запрашиваются при получении
  `refresh_token` в ссылке авторизации.
- Учётные данные шифруются sodium secretbox, master key —
  `CREDENTIALS_MASTER_KEY` (общий `App\Shared\Security\SecretBox`).
- Дедупликация операций — **только** по unique `(bank_connection_id,
  external_operation_id)` в `bank_statement_imports`. Контентной («день+сумма+описание»)
  проверки **нет сознательно** — пропускала бы легитимные одинаковые платежи.
- `fetchStatement` — генератор: исключения выстреливают только при итерации.
- Modulbank: `fetchIncrement` → `BankNotSupportedException::create()`,
  `fetchCorrespondents` → `[]`. Коды ошибок: InvalidCredentials→422,
  AccountNotFound→404, RateLimit→503, getCode()=503→503, иначе→502
  (422, не 401 — глобальный `UNAUTHORIZED_EVENT` на фронте разлогинивал бы).
- Песочница Modulbank регенерирует id операций на каждый запрос — повторный
  sync дублирует (демо-особенность, в проде id стабильны).

### OneC
- Формат — CommerceML 3.1 (XML).
- Парсер `CommerceMlParser` — **строковый**, не DOM/XPath: кириллические
  префиксы commerce-ML не переносятся между вызовами `DOMXPath`. Не пытаться
  «улучшить» до XPath без тестов на реальном документе.
- Значения в выгрузке — CDATA через `createCDATASection()`; `]]>` экранируется
  (`]]]]><![CDATA[>`).
- Ошибка одного элемента не прерывает импорт (`errors[]`).

### Import (банковские выписки)
- Порядок в DI важен: специализированные парсеры **до** универсальных
  `XlsxParser`/`CsvParser` (`CsvParser::supports()` берёт любой не-zip текст).
- `ClientBankExchangeParser` (1С): направление по расчётным счетам,
  дата — по `ДатаПоступило`/`ДатаСписано` (**дата исполнения**, не `Дата=`
  платёжки), имя склеивается из `Плательщик1/2/3`.
- `BankStatementXlsxParser`: `supports()` дешёвый — ZipArchive + поиск
  «Датаоперации» в `sharedStrings.xml`/`sheet1.xml`; RichText разрезан на
  фрагменты — голый `str_contains('Дата операции')` НЕ находит.
- Сумма возвращается «как в файле» (`15000.00`), копейки — в `ImportRow::parseAmount`.

### Bank (синхронизация выписок и автооплата счетов)
- `BankStatementSyncService::syncConnection()` импортирует операции провайдера
  (Sber/Modulbank/stub) в `transactions` с `TransactionOrigin::bank(connectionId)`
  и `bank_statement_imports` (unique `connection_id + operation_id`). После
  коммита импорта `BankInvoiceMatcher` ищет однозначное совпадение входящей
  операции со счетами `receivable` в статусах `sent|partially_paid|overdue`:
  номер счёта в назначении платежа (`InvoiceNumberMatcher`, нормализация
  регистра/ё/пробелов и границы токена), валюта, ИНН/контрагент,
  `0 < amount <= outstanding`. При единственном кандидате вызывается
  `InvoiceService::registerPayment` с существующей `transaction_id` и
  `source=bank`; при неоднозначности/несовпадении/переплате — пропуск без
  ошибки синхронизации. Повторный импорт не создаёт дублей (проверка
  `InvoicePayment` по `transaction_id` и unique constraint); ошибки матчинга
  логируются, но не откатывают импорт. `BankStatementSyncResult` дополнен
  `matchedInvoices`, аудит — `invoice.bank_payment_matched`.
- `BankPartyClassifier` относит сторону операции к юрлицам/ИП (по ОПФ в
  названии или реквизитам: 10-значный ИНН, КПП, ОГРН) и ведёт их в
  `Counterparty`; физлица создаются/ищутся в `Contact` по ФИО. И синхро-
  низация выписки, и `BankCorrespondentSyncService` используют этот
  классификатор; импортированная операция с физлицом получает `contact_id`
  (аддитивная миграция), а `BankCorrespondentSyncResult` — счётчики
  `contactsCreated`/`contactsUpdated`.
- Скидки счетов считаются единым доменным `InvoiceTotalsCalculator` (см.
  `docs/conventions.md`); результат сохраняется в позициях (`amount`,
  `vatAmount`) и счёте (`amount`, `subtotal`, `discount*`, `vatAmount`), поэтому
  PDF, УПД, акт, 1С-экспорт и бухгалтерские проводки используют итоговые суммы.

- Скидки позиций сделки считаются общим целочисленным `LineTotals`
  (см. `docs/conventions.md`): `deal_items.discount_percent` 0..100,
  сохраняются итоговые `amount` и `vatAmount` после скидки, а `deals.amount`
  равен сумме итогов позиций. При создании счёта из сделки скидка позиции
  переносится в `invoice_items.discount_percent` и пересчитывается
  `InvoiceTotalsCalculator`; PDF/УПД/акт/экспорт используют итоговые суммы.

### Bot
- Динамические ключи в `settings`: `bot.provider.enabled.{provider}`,
  `bot.bot_token.{provider}`, `bot.webhook_secret.{provider}`,
  `bot.default_wallet_id`, `bot.default_direction`, `bot.allowed_chat_ids`
  (JSON-массив). **В `SettingKey` их не добавлять.**
- **Идемпотентность webhook'ов (claim-first):** запись в `bot_processed_updates`
  создаётся **до** обработки, unique `(provider, update_id)`. `markProcessed()`
  ловит Throwable и перепроверяет `wasProcessed()` (у Cycle DBAL нет
  `DuplicateKeyException`), rethrow-ит чужие ошибки.
- **Семантика `ok`:** `true` — сообщение обработано (в т.ч. штатные отказы:
  не привязан, нераспознанная команда, несуществующая категория — там `reply`
  с подсказкой); `false` — ошибка конфигурации/разбора. HTTP всегда **200**,
  кроме 401 (неверный секрет) и 404 (провайдер вне `[telegram, max]`, проверяется
  **раньше** секрета).
- `BotSettingsServiceInterface::hasToken()`/`hasWebhookSecret()` проверяют
  признак **без расшифровки** (иначе битый blob другого мастер-ключа ломает
  всю вкладку). `getToken()`/`getWebhookSecret()` расшифровывают и падают
  громко.
- `CommandParser`: знак `−`/`+`, суммы `5000`/`5 000,50`/`5к`/`5к500`/`1,5к`
  (NBSP, narrow NBSP, пробел, `_`; суффикс «к»/«k» только вне слова), параметры
  `/категория`, `/кошелёк`, `/проект`, `/дата`, команды `/start`, `/help`,
  `/link`, `/unlink`, `/balance`, `/last`, `/whoami`.

### CRM
- Секрет — динамический ключ `crm.webhook_secret.{provider}` в `settings`
  через SecretBox. **В `SettingKey` не добавлять.**
- `verifySignature`: пустой заголовок `X-Signature` → `true` (пропуск);
  несовпадение → **401** (не 403).
- Порядок проверок webhook: 404 (провайдер) → 401 (секрет URL) → 403 (disabled)
  → 401 (X-Signature) → 422 (payload) → **202**.
- Резолв контрагента: **inn → email → name** (Counterparty расширен полем
  `email` unique + `phone`).
- `CrmEventProcessor` при повторе отдаёт `duplicate=true` и **202**, не создавая
  второй платёж.

### Пользовательские поля (Deal/Contact/Counterparty)
- Общие определения — `custom_field_definitions` с `entity_type`
  (`deal|contact|counterparty`); уникальность `code` и `lower(name)` —
  в рамках типа сущности. Значения — отдельные таблицы
  `deal_custom_field_values`, `contact_custom_field_values`,
  `counterparty_custom_field_values` (unique `(field_id, entity_id)`,
  FK на владельца и определение с `ON DELETE CASCADE`). Системные колонки
  `deals`/`contacts`/`counterparties` не меняются.
- `code` — стабильный слаг, после создания неизменяем; в автоматизации поле
  сделки адресуется как `custom.<code>`. Дубликаты code/name → `409`, смена
  типа при наличии значений → `409`.
- Типы: `text/textarea/integer/money/number/boolean/date/datetime/select/
  multiselect/reference`; деньги — целые копейки, `number` — `numeric(20,6)`
  (в PHP строка, в API — number), reference — whitelist
  `user/contact/counterparty/project/contract/legal_entity`.
- `DELETE` используемого поля — архивирование (`archived_at`, `isActive=false`)
  с сохранением значений; свободное поле удаляется физически. `includeArchived`
  доступен только admin. Чтение определений — всем, кто видит сущность;
  мутации определений — только admin.
- Общий сервис `App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface`
  принимает `CustomFieldEntityType`; `DealCustomFieldServiceInterface` —
  обратно-совместимый фасад для `/deal-custom-fields`, `customFields` сделки и
  CRM Automation. Запись значений контакта/контрагента идёт в одной транзакции
  с родительской сущностью.
- `POST /deals|/contacts|/counterparties` проверяют обязательные активные поля и
  применяют defaults; `PATCH` — только присланные коды (patch-семантика),
  ошибки `422` с путями `customFields.<code>`. `GET /deals|/contacts|/counterparties/{id}`
  добавляет карту `customFields`; списки карту не отдают, чтобы не создавать N+1.
- CRM Automation поддерживает custom-поля сделок и контрагентов:
  `EntityCustomFieldDefinitionProvider` маппит определения shared-сервиса в
  `FieldDefinition`, meta отдаёт активные поля как `custom.<code>`, архивные
  остаются resolvable для старых правил. Снимки `DealService`/
  `CounterpartyService` и `CrmAutomationEntityGateway` включают значения
  плоскими ключами; `set_field` пишет через общий `CustomFieldServiceInterface`
  (сделки — через фасад Deal) и публикует `deal.field_changed`/
  `counterparty.updated`. Для периодических правил значения контрагентов
  грузятся пачкой (`valuesForEntities`), без N+1. Контакт — не сущность
  автоматизации.
- Маршруты `deal-custom-field/*`, `contact-custom-field/*`,
  `counterparty-custom-field/*` привязаны к соответствующим модулям; при
  отключении модуля — `404 module_disabled`, данные сохраняются.

### PaymentExecution
- Три канала: `file_1c` (файл Клиент-Банк), `bank_api` (через Bank + polling),
  `webhook` (HTTP-callback, публичный `POST /bank/webhook/{provider}/{secret}`).
- Статусы: `pending_signature → sent → signed → executed` + терминальные
  `rejected`/`failed`. Повторная передача — только после терминального,
  отзыв — `POST .../bank/unsubmit`.
- Настройка `payment.execution.default_channel` (дефолт `file_1c`).

### Project
- Плоский проект, **без иерархии** (отклонение от черновика ТЗ).
- Автор при создании автоматически становится участником с ролью `manager`.
- Soft-deleted проекты **не отдаются** (`GET /projects` всегда исключает),
  фильтра `includeDeleted` нет — restore-эндпоинт из UI недостижим.
- Доступ: `allowedProjectIds` (роль с ограничениями) **∪** `memberProjectIds`
  (участник). `GET /transactions`/`GET /budgets` фильтруются по
  `allowedProjectIds`; явный `projectId` вне доступа → 403.
- **ОС на план-факт НЕ влияют** — у FixedAsset нет `projectId`.

### LegalEntity
- Nullable FK `legal_entity_id` в wallets/counterparties/contracts/invoices/
  fixed_assets/employees (SET NULL при удалении юрлица).
- Миграция модуля LegalEntity создаёт юрлицо «Основное» (нужно для
  demo/тестов). Backfill существующих записей не выполняется: цепочка
  схлопнута под чистую установку.
- `ContractService`/`InvoiceService` при create с пустым `legalEntityId`
  **наследуют** юрлицо контрагента (`$legalEntityId ??= $counterparty->getLegalEntityId()`).
- Transaction юрлица не имеет — определяется через кошелёк.
- Консолидация — `ConsolidatedReportCalculator::calculate()` (сумма + разбивка
  по `taxRegime`, `mergeWarnings`).
- Литерал `GET /legal-entities/consolidated-report` регистрируется **до**
  `GET /legal-entities/{id}` — иначе `{id}` перехватит.

### DocumentTemplate
- Активный шаблон на вид документа **один**: активация гасит прежний, смена
  `documentType` снимает активность.
- `PATCH` не принимает файл — `$_FILES` в PATCH пуст. Отдельный
  `POST /document-templates/{id}/file`.
- Ключи плейсхолдеров — только `[A-Za-z0-9_.]+` (кириллица не распознаётся,
  попадает в `unknownPlaceholders`).
- **Ошибка рендера НЕ проглатывается:** любой Throwable →
  `DocumentTemplateRenderFailedException` → HTTP 400.
- Шаблон для печати разрешает `DocumentTemplateResolver`: без `templateId` —
  ровно один активный шаблон вида; ноль активных → `422
  document_template_missing`, несколько → `422 document_template_ambiguous` со
  списком `availableTemplates`. Явный `templateId` должен существовать, быть
  активным и совпадать по виду документа, иначе `422
  document_template_not_selectable`.
- Поддерживаются **DOCX/XLSX и HTML** (`.html`/`.htm`, `text/html`), тип
  определяется по содержимому (`TemplateInspector` / `HtmlTemplateInspector`).
  HTML проходит `HtmlTemplateSanitizer` (запрет script/iframe/object/embed,
  inline-обработчиков, `javascript:` и внешних http(s)-ссылок/ресурсов; разрешены
  таблицы, безопасный inline-CSS, data-URI raster-картинки).
- HTML-синтаксис: `{{key}}` (значения экранируются), условные блоки
  `{{#key}}...{{/key}}` и `{{^key}}...{{/key}}` с вложенностью, булевы режимные
  флаги `forPDF`/`forPRINT` (`forPDF=true`, `forPRINT=false` при генерации PDF).
  Серверные raw-HTML фрагменты — `TrustedHtml`/сентинелы таблиц позиций.
- Встроенные HTML-бланки `Resources/defaults/invoice-qr.html` и `act.html`
  устанавливаются активными по умолчанию аддитивной миграцией
  `20270123.120200_0_default_seed_html_document_templates` и идемпотентным
  `DefaultDocumentTemplateInstaller` (команда `document-template:install-defaults`,
  `db:seed`); прежние активные пользовательские шаблоны деактивируются, но не
  удаляются. Записи ссылаются на `builtin://…`, которые резолвит
  `LocalTemplateStorage` (ресурсы read-only). Бланки повторяют структуру
  эталонных форм (`invoice.html`/`act.html`): платёжное поручение с QR,
  реквизиты сторон, таблица «Товары (работы, услуги)», итоги/НДС, подписи;
  миграция `20270126.120000_0_default_refresh_html_document_template_sizes`
  обновляет метаданные размера. Подробности и таблица старых тегов —
  `docs/document-templates-html.md`.
- PDF-реквизиты сторон: `LegalEntity` (`bank_correspondent_account`,
  `director_name/status/basis`, `logo`, `signature`) и `Counterparty`
  (`director_status`, `director_basis`) — аддитивные nullable-колонки.
- HTML — промежуточный формат для DOCX: колонтитулы DOCX подставляются, но в
  HTML/PDF не попадают (PhpWord Html writer их не вызывает).
- Конвейер рендера: `fillPlaceholders()` (распаковка ZIP → `OfficeXmlPlaceholderReplacer`
  → новый ZIP) → DOCX `Word2007`→HTML, XLSX `PhpSpreadsheet\Writer\Html`; HTML
  шаблон → `HtmlTemplateRenderer`; далее PDF через модуль Pdf (mPDF).
- `OfficeXmlPlaceholderReplacer` — **строковый, не DOM**: группы «абзац/`<si>`/`<is>`»
  склеиваются перед поиском (Word режет `{{document.number}}` на раны), результат
  разносится обратно; кодирование **ровно один раз**
  (`htmlspecialchars(…, ENT_QUOTES | ENT_XML1)`).

### Pdf
- mPDF (чистый PHP, UTF-8/кириллица, без внешних процессов). Встроенные
  HTML-бланки счёта/акта теперь поставляются как HTML-шаблоны DocumentTemplate
  (`builtin://invoice-qr.html`, `builtin://act.html`) и активны по умолчанию;
  `resources/templates/pdf/` по-прежнему нет.
- Исключение — системный бланк партии закупки
  (`Inventory\Infrastructure\Pdf\PurchaseBatchPdfRenderer`): для партии нет
  типа `DocumentTemplate`, а печать должна работать без загрузки DOCX/XLSX.
  HTML собирается в инфраструктуре Inventory и рендерится тем же mPDF.
- `MpdfPdfGenerator` инжектит `DocumentTemplateServiceInterface` +
  `TemplateStorageInterface` + `TemplateRendererInterface` + `PlaceholderValuesBuilder`.
  Каждый метод сначала вызывает `resolveTemplate(documentType, templateId)`,
  затем рендерит HTML из шаблона и конвертирует его в PDF. Для HTML-шаблонов
  передаются `forPDF=true`/`forPRINT=false`; сентинелы таблиц позиций
  заменяются на raw HTML после рендера.
- `PlaceholderValuesBuilder` собирает реквизиты юрлица/контрагента
  (`PartyRequisitesProviderInterface`), НДС, QR-код счёта (`QrCodeGenerator`,
  PNG data URI), расширенную таблицу позиций в стиле эталона
  (№/Товары (работы, услуги)/Кол./Ед./Цена/НДС/Сумма, артикул рядом с
  наименованием). Значения `invoice.items_table` /
  `invoice.items_table_extended` — сентинелы, заменяемые на raw HTML после
  рендера; `invoice.qr_code` — data URI PNG.
- PDF-эндпоинты документов принимают необязательный `?templateId=`; ошибки
  разрешения шаблона контроллеры преобразуют в `422` через
  `PdfTemplateErrorResponder`. PDF партии закупки шаблон не принимает.
- Кириллица в PDF — шрифт `dejavusans` mPDF. В CSS HTML-бланков не
  использовать `@page` (mPDF в WriteHTML даёт warning → 400); размер/поля
  задаются опциями mPDF.

### Attachment
- MIME определяется **по содержимому** (`finfo(FILEINFO_MIME_TYPE)->buffer()`),
  не по расширению и не по заголовку.
- `file_name` (в БД) сантитизируется для заголовка, `storage_path` —
  технический `<entityType>/<Y>/<m>/<random-hex>.<ext>`.
- Каскадное удаление вложений при `DELETE` владельца — через
  `BusinessEvent(*Event::DELETED)` → `AttachmentCleanupListener` (без DI-цикла).
- Soft-delete владельца (`restore`) вложения **не возвращает**.
- `MAX_FILE_SIZE = 10_485_760` (10 МБ) → 413. Белый список MIME.

### PaymentRequest
- Шаги согласования `payment_request_approvals` + `ApprovalRoute`
  (условие: диапазон суммы, projectId, categoryId; шаги `{order, mode: all|any,
  role|userId}`).
- `submit` строит шаги по активному маршруту; без маршрута — авто-согласование.
- `mode: all` — согласие всех согласующих шага, `any` — одного.
- `pay` создаёт расходную операцию (`immediate`) или плановый платёж (`schedule`).
- `BudgetTrafficLight`: green/yellow/red, остаток бюджета на `dueDate`
  **с учётом committed** (согласованные, но не оплаченные заявки);
  без бюджета → `trafficLight: null`. Превью — `GET /payment-requests/traffic-light-preview`.

### Job
- Собственная очередь на Cycle (таблица `jobs`), `yiisoft/queue` отклонён.
- Атомарное резервирование — `SELECT ... FOR UPDATE` в транзакции.
- Повторы экспоненциальные (1, 2, 4, 8 … мин, максимум час) до `maxAttempts`
  (дефолт 3).
- Типы задач: `bank:statement:sync`, `recurring:run`, `notification:process`,
  `pdf:generate`, `currency:import-cbr`, `invoice:overdue-detection`.

- Приёмки товара (`stock_receipts`, `stock_receipt_items`) — черновик/проведён:
  номер (авто из нумерации или ручной уникальный), дата, склад, контрагент,
  комментарий, позиции с товаром/количеством/ценой без НДС/ставкой НДС/серией
  и сроком; итоги и НДС считаются в копейках. Проведение в транзакции
  создаёт `IN` движения (`stock_movements.stock_receipt_id`) с явным
  `unitCost`, обновляет остатки и пишет аудит; повтор идемпотентен,
  проведённый документ не редактируется. Вложения — через общий модуль
  Attachment (`entityType=stock-receipt`). Подробности: `docs/stock-receipts.md`.
### Inventory (закупки)
- Заявка на закупку (`purchase_requests`) — потребность без склада, даты и
  поставщика. Позиции хранят снапшоты товара/единицы/цены/НДС; удаление
  товара обнуляет `product_id`, но не стирает историю. Если клиент не передал
  `estimatedUnitPrice`/`vatRate`, сервис подставляет `costPrice` и `vatRate`
  товара (явно переданные значения приоритетны).
- Согласование — упорядоченные шаги `purchase_request_approvals.step`.
  Политика: один шаг; два шага, если сумма выше
  `purchase.approval_threshold` (дефолт 1 000 000 ₽). Согласующий
  определяется правом `purchase-request/approve`; self-approval запрещён,
  заявка становится `approved` только после последнего шага, отклонение
  текущего шага отменяет оставшиеся. Старые строки читаются как шаг 1.
- Черновик (`new` без принятых решений) автор или admin может изменить
  (`PATCH`) или удалить (`DELETE`); изменение позиций пересчитывает итог и
  пересоздаёт шаги согласования.
- Партия (`purchase_batches`) собирается из согласованных позиций; частичное
  включение учитывается в `procured_quantity` с CHECK
  `procured_quantity <= quantity`. Создание партии, позиций, связей с
  заявками и смена статусов — одна транзакция с `FOR UPDATE` по позициям и
  заявкам.
- Склад и поставщик опциональны; при единственном складе в БД склад
  подставляется автоматически.
- PDF партии — системный HTML-бланк через mPDF (без `DocumentTemplate`):
  номер, даты, закупщик, склад, поставщик (опционально), исходные заявки,
  позиции и итог. `GET /purchase-batches/{id}/pdf` переводит `draft` в
  `pdf_generated` под `FOR UPDATE`; повторная печать статус не меняет.
- Отправка: ручная отметка `POST /purchase-batches/{id}/mark-sent` фиксирует
  `sent_at`/`sent` из `draft|pdf_generated` и пишет аудит
  (`purchase_batch`, действие `purchase-batch.mark-sent`). Явная отправка
  `POST /purchase-batches/{id}/email` формирует PDF и отправляет вложение
  через Symfony Mailer (`MAILER_DSN`), пишет аудит `purchase-batch.email`, но
  не меняет статус на `sent`. При `null://null` письмо принимается локально,
  реальная доставка не выполняется. Автоматической отправки при генерации PDF
  нет; повторная ручная отметка — `409`.

## Агрегация в SQL (исключение из «raw SQL запрещён»)
Отчёты не гидратируют ORM-сущности — репозитории возвращают готовые VO из
SQL-агрегатов (`Cycle DBAL QueryBuilder` / `$database->query()` с
`:named`-плейсхолдерами, без конкатенации значений). VO в
`Domain/ValueObject`. Округление конвертации — по сгруппированной сумме
(±1 копейка на группу vs прежнего per-операционного округления).
Кэш курсов в отчётах **локальный** (`$rateCache = []` передаётся по ссылке),
не в свойстве сервиса — FrankenPHP-воркер живёт между запросами.

## События (BusinessEvent)
- Общий эмиттер — `src/Shared/Event/BusinessEvent.php`.
- Подписки — `config/common/events/*.php` (глоб `common/events/*.php`).
- Модули не зависят друг от друга напрямую — только через события.
  Пример: `ApprovalRequestListener` на `TransactionEvent::CREATED` /
  `InvoiceEvent::CREATED`; `AttachmentCleanupListener` на `*Event::DELETED`;
  `InvoicePaymentListener` на `TransactionEvent::DELETED`;
  `NotificationEventListener` на `budget.threshold`/`invoice.overdue`/
  `scheduled.due`/`contract.expiring`/`balance.low`/`balance.forecast_risk`/
  `anomaly.detected`.
- Слушатели и фоновые задачи учитывают состояние модуля. Атрибут
  `#[RequiresModule('...')]` проверяется при диспетчеризации
  (`ModuleAwareListenerCollectionFactory`), поэтому слушатель выключенного
  модуля не вызывается. `JobHandlerRegistry::isEnabled()` не даёт выполнить
  job выключенного модуля: job завершается со статусом `done` и результатом
  `{"skipped":true,"reason":"module_disabled"}`. Слушатель очистки ORM
  (`config/common/events/cycle.php`) не привязан к модулю и выполняется всегда.

## Банковские реквизиты контрагента

Добавлена таблица `counterparty_requisites` (несколько реквизитов на
контрагента, partial unique index на `is_default = true`, FK на
`counterparties` с `ON DELETE CASCADE`). Миграция
`20270130.120000_0_default_counterparty_requisites` переносит все legacy-поля
банка (включая неполные наборы) в default-реквизиты и добавляет nullable
`counterparty_requisite_id` с FK `ON DELETE SET NULL` в `invoices`,
`documents`, `contracts`. Legacy-колонки контрагента сохранены как
compatibility-зеркало default-реквизита. Банковские импорты (банк, 1С) и
legacy-PATCH синхронизируют default-реквизит без дублей; Moysklad банковские
поля не импортирует и существующие реквизиты/`director_basis` не затирает.
