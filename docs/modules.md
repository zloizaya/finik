# Модули: реестр и runtime-переключатели

Реестр модулей — `config/common/modules.php`. Он собирается из двух частей:

- `config/modules/core.php` — ядро и модули, которые пока живут в основном репозитории; файл редактируется вручную;
- `config/modules/generated.php` — модули установленных пакетов; генерируется командой `bin/finik-modules generate` и вручную не редактируется.

Каждый модуль описан массивом:

```php
'counterparty' => [
    'key' => 'counterparty',
    'title' => 'Контрагенты',
    'description' => '...',
    'group' => 'Продажи',
    'core' => false,
    'backendModules' => ['Counterparty'],
    'frontendFeatures' => ['counterparties'],
    'routePrefixes' => ['counterparty'],
    'routeNames' => [],
    'sections' => ['nav', 'pages'],
    'softDeps' => [],
    'hardDeps' => [],
],
```

- `core: true` — модуль нельзя отключить. Ядро: auth, rbac, settings, module, audit, notification, job, health, idempotency, pdf, attachment, document-template, legal-entity, currency, wallet, transaction, user.
- `routePrefixes` — первый сегмент имени маршрута (`counterparty/index` → `counterparty`). Совпадения между модулями запрещены; для неоднозначных префиксов используется самый длинный.
- `routeNames` — точные имена маршрутов, если префикса недостаточно.
- `hardDeps` — модуль нельзя отключить, пока зависимый модуль включён. `softDeps` — только информационная связь.
- Неизвестные маршруты считаются разрешёнными: middleware не ломает существующие эндпоинты.

## Build-time пакеты

Модуль можно поставлять отдельным Composer-пакетом. Сейчас вынесены пять
модульных пакетов:

- `modules/backend/crm` (`finik/module-crm`) — CRM: события и коммуникации с
  клиентами;
- `modules/backend/wazzup` (`finik/module-wazzup`) — интеграция Wazzup24
  (входящие/исходящие сообщения Wazzup в Imbox, каналы, webhook);
- `modules/backend/imbox` (`finik/module-imbox`) — единая лента диалогов из
  внешних каналов;
- `modules/backend/uis` (`finik/module-uis`) — виртуальная АТС;
- `modules/backend/bizon365` (`finik/module-bizon365`) — вебинары, зрители и
  заказы Bizon365;
- `modules/backend/salebot` (`finik/module-salebot`) — интеграция с чат-ботом
  Salebot.

Отдельно вынесены provider-пакеты, которые не являются самостоятельными
модулями:

- `modules/backend/crm-amocrm` (`finik/module-crm-amocrm`) — подключение,
  импорт и маппинг пользователей amoCRM;
- `modules/backend/crm-bitrix24` (`finik/module-crm-bitrix24`) — webhook-драйвер
  Битрикс24.

Исходники лежат в `modules/backend/<key>/src`, миграции — в
`modules/backend/<key>/migrations`, конфигурация — в
`modules/backend/<key>/config`. Namespace `App\Module\<Module>` сохранён,
поэтому импорты в остальном коде не меняются.

Frontend-часть модуля может поставляться отдельным Bun-workspace-пакетом в
`frontend/packages/<name>`. Пакет подключается в `frontend/package.json`
(`workspaces: ["packages/*"]`, зависимость `workspace:*`), а Next собирает его
TypeScript/TSX-исходники через `transpilePackages`. Импорты общих частей ядра
из пакета идут через алиас `@/finik/...`; копировать `shared`/`entities` в
пакет не нужно. Сейчас вынесены шесть frontend-пакетов:

- `@finik/feature-uis` (`packages/feature-uis`) — настройки UIS, журнал
  звонков и click-to-call;
- `@finik/feature-crm` (`packages/feature-crm`) — настройки CRM, справочники
  и вкладка «Сделки из CRM» карточки контрагента;
- `@finik/feature-crm-automation` (`packages/feature-crm-automation`) — список
  правил автоматизации, конструктор правила, журнал срабатываний и dry-run;
