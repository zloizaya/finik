# План: независимые модули и включение/выключение

> Статус: проектный план. Код ещё не менялся.
>
> Цель: сделать модули максимально независимыми и добавить управляемое
> включение/выключение без установки и удаления. Выключенный модуль полностью
> скрывает свой функционал: навигацию, страницы, API, поля, фильтры, табы,
> настройки и фоновые процессы. Данные при выключении не удаляются.

---

## 1. Что понимаем под «независимостью»

Задачу нужно разделить на два уровня — иначе она превращается в один
неподъёмный рефакторинг.

### 1.1 Runtime-независимость (MVP)

Модуль можно выключить, и система продолжает работать:

- его маршруты недоступны;
- его пункты меню, страницы и табы скрыты;
- его поля и фильтры не показываются в других модулях;
- его фоновые задачи и слушатели событий не выполняются;
- данные модуля остаются в БД;
- включение обратно возвращает функционал без миграций и восстановления.

Этого достаточно для первой поставки.

### 1.2 Compile-time-независимость (архитектурный этап)

Модуль A не импортирует внутренности модуля B:

- `Domain` зависит только от своего модуля и `Shared`;
- `Application` использует контракты/DTO других модулей, а не их entity;
- `Infrastructure` не импортирует чужую `Infrastructure`;
- побочные эффекты идут через `BusinessEvent`;
- ссылки на чужие сущности разрешаются через `ReferenceResolverInterface`;
- архитектурные тесты запрещают прямые импорты.

Это отдельный этап после рабочего включения/выключения.

---

## 2. Текущее состояние

### 2.1 Масштаб

- Backend: **49 модулей** в `src/Module`.
- Frontend: **47 фич** в `frontend/src/finik/features`.
- Маршруты: около **310** именованных маршрутов в `config/common/routes.php`.
- Навигация: `frontend/src/finik/app/nav-config.ts`.
- Настройки: `src/Module/Settings` + вкладки на `frontend/src/finik/pages/settings/settings-page.tsx`.

### 2.2 Фактическая связность

`docs/architecture.md` декларирует независимость модулей через контракты, но
по факту прямые импорты `App\Module\X` плотные:

| Модуль | Количество зависимых модулей |
|---|---:|
| Deal | 17 |
| Report | 17 |
| Job | 16 |
| Counterparty | 14 |
| Transaction | 14 |
| Invoice | 12 |

Примеры:

- `Deal` импортирует Accounting, Audit, Auth, Contact, Contract, Counterparty,
  Currency, DocumentFlow, DocumentTemplate, Export, Import, Invoice,
  LegalEntity, Project, Rbac, Settings, Task.
- `Report` агрегирует данные из Category, Counterparty, Currency,
  DocumentTemplate, FixedAsset, Fund, Invoice, PaymentRequest,
  PaymentSchedule, Payroll, Pdf, Recurring, Settings, Tax, Transaction, Vat,
  Wallet.
- `Counterparty` связан с Attachment, Audit, Auth, Contract, Crm, DaData,
  DocumentTemplate, Invoice, LegalEntity, PaymentRequest, PaymentSchedule,
  Pdf, Project, Transaction, Vat.

Это значит: полная compile-time-независимость — не один PR, а поэтапный
рефакторинг. Runtime-флаги можно сделать раньше.

### 2.3 Жёсткие зависимости в БД

Внешние бизнес-ссылки в основном nullable. Жёсткие `NOT NULL`:

- `contracts.counterparty_id`
- `invoices.counterparty_id`
- `vat_invoices.counterparty_id`

Также есть уникальный индекс:

```text
invoices_index_counterparty_number (counterparty_id, number)
```

Если разрешить счёт без контрагента, нужен partial unique index, иначе
PostgreSQL разрешит несколько `NULL` с одинаковым номером.

Остальные внешние ссылки (`deals.contact_id`, `deals.project_id`,
`transactions.project_id`, `tasks.project_id`, `budgets.project_id` и т.д.)
уже nullable.

