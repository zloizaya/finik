# Postman коллекции

## Файлы и актуальность

- `Finance-Management-API.postman_collection.json` — коллекция API. Актуализирована **2026-12-07** по живому OpenAPI (`http://localhost:8080/swagger/json-url`): 422 пути / 589 операций.
  - 60 папок верхнего уровня (94 папки с вложенными), 639 запросов, 591 уникальная пара method+path.
  - 137 запросов с test-скриптами (проверки статуса и сохранение id в переменные).
  - 109 переменных коллекции, schema `v2.1.0`.
- `Finance-API-Local.postman_environment.json` — окружение для локальной разработки (76 значений).

Сверка с OpenAPI: **0 отсутствующих операций**. Остались только 2 намеренно «лишних» публичных запроса Swagger (`GET /swagger`, `GET /swagger/json-url`) — они обслуживаются вне OpenAPI и помечены в описаниях.

## Установка

1. Postman → **Import** → выбрать `Finance-Management-API.postman_collection.json`.
2. Postman → **Import** → выбрать `Finance-API-Local.postman_environment.json`.
3. В правом верхнем углу выбрать окружение **Finance API - Local**.

## Использование

### Аутентификация

Все защищённые эндпоинты используют `{{token}}` (Bearer). Перед работой выполните:

1. Папка **Auth** → **Login: получить Bearer-токен**.
2. Токен автоматически сохранится в переменную коллекции `token`.

Email/пароль по умолчанию: `admin@finik.local` / `secret123` (переменные `emailAdmin`/`passwordAdmin`).

Без токена работают только публичные маршруты: `POST /auth/tokens`, health/ready, Swagger, OAuth-callback Imbox, webhook'и Salebot/UIS/CRM/Bot/Bank. Для webhook'ов секрет передаётся в пути (`{{crmWebhookSecret}}`, `{{bankWebhookSecret}}`, `{{botWebhookSecret}}`, `{{uisWebhookSecret}}`, `{{salebotWebhookToken}}`).

В коллекции есть collection-level **pre-request** script: перед каждым запросом он синхронизирует динамические ID/token из collection variables в выбранное environment (если такие ключи там объявлены). Это компенсирует приоритет environment над collection: Create-скрипты пишут в collection variables, а запросы продолжают получать актуальные значения при выбранном окружении `Finance API - Local`.

### Порядок зависимостей и переменные

Запросы, помеченные `{{…Id}}`, используют id, сохранённые test-скриптами Create-запросов. Выполняйте эндпоинты внутри папки в порядке **List → Create → Get/Update → Delete/actions**, иначе переменная уйдёт в запрос пустой.

Базовый демо-цикл:

```
Auth → Login
Wallet → Create wallet                          => {{walletId}}
Category → Create category (expense/income)     => {{categoryId}} / {{incomeCategoryId}}
Counterparty → Create counterparty               => {{counterpartyId}}
Budget → Create budget                           => {{budgetId}}
Project → Create project                         => {{projectId}}
```

Новые модули:

```
Deals:
  Pipelines & Stages → Create pipeline           => {{pipelineId}}
  Pipelines & Stages → Create stage              => {{stageId}}
  Tags → Create tag                             => {{dealTagId}}
  Deals → Create deal                            => {{dealId}}
  Deals → Add deal item                          => {{dealItemId}}
  Deals → Add deal comment                       => {{dealCommentId}}

Contacts:
  Contacts → Create contact                      => {{contactId}}
  Contacts → Add comment                         => {{contactCommentId}}
  Custom Fields → Create contact field            => {{contactCustomFieldId}}
  Counterparty / Custom Fields → Create field     => {{counterpartyCustomFieldId}}

Absence:
  Absence Types → Create absence type             => {{absenceTypeId}}
  Absences → Create absence                       => {{absenceId}}

Accounting:
  Accounts → Create account                       => {{accountingAccountId}}
  Entries → Create manual entry                   => {{accountingEntryId}}

Purchase Requests:
  Inventory → Create product                      => {{productId}}
  Purchase Requests → Create request              => {{purchaseRequestId}}
  Purchase Batches → Create batch                 => {{purchaseBatchId}}

Tasks:
  Tasks → Create task                             => {{taskId}}
  Task Types → Create task type                   => {{taskTypeId}}

Currency:
  Currency Directory → Create currency            => {{currencyCode}}, {{currencyId}}

CRM:
  CRM → amoCRM User Mappings → Put mapping        => {{finikUserId}} (amoUserId задаётся в пути)
  Payroll → Привязать системного пользователя      => {{finikUserId}} (обновляется из ответа)
```