- `@finik/feature-bizon365` (`packages/feature-bizon365`) — настройки
  Bizon365, вкладка контрагента и страница вебинаров;
- `@finik/feature-wazzup` (`packages/feature-wazzup`) — настройки интеграции
  Wazzup24, статус webhook и синхронизация каналов;
- `@finik/feature-imbox` (`packages/feature-imbox`) — лента диалогов Imbox и
  блок последних диалогов в карточках;
- `@finik/feature-salebot` (`packages/feature-salebot`) — настройки Salebot,
  вкладка контрагента и страница клиентов.

Установленные Composer-манифесты `crm`, `imbox`, `uis`, `bizon365` и `salebot`
объявляют `frontendPath`. Для core-модуля `crm-automation`
`frontendPackage`/`frontendPath` заданы прямо в `config/modules/core.php`:
он попадает в `module-exports.generated.ts`, но не в манифесты пакетов,
`modules.generated.ts` и `modules.lock.json`. `entities/crm.ts`,
`entities/crm-automation.ts`, `entities/bizon365.ts`, `entities/imbox.ts` и
`entities/salebot.ts` остаются в ядре как общие контракты типов и мапперов.

Ядро не импортирует frontend-пакеты напрямую. Страницы используют
`ModuleSlot` (`frontend/src/finik/app/module-slot.tsx`), который ищет именованный
экспорт в сгенерированном реестре `MODULE_EXPORTS`. В реестр попадают модули
с непустым `frontendPath`, для которых установлен `frontend/package.json`; если
пакет не установлен или поле не задано, его импорт в реестр не попадает (а при
отсутствии таких пакетов реестр пуст), и слот рендерит `null`/`fallback`. Это
build-time packaging без Module Federation и без runtime-загрузки чанков.

Пакет объявляет манифест и config-plugin в `composer.json`:

```json
{
  "name": "finik/module-uis",
  "type": "library",
  "version": "0.1.0",
  "autoload": {
    "psr-4": {
      "App\\Module\\Uis\\": "src/"
    },
    "classmap": ["migrations/"]
  },
  "extra": {
    "config-plugin-options": {
      "source-directory": "config"
    },
    "config-plugin": {
      "di": "di.php",
      "routes": "routes.php",
      "events": "events.php"
    },
    "finik-module": {
      "key": "uis",
      "title": "UIS",
      "description": "Виртуальная АТС: журнал звонков и click-to-call.",
      "group": "Продажи",
      "core": false,
      "backendModule": "Uis",
      "frontendPackage": "@finik/feature-uis",
      "frontendPath": "packages/feature-uis",
      "frontendFeatures": ["uis"],
      "routePrefixes": ["uis"],
      "sections": ["nav", "pages", "settings"],
      "softDeps": ["counterparty", "contact", "deal", "crm-automation"],
      "migrations": "migrations"
    }
  }
}
```

`extra.config-plugin` добавляет файлы пакета в корневые группы `di`,
`routes` и `events`; после изменения состава пакетов нужен
`composer yii-config-rebuild`. Миграции пакета подключаются через Composer
`classmap` (namespace `App\Module\Uis\Migration`), потому что имена файлов
содержат timestamp и не совпадают с именем класса.

Пакет подключён path-репозиторием Composer с `symlink: true`; локальные
правки сразу видны приложению, а `vendor/finik/module-<key>` — симлинк на
`modules/backend/<key>`. Один и тот же `composer.json` находится по двум путям,
поэтому загрузчик манифестов дедуплицирует файлы по `realpath`.

Пакеты Salebot, CRM и Imbox также объявляют `commands` в манифесте:
`salebot:sync-clients`, `crm:webhook:generate`, `crm:event:replay` и
`imbox:import-chats` попадают в `config/console/commands.generated.php` и
регистрируются без правки `config/console/commands.core.php`. Команды
`crm:amocrm:*` объявлены в `modules/backend/crm-amocrm/config/params-console.php`
и подключаются через `extra.config-plugin` группы `params-console`.