### 2.4 Существующие механизмы, которые можно переиспользовать

- **Динамические настройки.** `SettingKey` — закрытый enum, но Bot и CRM уже
  используют `SettingRepositoryInterface` напрямую с ключами вида
  `bot.provider.enabled.{provider}`, `crm.webhook_secret.{provider}`.
  Это подтверждает, что runtime-флаги не обязаны расширять `SettingKey`.
- **События.** `App\Shared\Event\BusinessEvent` + слушатели в
  `config/common/events/*.php`. Удобная точка для отключения побочных
  эффектов выключенного модуля.
- **Middleware.** `config/common/di/router.php`: CSRF → Authentication →
  AccessControl. Между Authentication и AccessControl можно вставить
  ModuleAccess.
- **RBAC.** Имена маршрутов = permissions. `admin:sync` создаёт permissions
  по маршрутам.
- **Frontend grants.** `probeAllSections()` в `shared/lib/rbac.ts` проверяет
  доступ к разделам. Для выключенных модулей пробы нужно пропускать, иначе
  они будут получать 404.
- **Zustand auth-store.** `sessionActive`, `userId`, `grants`, `checking`.
  Сюда добавляется карта модулей.
- **`shipmonk/composer-dependency-analyser`** уже есть в dev-зависимостях —
  можно использовать как основу для архитектурных проверок.

### 2.5 Мёртвые статические флаги

В `config/common/params.php` объявлены:

- `crm.deals.enabled`
- `crm.accounting.enabled`
- `onec.deals.enabled`
- `currency.multi_scale_enabled`

Фактически в `src`, `config` и `frontend` читается только
`currency.multi_scale_enabled`. Остальные три нигде не используются.
Их не нужно смешивать с новыми runtime-флагами модулей.

---

## 3. Целевая модель

### 3.1 Реестр модулей

Новый файл `config/common/modules.php` — единый источник метаданных.

```php
return [
    'counterparty' => [
        'title' => 'Контрагенты',
        'description' => 'Справочник контрагентов и связанные поля.',
        'group' => 'work',
        'core' => false,
        'backendModules' => ['Counterparty'],
        'frontendFeatures' => ['counterparties'],
        'routePrefixes' => ['counterparty'],
        'routeNames' => [],
        'sections' => ['counterparties'],
        'softDeps' => ['legal-entity', 'attachment'],
        'hardDeps' => [],
    ],

    'invoice' => [
        'title' => 'Счета',
        'description' => 'Выставление и оплата счетов.',
        'group' => 'finance',
        'core' => false,
        'backendModules' => ['Invoice'],
        'frontendFeatures' => ['invoices'],
        'routePrefixes' => ['invoice'],
        'routeNames' => [],
        'sections' => ['invoices'],
        'softDeps' => ['counterparty', 'contract', 'project', 'legal-entity'],
        'hardDeps' => ['legal-entity', 'wallet'],
    ],
];
```

Поля:

- `key` — стабильный ключ модуля (латиница, kebab-case);
- `title`, `description` — для UI;
- `group` — группа настроек/навигации;
- `core` — нельзя выключить;
- `backendModules` — каталоги `src/Module/*`;
- `frontendFeatures` — каталоги `frontend/src/finik/features/*`;
- `routePrefixes` / `routeNames` — привязка маршрутов;
- `sections` — `SectionKey` для навигации и RBAC;
- `softDeps` — модули, поля которых скрываются, но работа возможна;
- `hardDeps` — без них модуль включать нельзя.

Файл подключается либо через `config/configuration.php` (ключ `modules`),
либо через `config/common/params.php`. Предпочтительно — отдельный ключ
config-plugin, чтобы не раздувать params.

### 3.2 Состояние модулей

Отдельная таблица, не `settings`:

```sql
CREATE TABLE module_states (
    module_key varchar(64) PRIMARY KEY,
    enabled boolean NOT NULL DEFAULT true,
    updated_at timestamptz NOT NULL DEFAULT now(),
    updated_by bigint NULL
);
```