Ключевые группы переменных:

- Сделки: `pipelineId`, `stageId`, `dealTypeId`, `dealTagId`, `dealCustomFieldId`, `dealId`, `dealItemId`, `dealCommentId`.
- Контакты: `contactId`, `contactCommentId`, `contactCustomFieldId`, `counterpartyCustomFieldId`.
- Отсутствия: `absenceTypeId`, `absenceId`, `employeeId` (сотрудник для `employeeId`); `finikUserId` остаётся для user-мэппинга Payroll/CRM.
- Учёт: `accountingAccountId`, `accountingEntryId`, `accountingPeriodId`, `accountingRuleId`.
- Закупки: `purchaseRequestId`, `purchaseBatchId`.
- Задачи: `taskId`, `taskTypeId`.
- Интеграции: `imboxConversationId`, `salebotClientId`, `salebotStageMappingId`, `bizon365WebinarId`, `uisCallId`, `amoUserId`, `crmAutomationRuleId`.
- Справочники: `currencyCode` (ISO 4217, например `USD`), `currencyId`, `settingsKey` (`vat.rate`), `moduleKey`, `auditEntityType`, `auditId`.
- Провайдеры/секреты в путях: `bankProvider=modulbank`, `crmProvider=amocrm`, `crmProviderBitrix24=bitrix24`, `botProvider=telegram`, `botProviderMax=max`, `botProviderUnknown=foobar`, `botWrongSecret=wrong-secret`.
- Прочее: `onecPushTarget=main`, `rbacRoleName=admin`, `rbacRoleAccountant=accountant`.

Секреты в коллекции не хранятся: токены ботов/CRM/банка, `salebotWebhookToken`, `uisWebhookSecret` оставлены пустыми или демонстрационными.

### Idempotency-Key

Для новых POST/PUT/PATCH/DELETE, у которых в `config/common/routes.php` подключён `IdempotencyMiddleware`, автоматически добавлен заголовок `Idempotency-Key: {{idempotencyKey}}`. Это относится к созданию сделок, контактов, отсутствий, проводок, закупок, ролей, валют, webhook-настройкам и т. п.

Существующие намеренные негативные и replay-тесты в папке **Idempotency** («без ключа», «тот же ключ», «слишком короткий») сохранены без изменений.

## Новые модули и особенности

### Absence (отсутствия)

Папка **Absence**:

- `Absences`: список (фильтры `from`, `to`, `employeeId`, `typeId`), календарь, сотрудники для календаря, CRUD. Subject — `employeeId` (алиас `employee_id`), справочник `/absences/employees` отдаёт всех сотрудников, включая без системного пользователя. Пересечение отсутствий возвращает `409`; удаление мягкое.
- `Absence Types`: справочник типов, `active=true`, reorder, CRUD. Мутации типов — admin-only; удаление используемого типа — `409 ABSENCE_TYPE_IN_USE` с `usageCount`.

Сначала создайте тип (`{{absenceTypeId}}`) и сотрудника (`{{employeeId}}`, demo = 1), затем отсутствие. В демо-теле используются декабрьские даты, поэтому список и календарь по умолчанию запрашивают декабрь 2026.

### Привязка сотрудника к пользователю

`Payroll → Привязать системного пользователя` — `PUT /employees/{id}/user`, admin-only:

- тело `{"userId": <int|null>}`; `null` отвязывает пользователя;
- `409`, если сотрудник уволен или пользователь уже привязан к другому сотруднику;
- `404`, если сотрудник/пользователь не найден;
- `userId` передаётся **числом JSON**, без кавычек.

### CRM и amoCRM

- `CRM → amoCRM Connection`: состояние подключения, подключение по долгоживущему токену, OAuth client_id/secret, проверка токена, отключение.
- `CRM → amoCRM User Mappings`: `GET /crm/amocrm/user-mappings`, `PUT/DELETE /crm/amocrm/user-mappings/{amoUserId}`. `finikUserId` — число JSON или `null` (очистка сопоставления). Если сырой архив amoCRM пуст, список `items` пустой.
- `CRM → amoCRM Import`: выгрузка сырого архива (`extract`) и загрузка в сущности Finik (`load`).

### Сделки и канбан