Provider-пакеты `crm-amocrm` и `crm-bitrix24` не объявляют
`extra.finik-module`: `crm-amocrm` добавляет `config/di.php`, маршруты и
`params-console`, а `crm-bitrix24` — только `config/di.php` через
`extra.config-plugin`. Поэтому они не попадают в реестр
модулей, `modules.lock.json` и сгенерированные артефакты, а
`CrmProviderRegistry` собирает `AmoCrmProvider` и `Bitrix24Provider` через
`TagReference::to('crm-provider')`. Namespace `App\Module\Crm` у
`crm-amocrm` сохранён, поэтому PSR-4 префикс `App\Module\Crm\` собирается из
двух пакетов; дубликатов классов нет.

Поддерживаемые поля: `key`, `title`, `description`, `group`, `core`,
`backendModule`, `frontendPackage`, `frontendPath`, `frontendFeatures`,
`routePrefixes`, `routeNames`, `sections`, `softDeps`, `hardDeps`, `slots`,
`commands`, `migrations`, `backendPath`. `frontendPath` — путь к
Bun-workspace-пакету относительно `frontend/` (например,
`packages/feature-uis`, `packages/feature-crm`,
`packages/feature-crm-automation`, `packages/feature-bizon365`,
`packages/feature-imbox` или `packages/feature-salebot`); без него пакет не
попадает в импорты `module-exports.generated.ts`. Для core-модулей те же поля
задаются в `config/modules/core.php`; отсутствующий по пути `package.json`
означает, что пакет не установлен, и его импорт в реестр не попадает.
Манифесты ищутся в `modules/backend/*/composer.json` (локальная разработка) и
`vendor/finik/*/composer.json` (установленный пакет). Генератор отклоняет
повторяющиеся ключи модулей, префиксы маршрутов и имена консольных команд,
которые уже заняты ядром или другим пакетом.

Генератор собирает build-time артефакты:

```bash
php bin/finik-modules generate
php bin/finik-modules check
php bin/finik-modules plan
php bin/finik-modules status
php bin/finik-modules status --json
php bin/finik-modules doctor
php bin/finik-modules doctor --json
```

`doctor` — read-only проверка подключения пакетов: наличие Composer
path-репозитория и `require`, frontend workspace-зависимости, совпадение имени
frontend-пакета и актуальность сгенерированных артефактов. Завершается с кодом
1, если найдены расхождения; `--json` выдаёт структурированный результат.

`status` — read-only: показывает найденные пакеты с манифестом
`extra.finik-module` (ключ, Composer-пакет, версию, ревизию, число команд,
каталог миграций) и проверяет актуальность сгенерированных артефактов.
`--json` выводит тот же отчёт машинно-читаемо. При расхождении артефактов
команда завершается с кодом 1. `plan` показывает только манифесты, без
проверки файлов.

Установка и удаление пакетов выполняются оркестратором:

```bash
php bin/finik-modules install <ключ|composer-пакет> [флаги]
php bin/finik-modules remove  <ключ|composer-пакет> [флаги]
```

`install` добавляет path-репозиторий и `require` в корневой `composer.json`,
frontend-зависимость `workspace:*` в `frontend/package.json`, обновляет
`composer.lock`/`bun.lock`, перегенерирует build-time артефакты и при
необходимости собирает образы. `remove` выполняет обратные изменения и по
умолчанию удаляет исходники пакета (`modules/backend/<key>` и
`frontend/<frontendPath>`); `--keep-sources` оставляет их на диске. Если
исходники были удалены обычным `remove`, `install` восстановит их из `git HEAD`
(каталог пакета и frontend-пакет), поэтому исходники должны быть закоммичены.
Данные в БД не удаляются ни в одном режиме.

| Флаг | Назначение |
|---|---|
| `--dry-run` | показать шаги без изменения файлов и запуска команд |
| `--build` | собрать backend- и frontend-образы после изменений |
| `--deploy` | доставить образы на хост и перезапустить compose-сервисы |
| `--keep-sources` | при `remove` не удалять исходники пакета |
| `--tag=TAG` | тег образов; позволяет деплоить заранее собранные образы без `--build` |
| `--host=HOST` | хост деплоя |
| `--ssh-key=PATH` | приватный SSH-ключ (без passphrase) |
| `--ssh-user=USER` | SSH-пользователь, по умолчанию `root` |
| `--remote-dir=DIR` | каталог compose-файла на хосте |
| `--compose=FILE` | имя compose-файла, по умолчанию `docker-compose.prod.yaml` |
| `--app-image=NAME` | имя backend-образа, по умолчанию `finik-app` |
| `--frontend-image=NAME` | имя frontend-образа, по умолчанию `finik-frontend` |
| `--health-url=URL` | URL проверки после деплоя, по умолчанию `http://127.0.0.1:8080/health` |
| `--json` | машинно-читаемый план для `--dry-run` |