Почему отдельная таблица:

- это first-class сущность, а не пользовательская настройка;
- не нужно расширять закрытый `SettingKey`;
- не появляется зависимость `Shared` → `Settings`;
- удобно хранить `updated_at`/`updated_by`;
- отсутствие строки трактуется как «включён».

`module:sync` создаёт строки для всех модулей реестра. `admin:sync` вызывает
`module:sync`, чтобы новое окружение сразу имело полный набор.

### 3.3 Backend-компоненты

```text
src/Shared/Module/ModuleStateInterface.php
src/Shared/Module/ModuleRegistryInterface.php
src/Module/Module/Domain/Entity/ModuleState.php
src/Module/Module/Domain/Repository/ModuleStateRepositoryInterface.php
src/Module/Module/Infrastructure/Repository/CycleModuleStateRepository.php
src/Module/Module/Application/Service/ModuleService.php
src/Module/Module/Api/Controller/ModuleController.php
src/Module/Module/Api/Middleware/ModuleAccessMiddleware.php
src/Module/Module/Migration/..._create_module_states.php
```

`ModuleStateInterface`:

```php
interface ModuleStateInterface
{
    public function isEnabled(string $moduleKey): bool;
    public function isRouteAllowed(string $routeName): bool;
    public function getEnabled(): array; // array<string, bool>
}
```

`ModuleAccessMiddleware`:

1. Получает `CurrentRoute::getName()`.
2. Если маршрут всегда разрешён (`module/*`, `auth/*`, `health/*`,
   `swagger/*`, `app/index`) — пропускает.
3. Находит модуль через реестр.
4. Если модуль выключен — возвращает `404` с кодом `module_disabled`.
5. Иначе передаёт управление дальше.

Порядок middleware:

```text
CSRF -> Authentication -> ModuleAccess -> AccessControl
```

`AccessControl` уже требует имя маршрута и возвращает 500 для безымянных
маршрутов — эту логику не дублируем.

### 3.4 API

#### `GET /modules`

Доступен любому аутентифицированному пользователю: frontend должен знать,
какие разделы показывать.

```json
{
  "status": "success",
  "data": [
    {
      "key": "counterparty",
      "title": "Контрагенты",
      "description": "Справочник контрагентов и связанные поля.",
      "group": "work",
      "enabled": true,
      "core": false,
      "softDeps": ["legal-entity", "attachment"],
      "hardDeps": []
    }
  ]
}
```

#### `PATCH /modules/{key}`

Только администратор (`module/update`).

```json
{ "enabled": false }
```

Ошибки:

- `404 module_not_found`;
- `409 core_module` — core-модуль нельзя выключить;
- `409 module_in_use` — выключение нарушает `hardDeps` включённого модуля;
- `422` — невалидное тело.

Каждое изменение пишется в аудит: кто, когда, какой модуль, старое/новое
значение.

#### `/auth/me`

Аддитивно добавляется:

```json
{
  "modules": {
    "counterparty": true,
    "contact": true,
    "invoice": false
  }
}
```

Старые клиенты поле игнорируют. Если поля нет, frontend считает все модули
включёнными — обратная совместимость.

#### `GET /rbac/permissions`

Аддитивно возвращает метаданные модуля для группировки прав. Форма роли
сохраняет скрытые permissions выключенных модулей, иначе редактирование
роли молча удалит права при повторном включении.

### 3.5 Frontend-компоненты

```text
frontend/src/finik/entities/module.ts
frontend/src/finik/features/modules/api/modules-api.ts
frontend/src/finik/features/modules/ui/modules-settings-tab.tsx
frontend/src/finik/features/modules/ui/module-gate.tsx
frontend/src/finik/shared/lib/modules.ts
frontend/src/finik/shared/lib/modules.test.ts
```

Изменения:

- `features/auth/model/auth-store.ts` — `modules`, `setModules`,
  `isModuleEnabled`;