Папка **Deals**:

- Основные CRUD, `bulk` (move_stage, move_pipeline, assign, change_type, add_tags, remove_tags, delete, restore; до 200 id), CSV/XLSX export, CSV import (multipart, `dryRun`), automation preview.
- `Deals/{id}`: комментарии, документы из DOCX-шаблона, DOCX-скачивание, лента, история, позиции (GET/POST/PUT/PATCH/DELETE), платежи, проводки.
- `Pipelines & Stages`, `Types`, `Tags`, `Custom Fields` — отдельные подпапки.

Фильтры списка и канбана:

- `fresh=1` — обновлены за последние 30 дней;
- `mine=1` — ответственный = текущий пользователь;
- `updatedFrom=YYYY-MM-DD` — явная нижняя граница (приоритетнее `fresh`);
- `responsibleId` / `responsibleUserId`;
- `includeDeals=false` — канбан отдаёт только метаданные колонок (`stage`, `totals`, `total`) без массива сделок; сделки догружаются через `GET /deals?stageId=&page=`.
- Для роли с ограничением по ответственному сервер сам подставляет ответственного, даже если передан другой `responsibleId`.

В коллекции есть отдельные варианты запросов «List deals — filters» и «Kanban — metadata only».

### Контакты

Папка **Contacts**: CRUD, мягкое удаление/восстановление, комментарии (CRUD), лента, привязка/отвязка от контрагента, контакты контрагента. Отдельная подпапка **Custom Fields** — определения полей контактов, reorder, архивирование. Поля контрагентов лежат в **Counterparty → Custom Fields**.

### Imbox

Папка **Imbox**:

- **OAuth**: `status` (admin-only, состояние токена без секретов), `start` (302 на amoCRM), `callback` (публичный, защищён `state`; без реального OAuth вернёт `422` — это нормально для примера).
- **Conversations**: список с фильтрами (`provider`, `channel`, `status`, `counterpartyId`, `contactId`, `dealId`, `responsibleUserId`, `isFavorite`, `search`, `dateFrom`, `dateTo`, `sort`, `page`, `perPage`), polling по `since`, последние беседы по сущности, сообщения, участники, статус (`open`, `closed`, `needs_reply`, `no_reply_needed`), избранное, прочитано, привязка/отвязка (`entityType`: `deal`, `contact`, `counterparty`).
- **Sync**: `POST /imbox/sync` с `full` и `since`. `403` — нужна повторная OAuth-авторизация; `422` — amoCRM/OAuth не настроен или тариф без истории чатов.

### Salebot

Папка **Salebot**:

- **Clients**: список (`search`, `unmatched`), история сообщений, отправка сообщения, активность контрагента, синхронизация клиентов (`afterId`, `limit`, `maxPages`).
- **Settings**: получить/изменить настройки, проверить API-ключ, перегенерировать webhook-токен. `apiKey=null` очищает ключ; реальные токены не хранятся.
- **Stage Mappings**: список, назначение этапа Finik (`pipelineId`, `stageId`), удаление.
- **Webhook**: публичный `POST /salebot/webhook/{token}`; неверный токен — `401`.

### Bizon365

Папка **Bizon365**:

- **Reports**: вебинары (`type`, `from`, `to`, page/perPage), зрители вебинара, заказы (`counterpartyId`, `from`, `to`), активность контрагента.
- **Settings**: получить/изменить (`projectId`, `enabled`, `apiToken`; `null` очищает токен), проверить подключение, статус интеграции.
- **Sync**: вебинары, зрители вебинара, заказы (`from`, `to`, `status`, `search`), сопоставление с CRM.

### UIS

Папка **UIS**:

- **Calls**: журнал звонков (`direction=in|out`, `status`, `counterpartyId`, `dealId`, `from`, `to`), инициирование исходящего звонка (`toNumber`, `dealId`, `counterpartyId`).
- **Settings**: `me` (внутренний номер текущего сотрудника), настройки (`apiEndpoint`, `accessToken`, `employeeMap` — карта `{finikUserId: extension}`, `isEnabled`), проверка подключения без звонка.
- **Webhook**: публичный `POST /uis/webhook/{secret}`; неверный секрет — `401`.

### Accounting (управленческий учёт)

Папка **Accounting**:

- **Accounts**: план счетов (`active`), CRUD. `accountType`: `asset`, `liability`, `equity`, `income`, `expense`. Удаление используемого счёта — `409`.
- **Entries**: список (`from`, `to`, `status`, `dealId`, `sourceEntityType`), карточка, создание ручной проводки, проведение (`post`), сторнирование (`reverse`). Дебет должен равняться кредиту; период должен быть открыт.
- **Periods**: список, закрытие (`close`), повторное открытие (`reopen`). Закрытие с черновиками/failed — `409`.
- **Rules**: список правил проводок и обновление (`applyVat`, `vatAccountId`, `vatRateBp`, `isActive`).
- **Trial Balance**: обороты и остатки (`from`, `to`, `currency`).

### Purchase Requests (закупки)

Папка **Purchase Requests**:

- **Purchase Requests**: список (`status`, `mine`, `search`), очередь согласования, создание (позиции `productId`, `quantity`, `unit`, `estimatedUnitPrice`, `vatRate`, `note`), карточка, изменение, удаление, approve/reject/cancel (с комментарием).
- **Purchase Batches**: список (`status`, `warehouseId`, `supplierId`, `buyerId`, `search`), создание (`kind=purchase|rfq`, позиции `purchaseRequestItemId`, `quantity`), карточка, PDF, отправка PDF по e-mail, ручная отметка `mark-sent`.

В демо-теле партии используется `purchaseRequestItemId: 1`; замените его на id позиции согласованной заявки из ответа `GET /purchase-requests/{id}`.

### Audit и Modules

- **Audit**: журнал (`entityType`, `entityId`, `userId`, `action`, `from`, `to`, page/perPage), запись по id, история изменений сущности.
- **Modules**: список модулей и их состояние, включение/выключение (`PATCH /modules/{key}` с `{"enabled": bool}`). Системные модули/зависимости могут вернуть `409`.

## Намеренные негативные и публичные запросы

- **Swagger** → `Swagger UI`, `OpenAPI JSON` — публичные служебные маршруты вне OpenAPI. Оставлены намеренно и помечены.
- **Bots** → «неверный секрет → 401», «неизвестный провайдер → 404»; **CRM** → «неверная подпись → 401»; **Payment Execution** → «битое тело (400)» — намеренные негативные тесты.
- Новые негативные проверки: создание сделки без `pipelineId` (`422`), обновление сделки без полей (`422`), неверный `action` в bulk (`422`), отсутствие типа отсутствия (`422`), неверная дата в списке отсутствий (`422`), обновление настройки без `value` (`422`), проверка amoCRM без токена (`422`).
- **Settings → Purge database** оставлен только как безопасная негативная проверка с неверной фразой `WRONG` (`422`). Не заменяйте её на правильную фразу без реального намерения очистить БД.

## Запуск через Newman

В текущем окружении `newman` не установлен (`npx --no-install newman` не находит пакет), глобально он не устанавливался. Если Newman доступен:

```bash
npx newman run postman/Finance-Management-API.postman_collection.json \
  -e postman/Finance-API-Local.postman_environment.json \
  --folder Auth

# только чтение после логина (пример)
npx newman run postman/Finance-Management-API.postman_collection.json \
  -e postman/Finance-API-Local.postman_environment.json \
  --folder "Absence/Absences"
```

Для smoke-прогона без записи бизнес-данных используйте только `Auth → Login` и GET-запросы (`absences`, `absence-types`, `employees`, `deals/kanban`, `imbox/amocrm/oauth/status`).

## Проверка коллекции

- `jq empty` для обоих JSON — OK.
- Уникальные имена запросов внутри каждой папки, у всех запросов есть `method`/`url`, `url.path` соответствует `url.raw` — OK.
- Все `{{переменные}}` в URL/body/scripts определены в коллекции — OK.
- Сверка OpenAPI ↔ Postman: 589 операций, **0 missing**, 2 stale (публичный Swagger вне OpenAPI).
- Read-only smoke 2026-12-07: login + GET `absences`, `absence-types`, `employees`, `deals/kanban?includeDeals=false`, `deals`, `contacts`, `accounting/accounts`, `purchase-requests`, `salebot/settings`, `bizon365/settings`, `uis/settings`, `imbox/amocrm/oauth/status`, `crm/amocrm/user-mappings`, `audit`, `modules`, `currencies`, `settings` — все `200`.

## Замечание

Тестовые пользователи создаются консольной командой `user:seed` (или `user:create <email> <password> [role]` вручную). Сиды и стандартные категории загружаются командой `db:seed`.