Перед изменениями оркестратор проверяет, что пакет не относится к ядру и что
frontend-пакет существует и совпадает по имени. `composer.json`,
`composer.lock`, `frontend/package.json` и `frontend/bun.lock` резервируются и
восстанавливаются при ошибке. Деплой использует `docker save`/`scp`/
`docker load`, генерирует override с `pull_policy: never` для сервисов
`app`, `frontend` и `migrate`, применяет миграции и проверяет health URL.
Удаление исходников происходит до необязательной сборки: при сбое сборки
исходники можно восстановить из git.

| Артефакт | Назначение |
|---|---|
| `config/modules/generated.php` | модули пакетов для реестра |
| `config/migrations.generated.php` | относительные каталоги миграций пакетов |
| `config/console/commands.generated.php` | команды пакетов |
| `frontend/src/finik/modules.generated.ts` | установленные frontend-пакеты, пути, слоты и префиксы |
| `frontend/src/finik/app/module-exports.generated.ts` | импорты frontend-пакетов с `frontendPath` (включая core-модули) и карта `MODULE_EXPORTS` |
| `frontend/transpile-packages.generated.json` | список `transpilePackages` для Next.js |
| `modules.lock.json` | зафиксированные версии, ref и хеши манифестов |

`config/common/params.php` добавляет каталоги из
`config/migrations.generated.php` к путям миграций Cycle. Генератор
детерминирован: `check` сравнивает результат с файлами на диске и завершается
с ошибкой при расхождении. Workflow `modules-ci` запускает `check` до сборки
образов, проверяет backend и frontend, а также прогоняет наборы модулей
`core`, `core+uis` и `core+all` (отсутствующие пакеты пропускаются).

Таблица `module_installations` хранит сведения об установленных пакетах:
`module_key`, `package_name`, `version`, `ref`, `enabled`, `manifest_hash`,
`installed_at`, `last_deployed_at`, `updated_at`. Она дополняет
`module_states`, но не заменяет её: `module_states` по-прежнему управляет
runtime-доступностью.

Важно: `module:enable`/`module:disable` не устанавливают и не удаляют код.
Пакет попадает в образ на этапе сборки, а удаляется из образа пересборкой без
пакета. База данных и таблицы при выключении сохраняются.

## Состояние

Таблица `module_states`:

| Колонка | Тип | Смысл |
|---|---|---|
| `module_key` | `varchar(64) PK` | ключ модуля |
| `enabled` | `boolean NOT NULL DEFAULT true` | состояние |
| `updated_at` | `timestamp(0) NOT NULL DEFAULT now()` | время изменения |
| `updated_by` | `bigint NULL` | пользователь, изменивший состояние |

Отсутствие строки означает «включён». `module:sync` создаёт строки для всех модулей реестра; `admin:sync` вызывает его вместе с RBAC-синхронизацией.

## API

- `GET /modules` (`module/index`) — доступно любому аутентифицированному пользователю.
- `PATCH /modules/{key}` (`module/update`) — только право `module/update` (admin). Тело `{"enabled": false}`.
- `/auth/me` дополнительно возвращает `modules: Record<string, boolean>`.
- `GET /rbac/permissions` дополнительно возвращает метаданные модулей для группировки прав.

Ошибки `PATCH`:

| Код | `code` | Причина |
|---|---|---|
| 404 | `module_not_found` | неизвестный ключ |
| 409 | `core_module` | попытка отключить ядро |
| 409 | `module_in_use` | включённый модуль требует этот модуль |
| 422 | — | тело не прошло валидацию |

## Middleware

`ModuleAccessMiddleware` стоит после `AuthenticationMiddleware` и до `AccessControlMiddleware`. Всегда разрешены `module/*`, `auth/*`, `health/*`, `swagger/*`, `app/index`. Для остальных маршрутов выключенный модуль даёт `404` с `code: module_disabled`.

## Команды

```bash
make yii CLI_ARGS='module:list'
make yii CLI_ARGS='module:enable counterparty'
make yii CLI_ARGS='module:disable counterparty'
make yii CLI_ARGS='module:sync'
make yii CLI_ARGS='module:doctor'
```

## Фоновые слушатели и задачи

- Слушатели бизнес-событий помечаются атрибутом
  `#[RequiresModule('...')]`. `ModuleAwareListenerCollectionFactory`
  проверяет состояние модуля в момент диспетчеризации, поэтому выключенный
  слушатель не вызывается. Слушатель очистки ORM не помечен и работает всегда.
- Job-обработчики также помечаются `#[RequiresModule('...')]`.
  `JobHandlerRegistry::isEnabled()` проверяет модуль перед запуском, а
  `JobService` завершает job со статусом `done` и результатом
  `{"skipped":true,"reason":"module_disabled"}`, не вызывая обработчик.
- Это закрывает требование «фоновые задачи и слушатели не выполняются при
  выключенном модуле» без удаления данных и очередей.

## Frontend

- Модули и их состояние приходят из `/auth/me`; отсутствие ключа означает «включён».
- `visibleNavItems` скрывает пункты меню выключенных модулей.
- `ModuleRoute` в `app-root.tsx` при выключенном модуле перенаправляет на первый доступный маршрут (обычно дашборд) через `replaceRoute`, чтобы закрытый URL не оставался в истории.
- Карта модулей из `/auth/me` применяется до `probeAllSections`: RBAC-пробы выключенных модулей не отправляются.
- В настройках есть вкладка «Модули» с таблицей модулей: поиск по названию/коду/описанию, фильтры по группе и статусу, сортировка, пагинация и групповые заголовки. Состояние фильтров хранится в hash-адресе (`#/settings?tab=modules&q=...&group=...&status=...`). На узких экранах таблица заменяется карточками. Ядро отключить нельзя; отключение остальных модулей подтверждается диалогом.
- Для модулей из build-time пакетов карточка и диалог «Подробнее» показывают метаданные `package` из `GET /modules`: имя и версию Composer-пакета, ревизию, frontend-пакет и каталог, путь миграций и слоты. Там же есть пояснение: переключатель скрывает маршруты и разделы, но не удаляет код; установка или удаление пакета выполняются сборкой нового образа и повторным деплоем, данные в БД сохраняются.

## Пилот «Контрагенты»

При выключенном модуле `counterparty`:

- пункт меню «Контрагенты» скрывается;
- форма счёта работает без контрагента: поле контрагента скрыто, контакты загружаются целиком, счёт можно создать с одним контактом (backend уже поддерживает nullable `counterparty_id`);
- договор и VAT-счёт можно оформить на контакт: `contracts.counterparty_id` и
  `vat_invoices.counterparty_id` стали nullable, добавлен `contact_id`;
  в форме договора поле контрагента скрыто, доступен выбор контакта;
- если выключены оба модуля `counterparty` и `contact`, создание и редактирование договоров скрыто, вместо кнопок показывается пояснение; существующие договоры остаются доступными для просмотра;
- остальные данные не удаляются, повторное включение возвращает функциональность.

При выключенном модуле `contact`:

- скрываются пункт меню «Контакты» и страницы контактов;
- в формах счёта и договора скрыто поле контакта, получателем остаётся контрагент;
- при выключенных `counterparty` и `contact` создание счетов и договоров
  блокируется, ранее сохранённые записи остаются доступными для чтения.

## Модуль «Проекты»

При выключенном модуле `project`:

- скрываются пункт меню «Проекты», страницы проектов и маршруты `/projects/*`;
- `ProjectSelect` не отображается и не запрашивает справочник — поле проекта
  исчезает из форм договоров, счетов, сделок, операций, заявок на оплату,
  бюджетов, плановых платежей и правил согласования;
- фильтр проекта скрывается в заявках на оплату и отчётах;
- колонка «Проект» скрывается в таблицах договоров, счетов, операций,
  заявок на оплату и календаря платежей;
- блок проекта скрывается в карточках сделки, задачи, операции и заявки;
- сохранённые `project_id` не удаляются; после включения модуля данные и
  привязки снова отображаются.

## Скрытие контрагентов и контактов

При выключенном модуле `counterparty`:

- поле «Контрагент» скрывается в формах сделки, операции, заявки на оплату,
  проекта, повторяющегося платежа и шаблона операции; запросы справочника
  контрагентов не выполняются;
- колонка «Контрагент» скрывается в таблицах сделок, операций и заявок на
  оплату, а также в реестре и карточках документов;
- блок контрагента скрывается в карточке сделки, операции и заявки;
- в журнале CRM остаётся только сделка; ссылки «Открыть контрагента»,
  «Написать» и «Позвонить» в меню сделки скрываются;
- в отчётах скрываются вкладки «Дебиторка», «Кредиторка» и «Клиенты»;
- сохранённые `counterparty_id` не удаляются и снова отображаются после
  включения модуля.

При выключенном модуле `contact`:

- поле «Контакт» скрывается в форме и карточке сделки, запрос контакта не
  выполняется; сохранённые `contact_id` остаются в данных.

## Скрытие зависимых вкладок и блоков

При выключенных модулях скрываются не только страницы, но и связанные блоки:

- `task`: вкладка «Задачи» в сделке и проекте, задачи и счётчик задач в ленте
  контакта, запросы `/tasks` не выполняются;
- `document`: вкладка «Документы» в сделке, кнопка «Сгенерировать УПД» в счёте,
  счётчик документов в ленте контакта;
- `invoice`: вкладки «Счета» и «Платежи» в сделке, кнопка «Принять оплату»
  в её сайдбаре (вместе с формой счёта и диалогом оплаты);
- `accounting`: отчёт «ОСВ» (вкладка сделки «Платежи» от него не зависит);
- `budget`: вкладка «Бюджеты» в проекте, поле бюджета и «Бюджетный светофор»
  в заявке на оплату, поле бюджета в карточке заявки;
- `payment-request`: вкладка «Заявки» в проекте, запрос заявок проекта не
  выполняется;
- `payment-execution`: секция «Передача в банк» в карточке заявки;
- `deal`: счётчик сделок в ленте контакта.

Сохранённые ссылки и суммы не удаляются. Повторное включение модуля возвращает
вкладки, поля и действия.

## Скрытие перекрёстных ссылок и вкладок

Дополнительно скрываются ссылки и вкладки, ведущие в выключенные модули:

- карточка контрагента: вкладки «Контакты» (`contact`), «Договоры»
  (`contract`), «Счета» и «Задолженность» (`invoice`), «Сделки из CRM»
  (`crm`); запросы скрытых разделов не выполняются, при скрытии активной
  вкладки открывается «Операции»;
- карточка договора: вкладка «Счета» (`invoice`) и запрос счетов договора;
  имя контрагента при выключенном `counterparty` показывается текстом без
  перехода, контактное лицо остаётся доступным только для чтения;
- карточка счёта: контрагент и договор показываются текстом без перехода при
  выключенных `counterparty`/`contract`, контакт остаётся доступным только
  для чтения;
- карточка сделки: номер договора показывается текстом без перехода при
  выключенном `contract`;
- карточка контакта: блок «Сделки» не рендерится и не запрашивает `/deals`
  при выключенном `deal`; имя контрагента показывается текстом без перехода
  при выключенном `counterparty`.

Виджеты дашборда уже скрываются через RBAC-пробы, которые пропускают
выключенные модули. Сохранённые связи не удаляются.