- `features/auth/api/auth-api.ts` — `MeResponse.modules?`;
- `shared/lib/rbac.ts` — не пробовать разделы выключенных модулей;
- `app/nav-config.ts` — `module?: ModuleKey` у пункта, фильтрация
  `visibleNavItems(grants, modules)`;
- `app/app-root.tsx` — `ROUTE_MODULE`, `RequireModule`,
  `ModuleDisabledPage`;
- `app/app-navbar.tsx` — скрывать пункты gear-меню выключенных модулей;
- `pages/settings/settings-page.tsx` — вкладка «Модули»;
- `features/settings/ui/...` — вкладки Bank/Bot/CRM/OneC/DaData/Templates
  скрываются, если их модуль выключен;
- хуки запросов — `enabled: moduleEnabled` для выключенных модулей.

`ModuleGate`:

```tsx
<ModuleGate module="counterparty">
  <CounterpartyField />
</ModuleGate>
```

`useModuleEnabled('counterparty')` возвращает `boolean | undefined`:
`undefined` — состояние ещё загружается, `false` — модуль выключен.

---

## 4. Каталог модулей

### 4.1 Core — нельзя выключать

Список подтверждён пользователем: перечисленные ниже модули нельзя
выключать, так как они обеспечивают работу ядра системы.

| Ключ | Название | Причина |
|---|---|---|
| `auth` | Аутентификация | Вход и сессия |
| `rbac` | Роли и права | Управление доступом |
| `settings` | Настройки | Системные настройки |
| `module` | Модули | Сам менеджер модулей |
| `audit` | Аудит | История и безопасность |
| `notification` | Уведомления | Доставка событий |
| `job` | Фоновые задачи | Очередь |
| `health` | Health | Мониторинг |
| `idempotency` | Идемпотентность | Защита операций |
| `pdf` | PDF | Генерация документов |
| `attachment` | Вложения | Общая инфраструктура файлов |
| `document-template` | Шаблоны документов | Общая инфраструктура |
| `legal-entity` | Юрлица | Скоуп компании |
| `currency` | Валюты | Деньги и курсы |
| `wallet` | Кошельки | Балансы |
| `transaction` | Операции | Финансовый учёт |

### 4.2 Optional — можно выключать

| Ключ | Название | Группа |
|---|---|---|
| `counterparty` | Контрагенты | work |
| `contact` | Контакты | work |
| `deal` | Сделки | work |
| `contract` | Договоры | documents |
| `crm` | CRM | work |
| `project` | Проекты | work |
| `task` | Задачи | work |
| `document` | Документы | documents |
| `invoice` | Счета | finance |
| `payment-request` | Заявки на оплату | approvals |
| `payment-schedule` | Платёжный календарь | planning |
| `payment-execution` | Исполнение платежей | finance |
| `approval` | Согласование | approvals |
| `bank` | Банк | finance |
| `recurring` | Регулярные операции | finance |
| `accounting` | Бухгалтерия | finance |
| `tax` | Налоги | finance |
| `vat` | НДС | finance |
| `fixed-asset` | Основные средства | finance |
| `payroll` | Зарплата | staff |
| `inventory` | Склад | warehouse |
| `budget` | Бюджеты | planning |
| `fund` | Фонды | planning |
| `category` | Категории | finance |
| `article` | Статьи | finance |
| `transaction-template` | Шаблоны операций | finance |
| `department` | Подразделения | staff |
| `report` | Отчёты | analytics |
| `import` | Импорт | analytics |
| `export` | Экспорт | analytics |
| `bot` | Бот | system |
| `dadata` | DaData | company |
| `onec` | 1С | company |
| `categorization` | Категоризация | finance |
| `assistant` | Ассистент | work |
| `owner-dashboard` | Дашборд владельца | analytics |
| `customer-analytics` | Аналитика клиентов | analytics |

---

## 5. Что скрывается при выключении

Полная матрица будет зафиксирована в `docs/modules.md` на Phase 0.
Ниже — ключевые точки.

### 5.1 Контрагенты

- Пункт меню «Контрагенты».
- Страница контрагентов и карточка.
- Поле «Контрагент» в сделке, счёте, договоре, операции, заявке на оплату,
  задаче, VAT-счёте.
- Фильтры и колонки «Контрагент» в списках и отчётах.
- Таб «Контрагенты» в карточках контакта/проекта.
- Импорт/сопоставление банковских операций.
- Настройки DaData (обогащение контрагентов).
- Ссылки в истории аудита остаются текстом, но не кликабельны.

При выключенном модуле «Контрагенты» счёт, договор и VAT-счёт могут быть
оформлены на контакт. Если модуль «Контакты» тоже выключен, создание новых
счетов/договоров/VAT блокируется; nullable-поля остаются только для чтения
ранее сохранённых данных.

### 5.2 Контакты

- Пункт меню «Контакты».
- Поле «Контакт» в сделке.
- Таб «Контакты» у контрагента.
- CRM-поля и уведомления, где используется контакт.
- При выключенных «Контрагентах» контакт становится получателем счёта,
  договора и VAT-счёта.

### 5.3 Проекты

- Пункт меню «Проекты».
- Поле «Проект» в сделке, счёте, договоре, операции, задаче, бюджете,
  заявке на оплату.
- Табы «План-факт», «Бюджеты», «Заявки», «Команда» в карточке проекта.
- Отчёты по проектам.

### 5.4 Сделки

- Пункт меню «Сделки».
- Таб «Сделки» в контакте/контрагенте.
- Виджеты дашборда.
- CRM-сделки.
- Слушатели Accounting/Approval по сделкам.

### 5.5 Счета

- Пункт меню «Счета».
- Таб «Счета» в сделке/контрагенте.
- Поля «Счёт» в платёжном календаре и заявках.
- Отчёты по дебиторке.
- Кнопки «Принять оплату»/«Отправить ссылку».
- При выключенных «Контрагентах» счёт оформляется на контакт. Если
  «Контакты» тоже выключены, создание счёта блокируется.

### 5.6 Документы

- Пункт меню «Документы».
- Таб «Документы» в сделке/контрагенте/задаче.
- Поля «Документ» в согласованиях.
- Шаблоны документов остаются core, но генерация документов скрыта.

### 5.7 Задачи

- Пункт меню «Задачи».
- Таб «Задачи» в сделке/проекте.
- Виджеты дашборда.
- Уведомления о задачах.

### 5.8 Бюджеты и фонды

- Пункт меню «Бюджеты»/«Фонды».
- Таб «Бюджеты» в проекте.
- Поле «Бюджет» в заявке на оплату.
- Отчёты план-факт.

### 5.9 Банк и платежи

- Настройки «Банк».
- Импорт банковских выписок.
- Исполнение платежей.
- Платёжный календарь.
- Заявки на оплату и согласование.

### 5.10 Отчёты и дашборды

- Пункт меню «Отчёты».
- Секции отчётов, у которых `requires` содержит выключенный модуль.
- Виджеты дашборда.
- «Дашборд владельца» и «Аналитика клиентов» — отдельные модули.

### 5.11 Настройки

- Вкладки Bank/Bot/CRM/OneC/DaData скрываются.
- Вкладка «Модули» остаётся.
- Вкладка «Системные» остаётся.

### 5.12 RBAC

- Права выключенного модуля не показываются в форме роли.
- При сохранении роли скрытые права не удаляются.
- При включении модуля права возвращаются.

---

## 6. Изменения данных

### 6.1 Nullable-ссылки на получателя

Для счетов, договоров и VAT-счетов действует правило: получатель — контрагент
или контакт, хотя бы один из них обязателен. Если выбраны оба, контрагент
считается основным получателем/плательщиком, контакт — контактным лицом.

Миграции:

- `invoices.counterparty_id` → nullable, добавлен `contact_id` — **уже
  реализовано** в коммите `e096d89`;