## Реестр отчётов с зависимостями

Вкладки страницы отчётов описаны реестром
`frontend/src/finik/features/reports/model/report-registry.ts`. Каждая
вкладка может требовать один или несколько модулей (`requires`):

- «Прибыли и убытки», «Движение денег», «Баланс» доступны всегда;
- «ОСВ» требует `accounting`;
- «Дебиторка» и «Кредиторка» требуют `invoice`;
- «Клиенты» требуют `counterparty` и `customer-analytics`.

Вкладки с выключенными зависимостями не отображаются и не запрашивают
данные. Если активная вкладка стала недоступной, открывается «Прибыли и
убытки». Кнопка «Ретро-НДС» скрывается при выключенном `vat`.

## Группировка прав по модулям

`GET /rbac/permissions` дополнительно возвращает:

- `modules` — метаданные модулей (`key`, `title`, `group`, `core`);
- `permissionModules` — соответствие «право → ключ модуля».

Форма роли группирует чекбоксы по модулям с заголовками и количеством прав.
Права без привязки к модулю попадают в группу «Прочее».

## Диагностика модулей

`module:doctor` проверяет:

- ссылки `hardDeps`/`softDeps` на существующие модули;
- циклы в `hardDeps`;
- выключенные core-модули и включённые модули с выключенными `hardDeps`;
- пропущенные и лишние строки `module_states`;
- архитектурные границы по `use`-импортам.

Правила границ:

- `Domain` импортирует только свой модуль и `Shared`;
- `Application` не импортирует чужой `Infrastructure`;
- `Infrastructure` и `Api` не импортируют чужой `Infrastructure`.

По умолчанию архитектурные нарушения выводятся как предупреждения.
Флаг `--strict` завершает команду с ошибкой при любом предупреждении.
Существующие нарушения зафиксированы в
`tests/_data/module-architecture-baseline.php`; тест
`ModuleArchitectureTest` не даёт добавить новые. При исправлении нарушения
запись из baseline нужно удалить.

Исправлены границы `Deal`, `Report`, `Pdf`, `Payroll`, `Categorization`,
`Bot`, `TransactionTemplate`, `Inventory`, `LegalEntity`, `Bank`, `Budget`
и `FixedAsset`: контракты, зависящие от чужих модулей, перенесены в
`Application`; `TaxRegime` вынесен в `Shared`; CSV-импорт зависит от
`ImportParserInterface`; MIME-тип DOCX берётся из контракта
`DocumentTemplateServiceInterface`; `PayrollPayment`, `StockMovement`,
`BankConnection`, `Budget`, `FixedAsset`, `CategorizationRule` и
`CategorizationMatch` хранят скалярные ID вместо сущностных связей.
Baseline сокращён с 36 до 0 записей: `Transaction` хранит только `walletId`
и `categoryId`, а кошелёк и категорию сервисы и презентеры получают через
`WalletRepositoryInterface` и `CategoryRepositoryInterface`.

## Приёмка Phase 5

E2E-сценарии проверяют отключение модулей через `modules` в ответе `/auth/me`:

- при выключенном `counterparty` пункт «Контрагенты» скрыт, счёт создаётся
  на контакт (`contactId`, без контрагента);
- при выключенных `counterparty` и `contact` оба поля скрыты, создание счёта
  заблокировано, существующие записи остаются доступными;
- после включения модулей поля контрагента и контакта возвращаются;
- при выключенном `project` пункт «Проекты» скрыт, а прямой переход на
  `#/projects` перенаправляется на дашборд (`#/`) с заменой записи в истории;
- при выключенном `project` в форме счёта нет поля проекта, при этом поля
  контрагента и контакта продолжают работать по состоянию своих модулей;
- данные проектов не удаляются: после повторного входа с включённым
  `project` проект снова виден в списке и доступен в селекторе счёта.

Файл: `frontend/e2e/modules.spec.ts`. Полный прогон Playwright — 27 тестов.
Перед приёмкой идемпотентно выполнены `admin:sync`, `migrate:up` и
`cycle:schema`.