- `contracts.counterparty_id` → nullable, добавить `contact_id`;
- `vat_invoices.counterparty_id` → nullable, добавить `contact_id`.

FK:

- было `ON DELETE CASCADE`;
- стало `ON DELETE SET NULL` для контрагента и контакта.

CHECK на каждой таблице:

```sql
CHECK (counterparty_id IS NOT NULL OR contact_id IS NOT NULL)
```

Nullable-поля нужны для чтения ранее сохранённых данных и для сценария, когда
модуль «Контрагенты» выключен, а счёт/договор/VAT оформляется на контакт.
Если выключены и «Контрагенты», и «Контакты», создание новых счетов,
договоров и VAT-счетов блокируется.

### 6.2 Уникальность номеров

Существующие уникальные индексы привязаны к контрагенту:

```text
invoices_index_counterparty_number (counterparty_id, number)
```

При `counterparty_id = NULL` нужен partial unique index по контакту:

```sql
CREATE UNIQUE INDEX invoices_index_contact_number
    ON invoices (contact_id, number)
    WHERE counterparty_id IS NULL;
```

Для договоров и VAT-счетов проверить аналогичные индексы и добавить
partial unique по `contact_id`, если номер уникален в рамках получателя.
Scope (глобально / в рамках юрлица) фиксируем по фактической схеме:
`invoices` уже использует `(contact_id, number) WHERE counterparty_id IS NULL`.

### 6.3 Валидация

- Для счёта, договора и VAT-счёта всегда требуется хотя бы один получатель:
  `counterpartyId` или `contactId`.
- Если выбраны оба — контрагент считается основным получателем/плательщиком,
  контакт — контактным лицом.
- Если модуль «Контрагенты» выключен, обязателен контакт.
- Если модуль «Контакты» выключен, обязателен контрагент.
- Если выключены оба модуля, создание новых счетов/договоров/VAT блокируется:
  nullable-поля остаются только для чтения ранее сохранённых данных.
- Контроллеры получают `ModuleStateInterface` и выбирают правило. Для счёта
  правило уже реализовано в `e096d89`; договоры и VAT-счета — в Phase 3.
- Presenters и frontend-типы становятся null-safe.

### 6.4 Отчёты

- Запросы с контрагентом переводятся на `LEFT JOIN`.
- VO и агрегаты допускают `null`.
- Секции отчётов скрываются по `requires`.

---

## 7. Фазы

### Phase 0 — инвентаризация и решения (1–2 дня)

- Скрипт по `use App\Module\...` строит матрицу зависимостей.
- Инвентаризация frontend: nav, routes, tabs, filters, forms, dashboard,
  reports, settings.
- Зафиксировать core-список.
- Зафиксировать правила nullable/FK.
- Артефакты: `docs/modules.md`, `docs/modules-dependency.md`.

### Phase 1 — реестр, состояние, API, настройки (4–6 дней)

Backend:

- `config/common/modules.php`;
- `module_states` + entity + repository + migration;
- `ModuleService`, `ModuleController`;
- `ModuleAccessMiddleware`;
- routes `GET /modules` (`module/index`), `PATCH /modules/{key}`
  (`module/update`);
- DI;
- `/auth/me` + `modules`;
- `RbacService`: service-permission `module/update`;
- `admin:sync` → `module:sync`;
- console: `module:list`, `module:enable`, `module:disable`, `module:sync`;
- аудит изменений.

Frontend:

- `entities/module.ts`;
- `features/modules/api`;
- `modules-settings-tab`;
- `auth-store.modules`;
- `shared/lib/modules.ts`;
- фильтрация `nav-config`;
- `RequireModule` в `app-root`;
- вкладка «Модули» в настройках;
- RBAC-форма: группировка по модулям + сохранение скрытых прав.

Тесты: Unit, API, frontend.

### Phase 2 — скрытие функционала (1–2 недели)

- `ModuleGate` и `useModuleEnabled`.
- Табы карточек.
- Поля, фильтры, колонки.
- Вкладки настроек.
- Виджеты дашборда.
- Реестр отчётов с `requires`.
- RBAC-группы.
- Audit/history остаётся, но ссылки в выключенные модули неактивны.
- Приоритет: counterparty, contact, project, contract, invoice, document,
  task, budget/fund, bank/payment-*, report.

### Phase 3 — nullable-ссылки и валидация (1–2 недели)

- Invoice: nullable `counterparty_id` + `contact_id`, CHECK «хотя бы один
  получатель» — уже реализовано в `e096d89`.
- Contract/VAT: добавить `contact_id`, сделать `counterparty_id` nullable,
  FK `ON DELETE SET NULL`, CHECK «хотя бы один получатель».
- Partial unique indexes для номеров Contract/VAT (по аналогии с Invoice).
- Entity/типы `?int`, `contactId`.
- Контроллеры: всегда требуют хотя бы одного получателя; при выключенных
  «Контрагентах» — контакт; при выключенных «Контактах» — контрагент;
  при обоих выключенных — 422 и блокировка создания.
- Presenters null-safe, frontend-формы и типы, отчёты `LEFT JOIN`.
- Тесты: счёт/договор/VAT с контрагентом, только с контактом, без обоих (422),
  при выключенных модулях.

### Phase 4 — compile-time-независимость (3–5 недель)

- `Domain` — только свой модуль + `Shared`.
- `Application` — контракты/DTO других модулей.
- `Infrastructure` — без чужих `Infrastructure`.
- Побочные эффекты — через `BusinessEvent`.
- `ReferenceResolverInterface`.
- `ModuleAwareListener` или `#[RequiresModule]`.
- Job: mapping handler → module, пропуск выключенных.
- Architecture test (`tools/architecture-check.php` или PHPStan-правило).
- `module:doctor`.
- Приоритет: Deal, Report, Counterparty, Job, Invoice.

### Phase 5 — стабилизация и документация (3–5 дней)

- Полный прогон тестов.
- E2E: выключить counterparty → nav/поля скрыты, счёт с контактом без
  контрагента, данные сохранились, включить обратно.
- E2E: выключить counterparty и contact → создание счёта/договора/VAT
  блокируется, ранее сохранённые записи читаются.
- `admin:sync`, `migrate:up`, `cycle:schema`.
- Docs: `docs/modules.md`, `architecture.md`, `API.md`, `CHANGELOG.md`,
  `gotchas.md`.

---

## 8. Тестирование

### Backend Unit

- `ModuleRegistryTest`: уникальные ключи, route mapping, core-флаги,
  отсутствие циклов в `hardDeps`.
- `ModuleServiceTest`: default enabled, toggle, запрет core, запрет
  `hardDeps`, аудит.

### Backend API

- `ModuleCest`:
  - `GET /modules` — пользователь и админ;
  - `PATCH /modules/{key}` — только `module/update`;
  - core → `409`;
  - `hardDeps` → `409`;
  - выключенный маршрут → `404 module_disabled`;
  - включение обратно → маршрут работает;
  - данные не удалены.

### Frontend

- `modules.test.ts`: фильтрация nav, route → module.
- `module-gate.test.tsx`: скрытие/показ.
- `modules-settings-tab.test.tsx`: toggle, confirm, core lock.
- `RequireModule`: редирект при выключенном модуле.
- `probeAllSections`: пропуск выключенных разделов.

### E2E

1. Включить все модули — baseline.
2. Выключить «Контрагенты».
3. Проверить: пункт меню исчез, прямоя ссылка редиректит, поле
   «Контрагент» в сделке/счёте скрыто, API `/counterparties` → 404.
4. Создать счёт без контрагента.
5. Включить обратно — поле вернулось, данные на месте.
6. Повторить для contact/project/invoice.

### Регрессия

При всех включённых модулях поведение не меняется; существующие тесты
проходят без правок.

---

## 9. Критерии готовности

- Все модули по умолчанию включены; текущее поведение не меняется.
- Администратор включает/выключает optional-модули; core заблокированы.
- Выключенный модуль:
  - нет пункта меню;
  - прямой маршрут редиректит/404;
  - API возвращает `404 module_disabled`;
  - фоновые задачи и слушатели не выполняются;
  - поля/табы/фильтры скрыты;
  - запросы к его API не отправляются.
- Данные сохраняются при выключении и возвращаются при включении.
- Включённые модули работают при выключенных optional-зависимостях:
  сделка без контрагента, счёт с контактом без контрагента, проект без
  бюджета.
- При выключенных «Контрагентах» и «Контактах» создание новых
  счетов/договоров/VAT блокируется; nullable-поля используются только для
  чтения ранее сохранённых данных.
- RBAC-права выключенных модулей скрыты, но не удалены.
- Проходят:
  - `make codecept -- run Unit`;
  - targeted API-тесты;
  - `make psalm`, `make phpstan`;
  - `bun run typecheck`, `bun run lint`, `bun run build`;
  - Vitest, Playwright.
- Обновлены `docs/modules.md`, `docs/architecture.md`, `API.md`,
  `CHANGELOG.md`.

---

## 10. Риски и решения

| Риск | Решение |
|---|---|
| Полная compile-time-независимость — большой рефакторинг | Разделить на Phase 4, сначала runtime-флаги |
| `NOT NULL` counterparty в счетах/договорах/VAT | Nullable counterparty + additive `contactId` + CHECK «хотя бы один получатель»; partial unique по `contact_id` |
| Выключены и «Контрагенты», и «Контакты» | Создание счетов/договоров/VAT блокируется 422; nullable-поля только для чтения legacy-данных |
| `ON DELETE CASCADE` удалит счёт при удалении контрагента | `ON DELETE SET NULL` |
| Отчёты падают на `NULL` | `LEFT JOIN`, null-safe VO, скрытие секций |
| Прямые вызовы сервисов выключенного модуля | Phase 4: контракты/события/ReferenceResolver |
| FrankenPHP worker кэширует состояние в свойствах | Читать module state per-request, не хранить в сервисе |
| RBAC-форма удаляет скрытые права | Сохранять permissions выключенных модулей при submit |
| URL содержит таб/фильтр выключенного модуля | Fallback на первый доступный таб |
| Статические `crm.*`/`onec.*` флаги | Не использовать; runtime-флаги только в `module_states` |
| Долгая загрузка `/auth/me` | `modules` в том же ответе, без отдельного блокирующего запроса |

---

## 11. Решения по открытым вопросам

1. **Core-список.** Подтверждён: модули из раздела 4.1 нельзя выключать.
2. **Счета/договоры/VAT без контрагента.** Всегда нужен хотя бы один
   получатель: контрагент или контакт. Если «Контрагенты» выключены —
   обязателен контакт; если «Контакты» выключены — обязателен контрагент.
   Если выключены оба модуля — создание новых счетов/договоров/VAT
   блокируется. Nullable-поля нужны только для чтения ранее сохранённых
   данных. В счетах это уже реализовано в `e096d89`; договоры и VAT — в Phase 3.
3. **Ответ API для выключенного модуля.** `404 module_disabled`.
4. **Состояние модулей.** Глобальное для компании.
5. **Первый PR.** Только Phase 0–1: реестр, `module_states`, middleware,
   API, настройки, навигация. Phase 2 и последующие — отдельными PR.

---

## 12. Порядок внедрения

Первый PR — только Phase 0–1:

1. Phase 0 — матрица и решения.
2. Phase 1 — реестр, `module_states`, middleware, API, настройки, навигация,
   RBAC-группировка, тесты.

Phase 2 и последующие — отдельными PR. Пилотный модуль — «Контрагенты»:
скрыть меню, поля, фильтры, добавить contact-fallback и nullable-миграции.
После пилота — остальные модули небольшими PR, по одному-два модуля,
с тестами и обновлением `docs/modules.md`.
