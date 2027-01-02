# Frontend

## Стек
Next.js 16 (App Router), React 19, Gravity UI, TanStack Query 5, Zustand,
Bun. SPA с hash-роутингом; единственный серверный маршрут `/`.

## Структура
```
frontend/src/finik/
  app/                # AppRoot, AppShell, AppNavbar, nav-config, stores,
                      # module-slot.tsx и module-exports.generated.ts
  pages/              # страницы по разделам
  features/<name>/    # api/*, ui/*, model/* — по фиче
  entities/<name>.ts  # типы + fromApi-мапперы
  shared/
    api/              # http-client, pagination
    lib/              # rbac, download, table, use-pagination
    ui/               # общие компоненты (DataPagination, ReportWarnings, …)
  router.tsx          # RouteName, PATH_TO_ROUTE
  auth-store.ts       # sessionActive, roles, grants, SectionKey

frontend/packages/<name>/  # Bun-workspace пакеты модулей (feature-uis, feature-crm,
                      # feature-crm-automation, feature-bizon365, feature-imbox,
                      # feature-salebot)
```

## Сборка и запуск
```bash
bun install && bun run build && bun run start   # production
bun install && bun run dev                       # dev (порт 3000, требует backend :8080)
```
`bun run dev` **не используется в контейнере** — в dev-режиме Next.js
встраивает отладочный оверлей (`devtools-indicator`), которого нет в production.
В `docker-compose.yaml` сервис `frontend`: `oven/bun:1`, production-сборка,
порт `${FRONTEND_PORT:-80}:3000`, deps в volume `frontend_node_modules`.

## Frontend-пакеты модулей

Модульные frontend-пакеты живут в `frontend/packages/<name>` и подключены как
Bun workspaces (`"workspaces": ["packages/*"]`, зависимость `workspace:*`).
Пакеты: `@finik/feature-uis` (`frontend/packages/feature-uis`) — настройки UIS,
журнал звонков, click-to-call и типы/хуки `/uis/*`; `@finik/feature-crm`
(`frontend/packages/feature-crm`) — настройки CRM, справочники (воронки,
стадии, типы, теги, валюты), пользовательские сопоставления, 1С и вкладка
«Сделки из CRM» карточки контрагента; `@finik/feature-crm-automation`
(`frontend/packages/feature-crm-automation`) — список правил автоматизации,
конструктор правила, журнал срабатываний и dry-run; `@finik/feature-bizon365`
(`frontend/packages/feature-bizon365`) — настройки Bizon365, вкладка
контрагента и страница вебинаров; `@finik/feature-imbox`
(`frontend/packages/feature-imbox`) — лента диалогов Imbox и блок последних
диалогов в карточках контакта, контрагента и сделки; `@finik/feature-salebot`
(`frontend/packages/feature-salebot`) — настройки Salebot, вкладка
контрагента и страница клиентов. Пакеты отдают исходники TypeScript/TSX через
`exports`, отдельной сборки нет;
`next.config.ts` перечисляет их в `transpilePackages`, чтобы Turbopack
компилировал пакеты, а не считал их готовым `node_modules`-кодом. Общие части
ядра пакеты импортируют по алиасу `@/finik/...`, поэтому `shared`/`entities` не
дублируются. `entities/crm.ts` остаётся в ядре: это общий контракт типов и
мапперов, который импортируют и core (`shared/api/query-keys.ts`), и пакет.
Общий CSS справочников CRM (`shared/ui/crm-dictionaries.module.css`) тоже
остаётся в ядре, потому что его использует core-вкладка дополнительных полей.

Ядро не импортирует пакеты напрямую. `bin/finik-modules` генерирует
`frontend/src/finik/app/module-exports.generated.ts`:

```ts
import * as module_bizon365 from "@finik/feature-bizon365";
import * as module_crm from "@finik/feature-crm";
import * as module_crm_automation from "@finik/feature-crm-automation";
import * as module_imbox from "@finik/feature-imbox";
import * as module_salebot from "@finik/feature-salebot";
import * as module_uis from "@finik/feature-uis";

export const MODULE_EXPORTS = {
  "bizon365": module_bizon365,
  "crm": module_crm,
  "crm-automation": module_crm_automation,
  "imbox": module_imbox,
  "salebot": module_salebot,
  "uis": module_uis,
};
```

В реестр попадают модули с `frontendPath`: и установленные Composer-пакеты
(`extra.finik-module`), и core-модули (`config/modules/core.php`, например
`crm-automation`). Core-модули не добавляются в `modules.generated.ts`,
`modules.lock.json` и манифесты пакетов — для них `frontendPackage`/
`frontendPath` задаются прямо в реестре core. Если по
указанному `frontendPath` нет `frontend/package.json` (пакет не установлен),
импорт пропускается; если таких модулей нет, генерируется
`export const MODULE_EXPORTS = {};`, и ядро собирается без импорта
отсутствующего пакета. Страницы используют `ModuleSlot`:

```tsx
<ModuleSlot
  module="uis"
  exportName="UisCallButton"
  props={{ toNumber, dealId, counterpartyId, qa: 'deal-uis-call' }}
/>
<ModuleSlot module="crm" exportName="CrmSettingsTab" />
<ModuleSlot
  module="crm"
  exportName="CounterpartyCrmEventsTab"
  props={{ counterpartyId: id }}
/>
<ModuleSlot module="salebot" exportName="SalebotSettingsTab" />
<ModuleSlot
  module="salebot"
  exportName="SalebotCounterpartyTab"
  props={{ counterpartyId: id }}
/>
<ModuleSlot module="salebot" exportName="SalebotClientsPage" />
<ModuleSlot module="bizon365" exportName="Bizon365WebinarsPage" />
<ModuleSlot module="imbox" exportName="ImboxPage" />
<ModuleSlot
  module="imbox"
  exportName="ImboxRecentConversations"
  props={{ dealId: deal.id, title: 'Диалоги' }}
/>
<ModuleSlot module="crm-automation" exportName="CrmAutomationPage" />
<ModuleSlot
  key="crm-automation-rule"
  module="crm-automation"
  exportName="CrmAutomationRuleEditorPage"
/>
```

`ModuleSlot` ищет `MODULE_EXPORTS[module][exportName]` и рендерит компонент с
пропсами; для отсутствующего модуля/экспорта возвращает `null` или `fallback`.
Это build-time packaging, не Module Federation: пакет попадает в сборку на
этапе `next build`, runtime-загрузки чанков нет. Пропсы слота намеренно
нетипизированы на уровне ядра (`Record<string, unknown>`) — контракт экспорта
принадлежит пакету, а ядро знает только ключ модуля и имя экспорта.

## Прокси и аутентификация
- Same-origin путь `/finik-api/*` через `rewrites()` в `next.config.ts` на
  `FINIK_API_URL` (в compose — `http://app:80`). Браузерный прямой вызов —
  `NEXT_PUBLIC_API_URL`.
- **Cookie-auth** (REPORT #19): SPA **не хранит токен**, только флаг
  `sessionActive` в localStorage (`finik.auth.session`). Все fetch —
  `credentials: 'same-origin'`. Вход: login (cookie ставит сервер) → `/auth/me`
  → `setSession`. Legacy-ключ `finik.auth.token` удаляется при загрузке.
- Cross-origin режим (`NEXT_PUBLIC_API_URL`) с cookie-auth требует
  `credentials: 'include'` + CORS `Allow-Credentials` — задокументировано в README.
- Восстановление сессии (`restoreSessionWithRetry` в
  `features/auth/model/session-restore.ts`): временные ошибки `/auth/me`
  (сеть, 5xx прокси во время перезапуска backend после деплоя) повторяются с
  паузами 0.5–15 с (~30 с суммарно); до успешного `/auth/me` роуты и RBAC-пробы
  не запускаются, роли/права не остаются пустыми. Если попытки исчерпаны —
  экран ошибки с кнопкой «Повторить»; 401/403 не повторяются (logout/forbidden).

## CSP
Статический CSP в `next.config.ts` **ломает** Next.js 16 App Router
(`script-src 'self'` блокирует инлайн-бутстрап `self.__next_f`). CSP — в
`frontend/src/proxy.ts` (Next 16: `proxy.ts` вместо `middleware.ts`; при
`src/`-структуре файл лежит в `src/proxy.ts`):
- Nonce: `Buffer.from(crypto.randomUUID()).toString('base64')`, пробрасывается
  в request-headers + `x-nonce`; Next сам проставляет в свои теги.
- `'strict-dynamic'` + nonce.
- `dynamic = 'force-dynamic'` в корневом layout **обязателен** — статический
  пререндер делает инлайн-скрипты на сборке (там nonce ещё нет), CSP их блокирует.
- Gravity `fonts.css` тянет Google Fonts (`fonts.googleapis.com`/`fonts.gstatic.com`) —
  разрешить в `style-src`/`font-src`.
- `'unsafe-eval'` добавляется в `script-src` **только при `NODE_ENV !== 'production'`**
  (React в development зовёт `eval()` для отладочных фич). В production
  `eval` не используется (grep по `.next/static/chunks/` → 0) — прод-CSP строгий.

## RBAC на фронте
- `auth-store.ts` (`SectionKey`, `grants`, `roles`); пробы разделов — в
  `shared/lib/rbac.ts` (`SECTIONS` = `GET <endpoint>?perPage=1`).
- Недоступные разделы **не показываются**, а не дизейблятся.
- `RequirePermission` на страницах; `#/profile` — без него (всем аутентифицированным).
- **ГРАБЛЯ (дашборд vs RBAC):** глобальный обработчик `FORBIDDEN_EVENT` в
  `app-root.tsx` делает `navigate('forbidden')` — **любой** не-silent 403 уводит
  со страницы. Дашборд запрашивал P&L/баланс/все операции/бюджеты безусловно,
  manager и accountant сразу попадали на `#/forbidden`. Фикс: локальный
  `useSectionGrant(section)` + гейт по секциям; в хуки добавлен необязательный
  `enabled = true`. **Гейт ставить на финальный `return`**, не перед
  условными хуками — иначе React «Rendered more hooks than during the previous render».
- Объектные ограничения: `allowedWalletIds`/`allowedBudgetIds`/`allowedProjectIds`/
  `allowedLegalEntityIds` фильтруют списки на бэкенде; фронт их не дублирует.

## Навигация
- `app/nav-config.ts` — `NAV_GROUPS`, `NAV_ITEMS`, `visibleNavGroups`,
  `visibleNavItems`, `navGroupForRoute`, `isNavItemCurrent`.
- `nav-groups-store.ts` — zustand + persist (`finik.nav.collapsedGroups`).
- `AsideHeader` с `menuGroups` + `collapsedMenuGroupIds` + `onToggleMenuGroupCollapsed`;
  **`menuOverflow="scroll"` обязателен** для inline-режима (иначе «More»-попап
  вместо раскрытия группы).
- Авто-раскрытие: `useEffect` на смену `route` → `expand(groupId)`.
- Активный пункт подсвечивается во вложенном списке (`li.selected`) —
  `isNavItemCurrent` сравнивает **route**, а не `section`.
- Шеврон группы — обычный `div` (отдельной `<button>` нет); сворачивание —
  клик по всей строке заголовка (`onGroupHeaderChevronClick` только если у
  группы есть собственное действие).
- Отступы вложенных пунктов и дерево рисует библиотека (36 vs 8 px + SVG-коннекторы) —
  свою CSS-индентацию не писать.

## Общие паттерны
- **Модалки:** единая форма create/edit, `template`/`entity` через проп,
  `useEffect(() => { if (open) form.reset(fromEntity(entity)); }, [open, entity, form])`.
  Create-only формы (`counterparty`, `export`, `setting-edit`) — без reset.
- **Формы:** RHF + zod + `standardSchemaResolver`, `applyServerErrors`,
  справочники грузятся **только при `open`** (`useWalletsQuery(undefined, { enabled: open })`).
- **Таблицы:** `width="max"` у Gravity `Table` (иначе колонки поджимаются);
  `@gravity-ui/table` (дерево категорий) — CSS `:global(table.gt-styled-table){width:100%}`.
- **Пагинация:** `shared/api/pagination.ts` (`withPagination`, `fetchAllPages`,
  `clampPage`, `apiRequest(path, { params })`), `shared/lib/use-pagination.ts`
  (`usePageState`), `shared/ui/data-pagination.tsx` (`DataPagination` + «Найдено: N»,
  `PAGE_SIZE_OPTIONS=[20,50,100,200]`). Полные списки через `fetchAllPages` —
  только деревья/агрегаты (категории, дашборд).
- **Асинхронные Select:** `features/projects/ui/project-select.tsx` и
  `features/legal-entity/ui/legal-entity-select.tsx` на базе
  `shared/ui/async-entity-select.tsx`. Gravity Select в controlled-режиме
  (`filter`, `onFilterChange`, `filterable`, `filterOption={() => true}`),
  debounce `useDebouncedValue` 300 мс, первая страница 30 записей, серверный
  поиск от 2 символов. Выбранное значение восстанавливается batch-эндпоинтом
  `/projects/names` или `/legal-entities/names`; полный справочник в формы
  и Zustand не грузится. Глобальный фильтр юрлица хранит `{id, name}` в
  `finik.legal-entity-scope` и догружает карточку по id.
- **Скачивание PDF/файлов:** `shared/lib/download.ts` (fetch с cookie → blob →
  object URL), не `<a href>` (вернёт 401). Имя PDF счёта/акта/счёта-фактуры/договора/
  сформированного документа приходит из `Content-Disposition` (`filename*`) в формате
  `{название} {номер} от {дата}.pdf`; frontend-fallback повторяет формат.
- **Деньги:** `formatKopecks`, `kopecksToRubles(x).toFixed(2).replace('.', ',')`
  в `defaultValues`, `parseRublesInput` для формы (`Kopecks | null`).
- **MoneyWithBase** (`features/currency/ui/money-with-base.tsx`) — подпись
  «≈ …» под суммой + предупреждение, если курса нет; при валюте = базовой
  рендерит `null`.
- **Отчёты:** `ReportWarning`/`warningsFromApi`/`mergeReportWarnings`
  (`entities/report.ts`), общий `shared/ui/report-warnings.tsx`.
- **Глобальный селектор «Юрлицо»** в `app-navbar.tsx`
  (`legal-entity-scope-store`, zustand+persist, «Все» = не фильтровать):
  применяется к отчётам и консолидированному виджету дашборда, но **не** к
  спискам (те серверно ограничены доступом).
- **Переключатель «Метод учёта»** на странице отчётов (селект рядом с проектом,
  `data-qa="report-method-select"`, zustand persist `finik.report.method`) —
  применяется к P&L/ДДС/балансу/ДЗ/КЗ и входит в query-key.
- **Колокольчик уведомлений** в `app-navbar.tsx` (`refetchInterval` на unread-count),
  пункт «Правила уведомлений» — в меню шестерёнки (admin).
- **`LegalEntityName`** (`shared/ui`) — имя юрлица по id через
  `useLegalEntityNameMap` (TanStack-дедупликация `GET /legal-entities`),
  для null/неизвестного — «—».
- **Юрлица → «Реквизиты»** (`#/legal-entities?tab=requisites`): вкладка
  «Реквизиты» с таблицей/мобильными карточками, поиском, созданием, правкой и
  удалением банковских реквизитов, привязанных к юрлицу; чекбокс «По умолчанию»
  переключает реквизиты по умолчанию для документов, счетов и актов. В формах
  создания/редактирования счёта, договора и документа добавлены выбор юрлица и
  `LegalEntityRequisiteSelect` («По умолчанию» отправляет `null`, при смене
  юрлица выбор реквизитов сбрасывается).

## Транзакции (`#/transactions`)
- Адаптивная раскладка без горизонтального скролла: десктоп (`>=1280px`) — все колонки
  с гибким контрагентом (`ellipsis` + `Tooltip`), планшет (`768–1279px`) — кошелёк,
  категория и описание второй строкой под контрагентом, мобильные (`<=767px`) — карточки
  с бейджем типа, крупной суммой, раскрываемым длинным текстом и меню действий.
- Фильтры объединены в карточку с чипами активных фильтров, счётчиком, сворачиванием
  на мобильных и обрезкой длинных значений; состояние страницы (фильтры, поиск,
  пагинация, набор колонок) переживает remount при смене mobile/desktop ветки AppShell.
- Второстепенные колонки скрыты по умолчанию и включаются кнопкой «Показать все колонки»
  (на мобильных — поля карточки); пустые состояния нейтральные, с действиями создания
  или сброса фильтров; пагинация на мобильных компактная (`Найдено`, диапазон, размер).
- Модель и форматирование — `src/finik/features/transactions/model/transactions-view.ts`.

## Сделки: kanban с виртуализацией

Канбан (`features/deals/ui/kanban-board.tsx`) не грузит все сделки воронки.
`GET /deals/kanban?includeDeals=false` отдаёт только метаданные колонок
(`stage`, `totals`, `total`), а карточки — постадийные страницы
`GET /deals?pipelineId=&stageId=&page=&perPage=50` (`useKanbanStagePages`).
Первая страница каждой видимой колонки грузится сразу, следующие 50 —
когда sentinel у конца списка попадает во viewport (`IntersectionObserver`,
root — скролл-контейнер колонки; есть кнопка «Показать ещё» как fallback).

`VirtualizedColumn` (`features/deals/ui/virtualized-column.tsx`) использует
`@tanstack/react-virtual`: absolute-строки с `measureElement` (динамическая
высота), `overscan: 6`, `gap/paddingStart/paddingEnd`. В DOM остаётся примерно
10–20 карточек на колонку независимо от их общего числа. Ключи строк — id
сделки, поэтому догрузка в конец не сбрасывает скролл.

Drag&drop — прежний `@dnd-kit`: карточка `useDraggable` кладёт `deal` в
`data`, `DragOverlay` рисует ghost. `rangeExtractor` держит активную строку
в DOM при автоскролле. Optimistic move двигает карточки между кэшами
постадийных страниц (`features/deals/model/kanban-pages.ts`), снимки кэша
восстанавливаются при ошибке; после успеха инвалидируется `qk.deals`.

Фильтры «Только свежие» (`fresh=1`, `updated_at` за 30 дней) и «Только мои»
(`mine=1`, `responsible_id` текущего пользователя) вынесены в общий toolbar
страницы и работают одинаково для таблицы и канбана. Состояние хранится в
`useDealsViewStore` (localStorage `finik.deals.view`) и дублируется в hash
(`#/deals?view=…&fresh=1&mine=1`). Фильтры входят в query-key канбана,
префикс постадийных страниц и optimistic-move, поэтому смена фильтра
сбрасывает накопленные страницы и не смешивает выборки.

## Закупки: карточка партии

Карточка (`#/procurement/batches/{id}`) скачивает PDF через
`apiDownload('/purchase-batches/{id}/pdf')` → blob → `triggerBlobDownload`
(Bearer/cookie сохраняются). После генерации инвалидируются
`purchase-batches`/`purchase-batch`, чтобы подтянуть `pdfGeneratedAt` и статус
`pdf_generated`. Кнопка «Отметить отправленной» показывается только для
`draft|pdf_generated`, подтверждается `ConfirmDialog` и вызывает
`POST /purchase-batches/{id}/mark-sent`; после успеха статус и `sentAt`
обновляются из инвалидированного запроса. Поставщик не обязателен: отсутствие
поставщика не блокирует ни PDF, ни ручную отправку.

Кнопка «Отправить по email» открывает диалог с получателем (по умолчанию —
`supplierEmail` из карточки) и вызывает `POST /purchase-batches/{id}/email`;
успех/ошибка показываются тостами и в диалоге, статус `sent` не меняется.
Действия скрываются по правам `purchase-batch/pdf`, `purchase-batch/email`,
`purchase-batch/mark-sent`; серверный `403` остаётся источником истины.

## Закупки: создание и редактирование заявки

Создание и редактирование заявки — отдельные hash-маршруты
`#/purchase-requests/new` и `#/purchase-requests/{id}/edit` (не модалка).
Список ведёт на создание, карточка — на редактирование; после сохранения
открывается карточка заявки, «Отмена»/«Назад» возвращают в список или
карточку. Если форма изменена, выход подтверждается `ConfirmDialog`.

Форма не запрашивает оценочную цену и НДС: сервер берёт `costPrice` и
`vatRate` из карточки товара, поэтому в ней остаются товар, количество,
единица, примечание и обоснование. Примечание к позиции — опциональный
многострочный `TextArea` (3 строки), как поле «Обоснование». Прямой переход
на `/new` без `purchase-request/create` и на `/edit` без
`purchase-request/update` показывает заглушку с возвратом к списку/карточке;
серверный `403` остаётся источником истины.

## Закупки: права действий

Секции `#/purchase-requests` и `#/procurement` по-прежнему проверяются
RBAC-пробами, но кнопки/пункты меню дополнительно сверяются с `permissions`
из `GET /auth/me`: создание, изменение, удаление, согласование, отклонение,
отмена, создание партии, PDF, email и ручная отметка отправки. Вкладка
«На согласовании» и её действия не рендерятся без `purchase-request/approve`
или `purchase-request/reject`. В карточке заявки история согласования
показывает шаг `X из N` и право текущего согласующего
(`currentApproverPermission`, персонального назначения нет). Для роли `buyer`
доступны закупки/партии, но не согласование. Селекторы проекта/подразделения
в форме заявки опциональны; поставщик в партии выбирается серверным
debounce-поиском (`CounterpartySelect`), а не предзагрузкой 200 контрагентов.

## Сделка: карточка сделки (`#/deals/{id}`)

- Шапка: хлебные крошки, inline-редактирование названия (PATCH `title`,
  индикатор несохранённых изменений, подтверждение ухода), этап и воронка
  без дублирования статуса. Одна primary-кнопка на экран: «Создать счёт» в
  шапке при отсутствии счёта либо «Принять оплату» в блоке «Финансы» при
  наличии неоплаченного счёта. Вторичные действия — меню «Документы»
  (сформировать документы счёта / загрузить файл), «Изменить»; удаление — в меню «…» с
  подтверждением. Все действия учитывают RBAC и включённость модулей.
- Полоса этапов: клик по этапу сохраняет `stageId` через `PATCH /deals/{id}`;
  переход в «Успешно реализовано»/«Провалено» требует подтверждения.
- Правая колонка: «Финансы» (сумма, оплачено, остаток, прогресс, оплата),
  «Контакт» (звонок и компактные статусы звонков/диалогов со ссылками на UIS
  и Imbox), ключевые реквизиты (контрагент, договор, ответственный, срок,
  воронка; ссылки и «Назначить»), сворачиваемое «Дополнительно» (кастомные
  поля, счётчик заполненных) и компактная «Пауза автоматизации» с tooltip.
  На <1200px свойства открываются в offcanvas «Свойства и финансы», финансовая
  сводка остаётся под шапкой.
- Вкладки в URL (`?tab=`): «Активности» (сегменты задачи/комментарии/события,
  формы и завершение задач; старые `tasks`/`comments` ведут в нужный сегмент),
  «Товары» (таблица с товаром/услугой, количеством, ценой, скидкой 0..100,
  НДС и суммой; добавление из справочника или вручную; черновик с
  сохранением через `PUT /deals/{id}/items`; итоги подытог/скидка/НДС/итого;
  удаление с подтверждением; пустое состояние с CTA), «Счета» (список счетов
  сделки, открытие/PDF, создание счёта и «Счёт из сделки»), «Документы»
  (общий блок документов счёта: счёт/акт/УПД/договор/счёт-фактура, выбор счёта
  при нескольких счетах, загрузка файлов и старые документы сделки; сформированные
  документы привязаны к счёту и сразу видны в `#/invoices/{id}?tab=documents`), «Платежи»
  (список и приём оплаты, компактная сводка без дублирования),
  «История» (фильтры и раскрытие деталей).
- Состояния: скелетоны, ошибки с «Повторить», нейтральные пустые состояния с
  CTA, тосты, подтверждения удаления/этапов, `aria-*` для вкладок, accordion,
  меню и диалогов, focus-visible, `prefers-reduced-motion`. На мобильных
  таблицы становятся карточками, вкладки скроллятся, горизонтального
  переполнения страницы нет.

## Сделка: счета и приём оплаты

Карточка сделки (`/deals/{id}`, вкладка «Счета») использует
`InvoiceFormModal` и `DealPaymentDialog`. При выключенном модуле `invoice`
вкладка и кнопка «Принять оплату» в сайдбаре не рендерятся.

### Создание счёта с префиллом

- Страница передаёт в `InvoiceFormModal` проп `dealPrefill`:
  `counterpartyId`, `contactId`, `projectId`, `contractId`, `loading`.
  Остальные вызовы модалки (`#/invoices`, карточка счёта) проп не передают
  и работают как раньше.
- Для нового счёта поля подставляются последовательно:
  контрагент → контакт (только если принадлежит выбранному контрагенту) →
  проект (только если доступен по `/projects/names`) → договор (только если
  есть в списке договоров выбранного контрагента).
- Контрагент из сделки проверяется через
  `useCounterpartyQuery(id, { silentForbidden: true })`. При `403`/`404`
  показывается ошибка с кнопкой «Повторить», префилл не применяется, а
  глобального перехода на `forbidden` нет. Найденный контрагент добавляется
  в options, даже если не попал в первую страницу списка.
- Пока `dealPrefill.loading` или идёт проверка/загрузка справочников,
  `prefillBusy` блокирует отправку и показывает «Загружаем данные сделки…».
- Префилл применяется один раз за открытие и только в пустые/нетронутые
  поля. После изменения контрагента пользователем префилл отменяется,
  зависимые контакт, договор и автоматически подставленный проект очищаются.
- «Направление» и «Подразделение» остаются значениями по умолчанию.

### Приём оплаты

- `DealPaymentDialog` всегда показывает форму оплаты. Список счетов и
  блокирующий empty-state убраны; страница может передать первый счёт с
  остатком, но диалог использует его только как привязку.
- «Сумма к оплате» по умолчанию — `deal.amount` (fallback — остаток счёта),
  валюта — валюта сделки. Валидация: сумма `> 0`, для существующего счёта —
  не больше остатка.
- «Метод оплаты»: «Вручную» плюс активные подключения из
  `GET /invoices/payment-systems`, поддерживающие `payment_link` или `qr`.
  Для ручного метода выбирается кошелёк, для провайдера используется его
  кошелёк. Если подключений нет — показывается пояснение и ссылка в
  настройки, ручная оплата остаётся доступной.
- Если счёта нет, при оплате или отправке ссылки он создаётся через
  `POST /invoices` с `dealId` и данными сделки. Созданный счёт кэшируется в
  `createdInvoiceRef`, чтобы повторная попытка не создала дубль.
- Контакт в автоматически создаваемый счёт передаётся только если он
  принадлежит контрагенту сделки (или контрагента нет). Иначе контакт
  опускается: приём оплаты не зависит от наличия или корректности контакта.
- «Оплатить» вызывает существующий `POST /invoices/{id}/payments` с
  `method: 'manual'`: прямого API эквайринга нет, поэтому выбранный провайдер
  даёт только кошелёк.
- «Отправить ссылку» вызывает существующий `POST /invoices/{id}/send` с
  `channel: 'email'`. Получатель: email контакта → email контрагента. Если
  email нет, кнопка недоступна и показывается «Не найден email получателя».
- Ошибки выводятся под полями, причина недоступности кнопок — в tooltip;
  кнопки блокируются на время запроса, есть success/error-тосты и
  подтверждение закрытия при несохранённых изменениях.

## Сделка: вкладка «Платежи»

- Вкладка `payments` заменила `postings`; старые ссылки
  `?tab=postings` открывают «Платежи». Видимость вкладки и сайдбарного
  блока итогов зависит от модуля `invoice`, а не `accounting`.
- Данные берутся из `GET /deals/{id}/payments`
  (`useDealPaymentsQuery`, ключ `['deal', id, 'payments']`), а не из
  `feed.postings`. Ответ содержит `items` и `summary`.
- Таблица: дата, сумма, тип (`source`: по счёту / ручной / банковский),
  способ, статус, кто выполнил, номер счёта со ссылкой на карточку.
  Пустое состояние и ошибки с повтором предусмотрены.
- `DealPaymentSummary` показывает «Сумма сделки», «Оплачено»,
  «Осталось оплатить» и `Progress`; используется и над таблицей, и в
  компактном виде в сайдбаре. `total` — неизменённое `deals.amount`,
  `paid` — сумма завершённых `invoice_payments` в валюте сделки,
  `remaining = max(0, total - paid)`.
- Если курс валюты платежа к валюте сделки недоступен, `paid`,
  `remaining` и `progressPercent` приходят `null`, а `missingRates`
  содержит коды валют; UI показывает «—» и предупреждение вместо
  неверного итога.
- При регистрации платежа диалог сделки отправляет `source: 'deal'`;
  оплата из карточки счёта оставляет `invoice` (значение по умолчанию).
  Бэкенд сохраняет `source`, `method`, `status` в `invoice_payments`.
- После регистрации платежа инвалидируются счета и префикс `['deal']`,
  поэтому лента, вкладка «Платежи» и итоги обновляются без перезагрузки.

## CRM Automation (Stage 2)

- Маршруты: `#/crm/automation` (вкладки «Правила» / «Журнал срабатываний»),
  `#/crm/automation/rules/new` и `#/crm/automation/rules/{id}`. Секция
  `crm-automation`, модуль `crm-automation`; manager видит список, журнал,
  dry-run и ручной запуск, admin дополнительно создаёт/меняет/удаляет,
  активирует, дублирует и меняет приоритет.
- Конструктор
  `packages/feature-crm-automation/src/pages/crm-automation-rule-editor-page.tsx` и
  `packages/feature-crm-automation/src/ui/*`: `ConditionBuilder` (рекурсивные AND/OR-группы до 5 уровней, `field_ref`,
  `between`, `changed_*`, деньги в рублях ↔ копейки), `ActionList`/`ActionCard`
  (DnD, `SchemaForm` по `paramsSchema`, `BranchEditor`, `DelayEditor`,
  `run_rule`-автокомплит, JSON-фолбэк для неизвестных схем), `DryRunPanel`.
  Метаданные — `GET /crm/automation/meta` + `GET /action-types`; новые поля и
  action-types появляются без релиза фронта.
- Валидация: локальный CSP-совместимый JSON Schema-валидатор
  (`lib/json-schema.ts`, без AJV/`new Function`), пути ошибок совпадают с
  серверными (`conditions.0.field`, `actions.0.params.url`); `422` мержится в
  форму, `409` версии открывает диалог «загрузить / сохранить копию».
- Черновик: `GET/PUT/DELETE /crm/automation/draft`, автосохранение раз в 30 с
  и при уходе со страницы (keepalive), восстановление с TTL 30 дней, удаление
  после публикации.
- Журнал: фильтры rule/entity/entityId/status/from/to, drawer с
  `actionsResult` (тайминги/ошибки/вложенные branch) и отдельный drawer
  webhook-доставок с замаскированными секретами.
- Список правил (`crm-automation-page.tsx`, `rules-list.tsx`,
  `lib/rules-list-view.ts`, `lib/use-automation-list-state.ts`): вкладки
  «Правила» / «Журнал срабатываний» — ARIA tabs с клавиатурной навигацией,
  URL `?tab=` (приоритет URL, fallback localStorage для tab/perPage) и
  горизонтальной прокруткой; фильтры entity/event/status + debounce-поиск
  300 мс, счётчик активных фильтров и «Сбросить фильтры» синхронизируются с
  URL через `replaceState` с сохранением посторонних параметров. Сводка —
  компактные чипы «Всего: N / Активные: M / Выключенные: K» (`aria-pressed`,
  полный `title`, повторный клик сбрасывает статус; мягкий info-акцент
  выбранного, высота 32px, 13px/20px, gap 8px, отступ 12px от фильтров) по
  реальным счётчикам API (`perPage=1`; черновики и ошибки не выдумываются,
  т.к. в контракте правил таких полей нет, и зарезервированы в view-model).
  «Активных фильтров: N» и «Сбросить фильтры» (disabled при 0) остаются
  справа в строке фильтров и аккуратно переносятся на узких экранах.
  Пагинация — общий `DataPagination` в `.tableFooter` карточки, по стилям и
  поведению совпадает с `/contacts` («Найдено: N», page/perPage в URL,
  сброс на page=1 при смене фильтров/поиска/размера страницы, размеры
  20/50/100/200). Условия/действия — два
  компактных бейджа «Условий: N» / «Действий: M» («Без условий» с
  подсказкой), раскрываются отдельной кнопкой-шевроном (`aria-expanded`,
  `aria-controls`) в человекочитаемый список без технических кодов во всю
  ширину с переносом. Статус — один переключатель `role=switch` с видимой
  подписью «Активно/Выключено», `aria-checked`, `aria-label`, `aria-busy`;
  зарезервированные бейджи draft/error без переключателя не выдумываются.
  Заголовок очищается от префиксов `CRM:` и `Демо-правило:` с бейджем «Демо»
  (включая вложенные/комбинированные префиксы), исходник — в tooltip,
  описание — line-clamp 2 + полный tooltip и полный текст в раскрытой
  детали; ссылка на редактирование только при праве, иначе текст. Автор/дата
  подписаны («Автор: …», «Создано/Изменено: dd.mm.yyyy»), полный tooltip;
  ссылка на профиль — только для реального пользователя из API. Desktop
  (>=1200px) — таблица с липкой шапкой, hover и `aria-sort` приоритета;
  планшет (768–1199px) — горизонтальный скролл с липкой первой колонкой
  «приоритет + название»; мобильный (<768px) — карточки со всеми полями,
  подписанными действиями/меню и touch-target'ами >=44px. Приоритет —
  отдельные drag-handle и бейдж числа, тултип «меньшее число — раньше», меню
  «Переместить выше/ниже» с причинами на границах и клавиатурной/тач-
  альтернативой. Действия: видимые иконки «Тест (dry-run)», «Запустить»,
  «Изменить» и overflow «Копировать / Переместить выше / Переместить ниже /
  Удалить»; для manager недоступные действия задизейблены с причиной RBAC.
  Перестановка приоритета — DnD или клавиатура (меню/стрелки) с
  оптимистичным кэшем, откатом, тостом, возвратом фокуса и `aria-live`.
  Выключение активного правила и удаление — через диалог подтверждения.
  Dry-run открывается в боковом Drawer (полноэкранном на мобильном) с
  состояниями загрузки/ошибки/пусто, человекочитаемыми условиями и
  плановыми действиями (`RuleDryRunDrawer`); `prefers-reduced-motion` и
  контрастные состояния учтены.
- E2E: `e2e/crm-automation.spec.ts` (создание правила с condition +
  branch/delay/run_rule → dry-run → run → log, DnD и клавиатурная
  перестановка приоритета, URL-фильтры/поиск/сводка с повторным сбросом,
  компактные чипы сводки и паритет пагинации с `/contacts` (стили, порядок,
  page/perPage в URL, сброс на page=1, адаптивность),
  раскрытие условий/действий и префиксы «Демо», dry-run drawer, ручной
  запуск, подтверждение выключения/удаления, пустое/ошибочное состояние,
  мобильные карточки, адаптивные брейкпоинты 1280/1024/768/375, черновик,
  RBAC, динамические meta/action-types, 422, клавиатурный сценарий);
  `e2e/a11y.spec.ts` проверяет конструктор axe-core.

## Пользовательские поля (PR3)

- Настройки → CRM → «Дополнительные поля»
  (`features/custom-fields/ui/crm-custom-fields-tab.tsx`): одна таблица и
  редактор для включённых модулей — «Сделка», «Контакт», «Контрагент»
  (внутренние вкладки). Вкладка скрыта, если выключены все три модуля;
  выключенная сущность не показывается в переключателе. Мутации скрыты без
  `{deal,contact,counterparty}-custom-field/create|update|delete|reorder`
  (сама CRM-вкладка остаётся admin-only). Колонки: «название / код / тип /
  обязательность / видимость / порядок / записей / активность».
- Общие типы и API: `entities/custom-field.ts`,
  `features/custom-fields/api/custom-fields-api.ts`
  (`useCustomFieldsQuery(entityType, {includeArchived, enabled})` + CRUD/reorder,
  query keys `qk.customFields(entityType)`). Старые
  `entities/deal-custom-field.ts`, `features/deals/api/deal-custom-fields-api.ts`,
  `deal-custom-fields.ts`, `use-deal-custom-reference-data.ts` и UI-компоненты
  сделки оставлены обёртками с `entityType="deal"`.
- Создание/редактирование — общий `CustomFieldFormModal`: код стабильный слаг
  `^[a-z][a-z0-9_]*$`, после создания недоступен. Для `select`/`multiselect`
  редактируются опции `{value,label}`, для `reference` — белый список целей;
  значение по умолчанию проверяется по типу. `usageCount > 0` блокирует смену
  типа; `DELETE` используемого поля архивирует его, свободного — удаляет.
  `409` показывается у поля/тоста, `422` раскладывается по полям формы.
- Порядок меняется кнопками «выше/ниже» (без DnD), отправляется полный
  `fieldIds` в `POST /{entity}-custom-fields/reorder`. Архивные поля
  показываются чекбоксом «Показать архивные» (admin).
- Формы `features/contacts/ui/contact-form-modal.tsx`,
  `features/counterparties/ui/counterparty-form-modal.tsx` (создание) и
  `counterparty-edit-dialog.tsx` (редактирование) грузят только активные
  `show_in_form` определения при открытии и показывают секцию «Дополнительные
  поля». Контролы общие: все 11 типов, `money` — рубли в `MoneyInput`, в API
  копейки, `date`/`datetime`, `select`/`multiselect`, `reference`
  (`useCustomReferenceData`, неизвестный id — `#id`). При создании применяются
  `defaultValue`, обязательные поля проверяются локально; при редактировании
  отправляются заполненные/изменённые поля, а отсутствующее новое обязательное
  поле не блокирует несвязанное сохранение. Серверные `422
  customFields.<code>` мапятся на контролы.
- Карточки: сайдбар контакта (`ContactSidebar` → `ContactCustomFields`) и
  страница контрагента (`CustomFieldsCard`) показывают активные `show_in_card`
  поля; пустые необязательные скрыты, обязательные показывают «Не заполнено».
  Значения из `GET /contacts/{id}` без доступного определения (например, после
  импорта amoCRM, если поле архивировано или справочник недоступен роли)
  показываются с подписью из code (`client_segment` → «Client segment»,
  `amo_field_42` → «Поле amoCRM #42») и значением без угадывания типа;
  загрузка/ошибка определений не скрывает такие значения, у ошибки есть
  «Повторить». `GET /contacts` и `GET /counterparties` значений не отдают;
  `customFields` приходит только из детальной карточки, поэтому N+1 нет.
- Инвалидация: `qk.customFields(entityType)` + корневые ключи сущности
  (`contacts`/`contact`, `counterparties`/`counterparty`, `deals`/`deal`);
  дополнительно `qk.crmAutomationMeta`, где активные поля сделки и
  контрагента доступны как `custom.<code>`.
- E2E: `frontend/e2e/deal-custom-fields.spec.ts` (поля сделки,
  автоматизация, гейт модулей) и
  `frontend/e2e/contact-counterparty-custom-fields.spec.ts` (создание поля
  контакта/контрагента, значение в форме и карточке, money в копейках,
  скрытие сущности при выключенном модуле). Моки CRUD/значений — в
  `e2e/support/api-mock.ts`.

## Типы задач

- Настройки → Задачи (`features/tasks/ui/task-settings-tab.tsx`):
  `GET /task-types` (аддитивный `usageCount`), таблица «название / цвет /
  порядок / использований / активность». Создание и редактирование —
  `TaskTypeFormModal`, активация/выключение — `PATCH isActive`, удаление —
  `DELETE` с подтверждением и обработкой `409` (тип используется задачами).
  Мутации рендерятся только при `task-type/create|update|delete`; manager и
  accountant получают read-only. Вкладка «Задачи» скрывается при выключенном
  модуле `task`.
- В задаче тип опционален: `TaskTypeSelect` грузит `/task-types?active=true`
  и сохраняет уже назначенный неактивный тип отдельной опцией; бейдж
  `TaskTypeBadge` показывается в канбане, таблице и карточке. Фильтр доски —
  query `typeId`, значение `null` не отправляется.
- Мутации `tasks-api.ts` инвалидируют `['task-types']`, `['tasks']`,
  `['task-board']`, `['project-tasks']`, `['task']` (карточка) и
  `['task-controls']` (счётчики дашборда), поэтому `usageCount` и бейджи не
  остаются устаревшими.
- E2E: `frontend/e2e/task-types.spec.ts` (settings CRUD, 409, select/фильтр
  на странице задач); мок `/task-types` — in-memory в `e2e/support/api-mock.ts`.

### Рабочие пространства задач

- На `/tasks` селектор `tasks-workspace-select` (как воронка в сделках):
  первая опция «Мои задачи» (sentinel `mine`), далее общие пространства из
  `GET /task-workspaces`. Выбор хранится в Zustand `useTasksWorkspaceStore`
  (`finik.tasks.workspace`) и дублируется в hash `#/tasks?workspace=mine|{id}`
  (`navigateToTasks`); удалённое пространство откатывается на `mine`.
- «Мои задачи» запрашивает доску с `mine=assignee` (строго исполнитель, без
  `workspaceId`) — все задачи пользователя из всех пространств; этот режим
  всегда показывает таблицу (переключатель вида скрыт), т.к. у пространств
  свои наборы стадий. Конкретное пространство передаёт `workspaceId` и
  показывает канбан по его стадиям либо таблицу с колонкой «Стадия».
  Внутри активного выбора работают поиск, тип, юрлицо и экспорт.
- Создание: в диалоге поле «Пространство» (`task-create-workspace`),
  предзаполняется активным пространством, в «Моих задачах» — дефолтным;
  payload содержит `workspaceId`. В карточке задачи поле
  `task-workspace-select` меняет пространство через PATCH.
- Настройки → Задачи (`TaskSettingsTab`, `AppTabs` поверх TabProvider/TabList/Tab): подвкладки «Типы
  задач», «Пространства» и «Стадии». `TaskWorkspaceSettingsTab` — CRUD через
  `TaskWorkspaceFormModal` (включая селекты «Стадия завершения» и «Стадия
  отмены» для существующего пространства), колонки «название (с меткой по
  умолчанию) / описание / порядок / задач», удаление с `ConfirmDialog` и
  обработкой `409`; дефолтное пространство не имеет кнопки удаления. Мутации
  скрыты без `task-workspace/create|update|delete`, manager/accountant видят
  read-only.
- Инвалидация: `invalidateTaskLists` дополнительно сбрасывает
  `['task-workspaces']` (tasksCount/имена); мутации пространств обновляют
  `['task-workspaces']` и списки задач.
- E2E: `frontend/e2e/task-workspaces.spec.ts` (переключение селектора,
  «Мои задачи» только исполнитель, создание с активным/дефолтным
  пространством, CRUD настроек, 409, read-only manager); мок
  `/task-workspaces` — in-memory в `e2e/support/api-mock.ts`.

### Стадии задач

- Стадии принадлежат рабочему пространству: `GET /task-stages?workspaceId=`
  (`id`, `workspaceId`, `name`, `color`, `sortOrder`, `tasksCount`). У
  пространства есть `doneStageId`/`cancelledStageId`; базовые стадии
  «К выполнению / В работе / На проверке / Готово / Отменено» создаются
  миграцией и при создании нового пространства.
- `/tasks` при выбранном пространстве грузит стадии и рисует колонки
  канбана по ним (`TaskColumn` получает `stage`, а не legacy-статус).
  Колонки завершения/отмены скрыты по умолчанию и включаются чекбоксами
  `tasks-toggle-done` / `tasks-toggle-cancelled`; drag&drop отправляет
  `stageId`. В «Моих задачах» — таблица, колонка «Стадия» (`TaskStageBadge`).
- Диалог создания задачи (`task-create-dialog`) содержит селект «Стадия»
  (`task-stage`), зависящий от выбранного пространства; по умолчанию первая
  стадия. В карточке задачи (`pages/tasks/task-detail-page.tsx`) бейдж
  `task-status-badge` и селект `task-stage-select` меняют стадию через PATCH;
  смена пространства переносит на первую стадию нового пространства.
- Настройки → Задачи → «Стадии» (`TaskStageSettingsTab`): секции по
  пространствам, строки стадий с цветом, метками «завершение/отмена»,
  количеством задач, кнопками вверх/вниз, редактирования и удаления.
  `TaskStageFormModal` — название/цвет/порядок; создание/изменение/удаление
  и reorder доступны только при `task-stage/create|update|delete|reorder`,
  manager/accountant видят read-only. `409` (дубликат имени, используемая или
  последняя стадия) показывается через `notifyConflict`/`ConfirmDialog`.
- `TaskStageBadge` используется также в таблице задач, карточке проекта,
  ленте контакта, ленте сделки и подзадачах; подписи/цвета берутся из
  `task.stage`, legacy `TASK_STATUS_LABELS` остаются fallback для старых
  ответов без стадии.
- Инвалидация: мутации стадий сбрасывают `['task-stages']`,
  `['task-workspaces']`, `['task-board']` и списки задач.
- E2E: `frontend/e2e/task-stages.spec.ts` — CRUD/reorder/409 и read-only
  настроек, канбан по стадиям пространства, toggles done/cancelled, создание
  со стадией и смена стадии в карточке; мок `/task-stages` — in-memory в
  `e2e/support/api-mock.ts`.

### Композеры задач (PR3)

- Сделка: `pages/deals/deal-detail-page.tsx` отправляет `typeId` из
  `TaskTypeSelect` (`/task-types?active=true`), показывает `TaskTypeBadge` по
  `taskType` ленты. Новые задачи пишут в `description` только
  `Время: …` (`features/deals/lib/deal-task-composer.ts`); старые метки
  `Тип: …` читаются для отображения и не изменяются.
- Проект (`features/projects/ui/project-tasks-tab.tsx`): тип в форме создания
  и колонка «Тип» в таблице. Контакт (`features/contacts/ui/contact-feed.tsx`):
  `TaskTypeSelect` в композере и бейдж в списке. Подзадачи
  (`pages/tasks/task-detail-page.tsx`): тип в диалоге и бейдж в строке.
  Везде для новых задач доступны только активные типы; назначенный ранее
  неактивный тип остаётся видимым.
- CRM Automation: `create_task` принимает `taskTypeId`; форма действия строит
  поле автоматически из `paramsSchema`, метка — «Тип задачи». Backend
  проверяет существование и активность типа.
- «Настройки → Задачи» для manager/accountant: probe секции `settings`
  (`shared/lib/rbac.ts`) при 403 на `GET /settings` пробует `GET /task-types`;
  `SettingsPage` показывает таким ролям только вкладку «Задачи» и не рендерит
  остальные вкладки. Мутации типов по-прежнему скрыты без
  `task-type/create|update|delete`.
- Инвалидация после задач/типов: `task-board`, `project-tasks`, `tasks`
  (включая подзадачи), `task`, `task-controls`, `task-types`, `deal(s)` и
  `contact-tasks`/`contact-feed`.
- E2E: `frontend/e2e/task-types.spec.ts` — задача сделки с типом и бейджем,
  project/contact композеры, read-only настройки manager.

## Отсутствия (Absence)

- Роут `#/absences`, пункт «Персонал → Отсутствия» после «Сотрудники»;
  модуль `absence` (`frontendFeatures: ['absences']`), секция `absences`
  в `auth-store`/`shared/lib/rbac.ts`.
- Файлы: `entities/absence.ts`, `features/absences/api/absences-api.ts`,
  `model/absence-calendar.ts` (date-fns: диапазоны месяца/недели, индекс
  `employeeId:date`, русские заголовки) и `ui/*`. Страница-обёртка —
  `pages/absences/absences-page.tsx`.
- Subject отсутствия — сотрудник (`Absence.employeeId`/`employeeName`,
  `AbsencePayload.employeeId`), а не системный пользователь. Справочник для
  фильтров, формы и строк календаря — `GET /absences/employees`
  (`{employeeId, fullName, position, status}` из таблицы `employees`), поэтому
  доступны и сотрудники без учётной записи; `GET /users` страница не вызывает.
- Календарь: `GET /absences/calendar` отдаёт **каждый день** записи в
  диапазоне; матрица «сотрудники × дни» строится по индексу `employeeId:date`, блоки
  окрашиваются `color` типа, соседние дни одного absence не скругляются
  (`continuesLeft/Right`). Месяц — все дни месяца, неделя — 7 колонок с
  понедельника (`weekStartsOn: 1`). На `<=767px` матрица заменяется списком
  карточек (`useMediaQuery(MEDIA_MOBILE)`); строки и мобильные карточки
  подписаны `employeeName`.
- Клик по пустой ячейке открывает создание с этим сотрудником/датой, клик по
  блоку — редактирование. `AbsenceFormModal` шлёт `POST/PATCH /absences`,
  даты включительно; `startDate > endDate` блокируется на клиенте. При `409`
  `ABSENCE_OVERLAP` `http-client` разбирает нестандартный конверт
  `{error:{code,message,conflict}}` в `ApiError.details`, модалка показывает
  конфликтующие сотрудника, тип и даты.
- Права: `canManageAbsences` (admin/manager или `absence/create|update|delete`)
  показывает кнопки; accountant (`absence/index|calendar|employees`) видит
  календарь и модалку только для чтения. Фильтры — `typeId`/`employeeId` на
  клиенте (API календаря принимает только `from`/`to`).
- «Настройки → Отсутствия» — только admin (`canViewAbsenceSettings`);
  таблица типов с цветом, кодом, порядком, `usageCount`, активностью,
  стрелками reorder (`POST /absence-types/reorder`). Используемый тип нельзя
  удалить (`409`): `ConfirmDialog` переключается в режим «Архивировать»
  (`PATCH isActive=false`).
- `AbsenceFormModal`: сотрудник и тип отсутствия используют общий `FormSelect`
  (поиск, цветовая метка типа, inline-ошибки). В создании тип по умолчанию не
  выбирается: без типа/сотрудника показываются `validationState="invalid"` и
  ошибка, запрос не отправляется. В редактировании подставляется текущий тип,
  включая неактивный/отсутствующий в активном справочнике. Загрузка/ошибка/
  пустота типов отображаются в форме: «Нет доступных типов отсутствия» и
  «Настроить типы» только при `canViewAbsenceSettings` (admin, переход в
  `#/settings?tab=absences`), при ошибке — «Повторить» (`refetch`). Без прав
  редактирования контролы заблокированы с `Tooltip`-причиной. Ошибка API не
  сбрасывает введённые значения. Error типов не блокирует календарь (страница
  показывает ошибку в модалке, а не вместо всей страницы).
- Инвалидация: `['absences']` (список + календарь) и `['absence-types']`
  после любой мутации, чтобы `usageCount` и цвета не устаревали.

## Сотрудники: привязка системного пользователя

- Поле `employees.user_id` (nullable) и API `PUT /employees/{id}/user`
  (`{userId: number | null}`, admin-only). Список/карточка отдают `userId`,
  `userName`, `userEmail`; у непривязанного — `null`.
- `entities/employee.ts`: `userId: number | null`, `userName?`, `userEmail?`;
  `employeeFromApi` нормализует отсутствующий `userId` в `null`.
- `features/payroll/api/payroll-api.ts`: `useUpdateEmployeeUserMutation`
  инвалидирует `qk.employees` (и `qk.payroll`).
- `EmployeeFormModal` (create/edit; используется из списка и карточки):
  блок «Доступ в систему» только для admin и только в режиме редактирования.
  Нет привязки — кнопка «Привязать сотрудника» раскрывает Gravity `Select`
  пользователей; уже занятые другими сотрудниками пользователи задизейблены
  (список берётся из `useAllEmployeesQuery`). Есть привязка — имя/email,
  «Открыть профиль» (`UserViewModal` из `features/users/ui`), «Изменить
  привязку» и «Отвязать». Уволенному сотруднику назначать нельзя (кнопки
  привязки скрыты, показана подсказка), но «Открыть профиль» и «Отвязать»
  доступны.
- `GET /users` запрашивается через `useUsersQuery(enabled)` только когда
  admin открыл edit-модалку: у не-admin и в режиме создания запрос выключен.
- `EmployeesPage`: колонка «Пользователь» (`userName` или «—») и строка в
  мобильной карточке рендерятся только для admin; остальные роли колонку не
  видят.

## Сотрудники: список и карточка

- Список (`#/employees`) больше не содержит меню действий: первая ячейка —
  растянутая `a` на всю строку (`::after` + `inset: 0`), плюс `Table.onRowClick`
  с `isInteractiveRowClick`; у ссылки есть `aria-label` и видимый focus.
  Мобильная карточка ведёт в карточку ссылкой в заголовке. Под должностью
  muted-строкой показано подразделение (`departmentName`), отдельной колонки
  нет. Поиск, фильтр статуса, сортировка, пагинация и admin-колонка
  «Пользователь» сохранены.
- Карточка сотрудника — hash-маршрут `#/employees/{id}`
  (`employeeIdFromPath`, `currentEmployeeId`, `navigateToEmployee`), модуль
  `payroll`, секция `employees`; внешняя ссылка `/employees/{id}` —
  тонкий Next.js redirect на hash. Заголовок: инициалы, ФИО, должность и
  подразделение, семантический статус, дата увольнения (если уволен).
  Действия «Изменить», «Уволить» (danger-outline, `ConfirmDialog`) и
  «Удалить» в меню «…» (тоже с подтверждением); без права (`employee/update`,
  `employee/terminate`, `employee/delete`) кнопка disabled и обёрнута в
  `Tooltip` с «Недостаточно прав». Уволенному «Уволить» не показывается,
  статус в форме не редактируется.
- Секции карточки: «Личные данные» (ФИО, дата рождения, телефон, email,
  адрес), «Работа» (должность, подразделение, руководитель, приём,
  испытательный срок, занятость, график, статус), «Оплата труда» (оклад
  моноширинно справа, валюта, день выплаты, периодичность «Ежемесячно») и
  «История». Отсутствующие значения — muted «—». Desktop — две колонки,
  mobile — одна. Загрузка — skeleton, ошибка — `ErrorState` с повтором.
- История использует `useAuditLogsQuery({entityType:'employee',
  entityId:String(id), perPage:10})` и доступна только admin: для остальных
  ролей запрос выключен (`enabled=false`) и показана muted-подпись, чтобы не
  ловить 403 и не уводить на `#/forbidden`. Пустое состояние —
  «Изменений пока нет».
- `entities/employee.ts` расширен полями `phone`, `email`, `birthDate`,
  `managerId`, `managerName`, `employmentType`, `schedule`,
  `probationEndDate`, `address`, `departmentName`; `employeeFromApi`
  нормализует отсутствующие значения в `null`. `useEmployeeQuery(id)` и
  `qk.employee` инвалидируются после save/terminate/delete вместе со списком.
- Форма (`EmployeeFormModal`) добавляет телефон, email, дату рождения,
  руководителя (Select из `useAllEmployeesQuery`, без текущего сотрудника),
  занятость, график, испытательный срок и адрес. Валидация: email, телефон
  `+7XXXXXXXXXX`, дата рождения в прошлом, руководитель не сам сотрудник;
  обязательные поля помечены `*`, ошибки — под полями, сохранение блокируется
  на время запроса. Список руководителей ограничен первыми 200 сотрудниками.

## Штатное расписание (`#/staffing`)

- Страница (`pages/payroll/staffing-page.tsx`, `staffing-page.module.css`)
  собрана из `features/employee/ui/staffing/*`: общие фильтры, три карточки
  (покрытие на всю ширину, ниже должности и штатные единицы — две колонки на
  `>=1280px`, одна на меньших экранах), общий статус-бейдж, confirm-диалог и
  две Drawer-формы (`position-form-drawer.tsx`, `unit-form-drawer.tsx`).
  Заголовок содержит одну primary CTA: без должностей — «Добавить должность»,
  иначе — «Добавить единицу»; второе действие вторичной кнопкой. Логика
  фильтрации/сортировки/пагинации и форматирования (ставки `1,00`, оклады
  single/range, даты «С dd.mm.yyyy», статусы, 409 `usageCount`) вынесена в
  `features/employee/lib/staffing-view-model.ts`, RHF+Zod-схемы — в
  `staffing-form-schemas.ts`.
- URL-состояние (`q`, `positionId`, `departmentId`, `positionStatus`,
  `hasVacancy`, `unitStatus`, `unitEmployeeId`, `page`, `perPage`,
  `coverageSort`, `coverageOrder`) синхронизируется через `useHashFilters` с
  сохранением посторонних параметров; смена любого фильтра/поиска/размера
  страницы сбрасывает `page=1`. Поиск — debounce 300 мс. Счётчик активных
  фильтров и «Сбросить фильтры» (disabled при 0) есть у общих фильтров и у
  локальных фильтров единиц. Ответы API — полные массивы, поэтому фильтрация,
  сортировка покрытия и пагинация единиц (`DataPagination`: «Найдено: N»,
  20/50/100/200) выполняются на клиенте.
- Покрытие: сортируемая таблица `Должность / Подразделение / Единиц / Занято /
  Вакантно / Ставка` с `aria-sort`, липкой шапкой/первым столбцом, итоговой
  строкой (пересчёт по видимым строкам), семантическим бейджем при вакансиях и
  «Не указано» для пустого подразделения. Клик/Enter по строке (кнопка в
  первой ячейке) ставит `positionId` в URL, прокручивает к карточке единиц и
  подсвечивает выбранную строку/карточку; на `<=767px` — мобильные карточки.
  Пустые состояния различают первый запуск (CTA добавить должность) и пустую
  выдачу фильтров (сброс).
- Должности: колонки `Название / Код / Статус / Ставка / Оклад / Действия`,
  бейдж active/archive, ставка с tooltip, оклад одной суммой или диапазоном.
  Строка: редактирование, меню «Архивировать/Восстановить/Удалить» (danger);
  архив и удаление — через подтверждение. Drawer на desktop и fullscreen на
  mobile: RHF+Zod, название/код (формат `[A-Za-z0-9._-]{0,63}`), подразделение,
  ставка `0.01–99.99` (default `1.00`), оклад-маска рублей в копейки (новая
  должность пишет `min=max`, существующий диапазон показывает «от/до»).
  Ошибки показываются под полями по blur/submit; 409 дубликата кода мапится в
  поле кода, 422 `error_data` — в поля. При удалении 409 с `usageCount`
  открывается диалог с человеческим объяснением «N штатных единиц» и CTA
  «Архивировать» (если есть `staff-position/update`).
- Штатные единицы: локальные фильтры «Статус единицы» (занятые/вакантные) и
  сотрудник (debounce `/employees?search=`), меню/кнопки по правам. Строки
  показывают должность, сотрудника (batch-lookup `useAllEmployeesQuery` даёт
  ФИО + должность) или бейдж «Вакансия», ставку, оклад, дату «С …», статус
  «Занята/Вакантна/Освобождена». Действия: вакансия — «Закрыть вакансию»
  (та же форма редактирования) и «Удалить» с подтверждением; занятая — edit,
  «Освободить» с confirm и необязательной датой (default сегодня) и disabled
  «Удалить» с tooltip-объяснением. Форма: активная должность (searchable),
  сотрудник или опция «Вакансия» (searchable, `ФИО · должность`), дата начала
  (новая — не в прошлом, редактирование исторических разрешено), ставка по
  умолчанию из должности и предзаполненный редактируемый оклад; 409
  `employeeAlreadyAssigned` мапится в поле сотрудника, 422 — в поля;
  инвалидация units/positions/coverage идёт из мутаций `staffing-api.ts`.
- RBAC: `staffPositionRead/Create/Update/Delete`,
  `staffUnitRead/Create/Update/Delete/Release`, `staffingRead`; accountant
  видит страницу только для чтения (кнопки мутаций не рендерятся), manager и
  admin — по правам. Ошибки загрузки — отдельно по каждой карточке с повтором,
  загрузка — skeleton, успех/ошибки мутаций — тосты.
- Тесты: Vitest (`staffing-view-model.test.ts`,
  `staffing-form-schemas.test.ts`, `pages/payroll/staffing-page.test.tsx`),
  Playwright (`e2e/staffing.spec.ts`: покрытие/фильтры/URL, должности и 409,
  единицы/вакансии/освобождение, read-only бухгалтер, пагинация, мобильные
  карточки без горизонтальной прокрутки). E2E-моки `/staff-positions`,
  `/staff-units`, `/staffing/coverage`, `/departments` — в
  `e2e/support/api-mock.ts` (in-memory CRUD и 409/422).

## Иконки `@gravity-ui/icons`
Нет `User`, `Money`, `CalendarDown`, `UserExit`, `Buildings`, `Repeat`.
Использовать: `Person`, `Briefcase`, `Calendar`, `PersonXmark`, `Cube`,
`ClockArrowRotateLeft`, `Flag`, `Building`, `FileCheck`, `FileText`, `Users1`.
Проверять наличие файлом `node_modules/@gravity-ui/icons/<Name>.d.ts`.

## ГРАБЛИ (сводно)
| Грабля | Решение |
|---|---|
| `Table.onRowClick` + `DropdownMenu` | `isInteractiveRowClick(event)` из `shared/lib/table.ts` |
| `useForm defaultValues` в постоянно смонтированных модалках | `useEffect(() => form.reset(fromEntity(entity)), [open])` |
| `DatePicker` без `qa` | Оборачивать в `<div data-qa="…">` |
| Plain `<div>` не принимает `qa` | `data-qa="…"` |
| Диалоги и offcanvas | Только `AppDialog`/`ConfirmDialog`/`AppDrawer` из `shared/ui/app-dialog` на нативном `<dialog>`; Gravity `Dialog`/`Drawer`/`Sheet` не использовать |
| `TableColumnConfig` | Проп `template`, не `render` |
| `Label theme` | `'normal'`, `'default'` нет |
| `useQuery` не сужает `data` | `!query.data \|\| query.data.items.length === 0` |
| `kopecksToRubles()` → number | В `defaultValues` — `.toFixed(2).replace('.', ',')` |
| `Dialog.Footer` вне `<form>` | `formRef.current?.requestSubmit()` |
| Импорт картинок Next 16 | `next/image`, не `<img>` (eslint error) |
| `dynamic` в layout | `'force-dynamic'` обязателен (CSP + nonce) |
| Многострочный комментарий в TS | Закрывающий `*/` не обрезать `head -18` — иначе TS1109 |
| `useEffect` + `setState` синхронно | Избегать; в `bank-sync-modal` — перемонтирование через `key` |
| Отступы вложенных пунктов навигации | Библиотека рисует сама, свою CSS-индентацию не писать |
| Шеврон группы | Отдельной `<button>` нет — клик по заголовку сворачивает |
| Вкладки через `{tabs[activeTab!]}` | Без `key` теряют позицию |
| `Disclosure` свёрнутого содержимого | В DOM, но `getBoundingClientRect().height === 0`; клик по `button.g-disclosure__trigger` |
| `rowActions()` при `paid` начислении | Пустой `DropdownMenu` — пунктов нет |
| `Table` row-action «Изменить» в ФОТ | `paid` → пункт «Изменить период» |
| `react-hooks/incompatible-library` | Baseline warnings про RHF `watch()` — не ошибки |
| `useRestoreProjectMutation` | Неиспользуемый экспорт |
| `Amount` поля через `parseRublesInput` | Тип результата `Kopecks \| null` |
| `rows.reduce` по копейкам | Начинать с `0`, приводить `asKopecks(total)` |
| `AppTabItem.title` | `ReactNode`, для ariaLabel — `typeof === 'string'` |
| `errors.reduce` / `warnings` | При наличии поля с другим значением — `['data' => [...]]` |

## Vitest
- `vitest.config.mts`: `css: { postcss: {} }` (CSS-модули в тестах не обрабатываются),
  `test.server.deps.inline: [/@gravity-ui/]` (иначе «Unknown file extension ".css"»).
  Тесты ищутся и в `src/`, и в `packages/**`. Мёртвый Tailwind/Radix scaffold
  удалён, таблицы вкладок используют `AppTabs` в `shared/ui/app-tabs.tsx`.
- Полифиллы (matchMedia/ResizeObserver/scrollIntoView/pointer, `HTMLDialogElement.showModal()/close()`) — `src/test/setup.ts`.
- Обёртка ThemeProvider + QueryClientProvider (ретраи off) — `src/test/render.tsx`.
- jsdom под Bun в контейнере падает — гонять под Node (`frontend-test` на `node:22-slim`).
- Флейк transfer-теста автозаполнения курса — оборачивать авто-ассерты в `waitFor`.

## Стили и токены Gravity UI
- Брендинг задан полным набором `--g-color-base-brand*`, `selection`, `line-brand`,
  `text-brand*`, `text-link*` в `src/styles/brand.css` для тем `light`, `dark`,
  `light-hc` и `dark-hc`; не переопределяйте отдельные внутренние классы Gravity
  глобально в `globals.css`.
- Переключатель темы в `AppNavbar` (`navbar-theme-toggle`) меняет
  `ThemeProvider` между `light`/`dark`; выбор хранится в `localStorage`
  (`finik-theme`, `shared/lib/theme.ts`), поддерживается и `system`.
- Guardrail `node scripts/check-gravity-usage.mjs` (входит в `bun run lint` и CI)
  не даёт добавлять новые `:global(.g-*)`-переопределения и `!important` в CSS
  сверх allowlist `scripts/gravity-usage-baseline.json`; после очистки baseline
  обновляется через `node scripts/update-gravity-baseline.mjs`.
- Роуты приложения (`app/app-root.tsx`) лениво подгружаются через `next/dynamic`
  с `SectionLoader` fallback; статически остаются только login/error-страницы.
- `PageHeader` использует Gravity `Text`, заглушки ошибок — `Icon data=...`,
  `TableSkeleton` — `Skeleton`; таблицы стилизуются семантическими селекторами
  (`table th/td/tr`) вместо внутренних `.g-table__*`.
- `AppDialog.module.css` использует только семантические токены (`--g-color-sfx-*`,
  `--g-color-base-*`, `--g-color-line-*`, `--g-spacing-*`, `--g-border-radius-*`),
  а `AppTabs` построен на публичных `TabProvider/TabList/Tab`.
- Неиспользуемые shadcn/Radix-компоненты и Tailwind-конфиг удалены; стек UI —
  только установленные `@gravity-ui/*` и собственная обёртка в `src/finik/shared/ui`.

## Playwright
- `playwright.config.ts`: `testDir: './e2e'`, `fullyParallel`, `workers: CI?1:2`,
  `baseURL` из `E2E_BASE_URL` | > `http://localhost:80`.
- Весь `/finik-api/*` мокается ролезависимо (`e2e/support/api-mock.ts`
  `installApiMock(page, role, options)`): `DENIED_PREFIXES` по роли, 403 →
  `{status:'failed', error_message:'Forbidden'}`, `/auth/me` — roles, списки —
  конверт `{items,total,page,perPage,pages}`, отчёты — объектные формы.
- Селекторы — `data-qa`: `login-input`/`login-password`/`login-submit`,
  `navbar-profile`, `forbidden-page`, `transaction-*`, `transfer-*`,
  `invoices-table`, `products-table`, `report-method-select`,
  `dashboard-missing-rate` (+ `dashboard-missing-rate-fix`),
  `attachment-item`/`attachment-delete`/`attachments-dropzone`/
  `attachments-file-input`/`attachments-panel`/`attachments-list`,
  `pnl-report-warnings`/`cash-flow-report-warnings`/`balance-report-warnings`/
  `arap-report-warnings-<kind>`.
- Gravity `Select` перерисовывает пункты на hover → `option.click()` ловит
  «element was detached». Хелпер `selectGravityOption` — `click({ force: true })`
  + retry с Escape.
- Gravity `TextInput` data-qa на span-обёртке → заполнять `[data-qa="…"] input`.
- У страницы и модалки совпадают qa (transaction-wallet-select) — скоуп
  внутри `.g-dialog`.
- Пустые списки рендерят empty-state вместо таблицы — мокать 1 элемент.
- Hash-навигация: `page.goto(url)` с одним hash **не** вызывает client-side
  переход — менять через `page.evaluate(() => { location.hash = '#/section' })`.
- `waitForApiCall` — через `route.fallback()`, иначе запрос проглатывается.
- У `DatePicker` `qa` пропса нет — оборачивать в `<div data-qa>`.

## Сборка и деплой фронта
- `bun run build` — production (Next standalone), `bun run start` — сервер.
- Прокси к бэкенду — `rewrites()`, Swagger тоже проксируется (`/swagger`, `/swagger/json-url`, `/assets/*`).
- `.next*/` в `.gitignore` и `.next*/**` в `ignores` (`eslint.config.mjs`) —
  иначе прерванная сборка оставляет `.next.stale-rootfiles/` от root и lint даёт 640 errors.
- `@typescript-eslint/no-require-imports` отключён — `next.config.ts`
  подключает `next-pwa` через `require()` (CJS без типов).

## Отчёты (`#/reports`)
- Канонический URL вкладки — `#/reports?tab=pnl|cash|balance|trial-balance|receivables|payables|customers`;
  `useReportsViewState` (`src/finik/features/reports/model/reports-view-state.ts`) читает
  `tab/from/to/asOf/projectId/departmentId/method`, отдаёт приоритет URL и сохраняет
  вкладку в `localStorage` (`finik.reports.tab`). Недоступные по модулям/ролям вкладки
  скрыты; legacy-маршруты `/reports/receivables|payables` открываются через `initialTab`.
  URL-фильтры метода/подразделения синхронизируются с zustand-сторами, которые читают
  API-хуки отчётов; `resetFilters` сбрасывает их на базовые значения.
- Карточка фильтров (`ReportsFiltersCard`) объединяет период с пресетами
  «Месяц/Квартал/Год/Произвольный» (или дату на дату отчёта), поисковые селекторы
  проекта и подразделения (подразделение заблокировано, пока не выбрано юрлицо или
  проект), переключатель метода учёта и показывает счётчик активных фильтров, чипы
  активных значений с удалением и кнопку «Сбросить все»; на мобильных фильтры
  сворачиваются, а чипы остаются видимыми. Пустые состояния отчётов принимают
  действие сброса.
- P&L (`PnlSection` + `PnlCategoryTable`): KPI-карточки Доходы/Расходы/Прибыль и
  вторичные EBITDA/EBITDA margin с выравниванием сумм, `tabular-nums`, подписями
  отрицательных значений и tooltip-формулами, сворачиваемая методология, предупреждения;
  таблицы категорий с сортировкой (категория/сумма/доля), итоговой строкой,
  выделением «Без категории», экспортом CSV, показом всех категорий, пустыми
  состояниями и мобильным горизонтальным скроллом с закреплённой первой колонкой.
  При смене фильтров сохраняются предыдущие данные (`placeholderData`) и показывается
  индикатор «Обновление…».
- Клиенты (`CustomersSection` в `features/reports/ui/customers-section.tsx`): KPI-иерархия
  (Доходы/Прямые расходы/Маржа, Маржа %/Клиентов) с периодом, методом и tooltip-методологией;
  таблица рентабельности и когортная матрица LTV адаптивны — все колонки на ≥1280px,
  объединённые колонки на 768–1279px, карточки на ≤767px, без горизонтального скролла;
  сортировка, sticky-шапка, пагинация с диапазоном и экспорт CSV; график LTV и таблица
  когорт в одной карточке; состояния загрузки/ошибки/пустоты.
- AR/AP: KPI «Нам должны»/«Мы должны» с семантической подписью и датой, сортируемые
  таблицы с итоговой строкой, просрочкой и пустыми ячейками `—` с подсказкой, CSV с
  датой/фильтрами, переход к контрагенту и пагинация только при >1 странице.
- ОСВ: запрос `useTrialBalanceQuery(to, from, to, true, projectId)`; сортировка и
  закреплённая шапка, итоговая строка, отрицательное сальдо с пояснением и сноской,
  сворачиваемая методология, CSV с контекстом, пагинация с компактным счётчиком при
  одной странице; клик по строке открывает `AccountCardModal` в offcanvas `AppDialog`.
- `VatRetroModal` — offcanvas-панель: анализ, карточки предложений с чекбоксами,
  итоги НДС «до/после» (`computeVatRetroTotals`, округление как в бэкенде), липкий
  футер с причиной недоступности «Применить (N)», подтверждение закрытия при
  несохранённых изменениях; после применения — тост, инвалидация `['report']` и закрытие.
- Все модальные окна раздела — только `AppDialog variant="offcanvas"` (desktop 520–560px,
  на мобильном — на весь экран); offcanvas-диалоги имеют заголовок с подзаголовком-
  контекстом, прокручиваемое тело и закреплённый футер.

## Платёжный календарь (`#/payment-calendar`)

- Страница синхронизирует фильтры с hash-URL (`from`, `to`, `walletId`, `currency`):
  пресеты периода «Месяц / Квартал / Год», произвольный диапазон, поисковый выбор
  активного кошелька, базовая валюта при мультивалютных кошельках, счётчик активных
  фильтров и кнопка «Сбросить фильтры» (disabled без активных). На мобильном панель
  фильтров сворачивается.
- `GET /reports/payment-calendar` дополнительно возвращает аддитивный блок `meta`:
  `openingBalanceDate`, `actualBalance`, `actualBalanceDate`, `baseCurrency`,
  состав активных кошельков и `warnings`. Остаток на начало для периода, начинающегося
  сегодня или в прошлом, привязывается к фактическому балансу на сегодня; неактивные
  кошельки исключаются, валюты приводятся к базовой через `CurrencyService` с
  предупреждением при отсутствии курса. Плановые платежи фильтруются по периоду и
  открытым статусам, суммы приводятся к базовой валюте.
- KPI-карточки: «Остаток на начало» с датой и tooltip-составом, «Поступления»,
  «Платежи», «Остаток на конец» с бейджем «Прогноз»; суммы с `tabular-nums`,
  отрицательный остаток выделен. При расхождении фактического баланса и остатка
  показывается warning-callout с кнопкой «Пересчитать» (инвалидация и refetch
  прогноза, плановых платежей, балансов и операций).
- График остатка: подписи оси Y, легенда, точка кассового разрыва для отрицательных
  значений, tooltip по дню с четырьмя показателями; переключатель «График и таблица /
  График / Таблица», на мобильном график сворачивается. Таблица по дням: сортировка,
  закреплённая шапка, hover, суммы вправо, итоговая строка, переключатель «Показать
  все дни» (по умолчанию только дни с движениями; если движений нет — показываются
  все дни), пустое состояние, skeleton/error retry. В шапке — primary «Создать платёж»,
  secondary «Пересчитать» и «Экспорт» CSV (disabled с tooltip без данных).
- Блок «Плановые платежи» запрашивается за выбранный период и показывает таблицу с
  действиями (редактировать, оплатить, удалить с подтверждением). Нейтральное пустое
  состояние «Плановых платежей нет» с CTA «Создать платёж»; если платежи есть только
  вне периода — отдельное пояснение и действие возврата к текущему месяцу.
- В offcanvas-форме создания/редактирования планового платежа доступен необязательный
  выбор «Контрагент» (все контрагенты с поиском по названию/ИНН, вариант «Без
  контрагента»; при выключенном модуле контрагентов поле скрыто). Выбор сохраняется в
  `counterpartyId` через существующий `POST/PATCH /scheduled-payments`.

## Аудит (`#/audit`)

- Журнал событий сгруппирован по дням, с фильтрами, сводкой и деталями записи в
  offcanvas `AppDrawer` (`audit-detail-drawer`): на десктопе ширина `480–560px`,
  на планшете `min(560px, 80vw)`, на мобильном — full-screen sheet; шапка и футер
  закреплены, прокручивается только тело, контент не обрезается и не создаёт
  горизонтального скролла страницы.
- Шапка содержит заголовок «Событие аудита», «Запись #id» с кнопкой копирования,
  семантический бейдж действия и кнопку закрытия; дублирующая строка «Запись» из
  метаданных убрана. Секция «Основное» группирует сущность (ссылку на карточку
  при наличии маршрута и права), ID сущности с копированием, действие, пользователя
  (ФИО + email с ellipsis/tooltip и копированием) и дату/время.
- «Изменения» оформлены таблицей «Поле → Было → Стало» с закреплённой шапкой,
  счётчиком полей, раскрытием длинных значений, «Показать все» для длинных списков,
  code-блоком JSON с копированием, пустым состоянием «Изменений нет»; при загрузке
  полной записи показывается skeleton, при ошибке — alert с кнопкой «Повторить»
  и fallback-данными из журнала.
- Футер: «Скопировать ID», primary «Перейти к сущности» (disabled с tooltip-причиной
  при отсутствии маршрута или права) и «Закрыть». Копирование сопровождается тостами.
  Управление: `AppDialog`/`AppDrawer` — `role="dialog"`, `aria-modal`, focus trap,
  возврат фокуса, Escape, клик по backdrop и `prefers-reduced-motion`.

## Настройки (`#/settings`)

- Вкладки настроек сгруппированы в пять смысловых разделов: «Общее» (Системные,
  Зарплата, Модули, Валюты), «Интеграции» (Банки, Мессенджеры, CRM, 1С, DaData,
  Salebot, Bizon365, UIS Телефония, Wazzup), «Рабочие процессы» (Задачи,
  Отсутствия), «Документы» (Шаблоны документов, Нумерация документов) и
  «Безопасность».
- На десктопе (≥1024px) используется закреплённая левая навигация с группами,
  поиском и кнопкой сворачивания; состояние панели (`finik.settings.nav.collapsed`)
  и аккордеонов групп (`finik.settings.nav.groups`) хранится в `localStorage`.
  Шапка и поиск закреплены, прокручивается только список разделов; строки меню
  не сжимаются, длинные названия обрезаются по `ellipsis` с tooltip, счётчики
  групп не пересекаются с заголовками. В свёрнутом виде отображаются иконки групп
  с tooltip и popover со списком вкладок по клику; popover закрывается выбором,
  Escape или кликом вне меню, активная группа подсвечена. На планшете (768–1023px)
  панель свёрнута по умолчанию; на мобильном (<768px) меню открывается как
  offcanvas-drawer с закреплённой шапкой, прокручиваемым телом, overlay, закрытием
  по Escape/клику вне и контентом на всю ширину.
- Активная вкладка синхронизируется с `?tab=` и `localStorage`
  (`finik.settings.tab`), поддерживается алиас `?tab=document-templates` для
  «Шаблонов документов». Поиск ищет по названиям вкладок, групп, ключевым словам
  и метаданным настроек, подсвечивает совпадения и показывает пустое состояние с
  кнопкой «Сбросить поиск»; учитываются RBAC и включённые модули. Прямая ссылка
  раскрывает группу активной вкладки и прокручивает к ней; клавиатура поддерживает
  стрелки/Home/End/Enter/Escape. Для Wazzup, нумерации и интеграционных вкладок
  (Salebot, Bizon365, UIS, DaData, Мессенджеры, 1С) действует общий dirty-guard
  при переходе с несохранёнными изменениями.
- **Интеграционные вкладки** используют единые примитивы
  `features/settings/ui/integration-settings.tsx`: шапку с заголовком,
  подзаголовком и семантическим статусом «Настроено / Не настроено / Ошибка»,
  карточки секций с заголовком/описанием/действиями, сетку полей 2→1 колонки,
  `SecretField` (пароль с показом/скрытием, «Ключ сохранён», подсказка не менять
  сохранённый секрет), callout-предупреждения с действиями (фокус на поле),
  inline-результаты проверок, скелетоны/ошибки с повтором. UIS получил таблицу
  «Сотрудник → SIP-номер» с поиском и валидацией; Bizon365 — карточку
  «Синхронизация» с датой, статистикой и кнопкой по праву `bizon365/sync/webinars`;
  Salebot — общий Save шаблонов уведомлений с подсказкой переменных и маппинг
  этапов с empty-state CTA; DaData — подтверждение сброса URL к значениям по
  умолчанию; API-ключ обязателен для подсказок и обогащения, Secret нужен
  только для cleaner, пустые поля формы не стирают сохранённые секреты.
  API, маршруты и RBAC не изменялись.
- **Шаблоны документов**: заголовок с primary-действием «Загрузить шаблон»,
  карточка фильтров (поиск по названию с debounce, вид документа, статус),
  активные чипы со счётчиком и сбросом, состояние фильтров в URL. Загрузка всех
  страниц существующего API и клиентские поиск/сортировка/пагинация; таблица с
  закреплённой шапкой, семантическими бейджами, действиями скачивания,
  активации/деактивации, редактирования, замены файла и удаления с
  подтверждениями (для встроенных HTML-шаблонов доступны скачивание и
  переключение активности). Есть skeleton, ошибка с повтором, пустые состояния с
  CTA, тосты и мобильные карточки.
- **Плейсхолдеры** связаны с выбранным видом документа в фильтрах: подсказка о
  синтаксисе `{{document.number}}` и замене неизвестного ключа пустой строкой,
  поиск, копирование ключа с тостом и примером, сворачиваемые категории по
  пространствам имён, «Показать все» для длинных списков, состояния загрузки и
  ошибки. На десктопе каталог располагается сбоку, на узких экранах —
  сворачиваемым блоком под таблицей.

## Настройки → Шаблоны документов (HTML)

- В настройках шаблонов документов (`#/settings?tab=templates`) можно загружать
  DOCX/XLSX и HTML-шаблоны (`.html`, `.htm`); для HTML доступны условные секции
  `{{#key}}…{{/key}}` / `{{^key}}…{{/key}}` и плейсхолдеры каталога.
- Встроенные HTML-шаблоны счёта с QR и акта отображаются с бейджем «встроенный»,
  их можно скачивать, активировать и деактивировать через `PATCH /document-templates/{id}`;
  замена, редактирование и удаление для них скрыты.
- При ошибке 422 «шаблон не найден» документы и счета ведут в
  `#/settings?tab=templates` для выбора/активации шаблона.

- В форме юрлица на `#/legal-entities` можно загрузить подпись и печать
  (PNG/JPEG до 2 МБ) с предпросмотром и удалением; они сохраняются в
  `signature`/`stamp` юрлица.
- Чекбокс «Печать и подпись в документах» в «Настройках → Системные»
  (`documents.stamp_signature`, по умолчанию включён) включает подстановку
  загруженных подписи и печати выбранного юрлица через плейсхолдеры
  `document.signature`/`document.stamp` (а также `legal_entity.signature`/
  `legal_entity.stamp`) в счета и акты; при выключении или отсутствии
  изображений печать и подпись в PDF не выводятся.

## Счета (`#/invoices`) и нумерация документов
- Список счетов: фильтры синхронизированы с hash-URL (`q`, `kind`, `status`, `counterpartyId`,
  `from`, `to`, `sort`, `order`, `page`, `perPage`) через `useHashFilters` и
  `invoice-list-model`; поиск отправляется с debounce 300 мс. Карточка фильтров показывает
  счётчик активных, чипы с удалением, «Сбросить все» и пресеты периода; на мобильных
  фильтры сворачиваются, таблица заменяется карточками. Таблица поддерживает сортировку,
  выбор строк, массовые смену статуса/экспорт/удаление, компактные действия с учётом
  `invoice/*` прав и статусов, пагинацию с диапазоном «Показано X–Y из N».
- `GET /invoices` принимает `q`, `sort`, `order`; экспорт `GET /invoices/export` отдаёт CSV
  по текущим фильтрам или `ids`; `POST /invoices/bulk-status` (`sent`/`cancelled`) и
  `POST /invoices/bulk-delete` возвращают `{applied|deleted, skipped, errors}`.
- Карточка счёта `#/invoices/{id}` (`invoice-detail-page.tsx`): шапка с хлебными крошками,
  статусом, действиями по RBAC и меню «…» для отмены/удаления; меню «Документы» в шапке удалено.
  KPI-карточки «Сумма», «Оплачено», «Остаток», «Срок оплаты» с прогрессом оплаты (прогресс внутри
  «Оплачено») и подсветкой просрочки; при несохранённых позициях KPI показывает черновой итог и
  индикатор несохранённых изменений. На десктопе реквизиты и вкладки располагаются в двух колонках,
  на узких экранах — в одну.
  Позиции всегда видны в полноширинном блоке под KPI: заголовок «Позиции» и счётчик «Позиций: N ·
  Единиц: M», действия «Добавить позицию», «Добавить из каталога» и «Загрузить из сделки» (при
  `dealId`, с подтверждением перезаписи), таблица «Товар/услуга, Количество, Цена, Скидка, НДС,
  Сумма», удаление с подтверждением, скидка по строке и на счёт, блок «Итоги» (подытог, скидки, НДС,
  итого, оплачено, остаток) с правым выравниванием и `tabular-nums`; «Сохранить»/«Отменить»
  показываются только при несохранённых изменениях, автосохранения нет; пустое состояние с одной
  primary-кнопкой «Добавить позицию»; для оплаченных/отменённых/недоступных счетов позиции
  открываются только для чтения с пояснением. Уход со страницы при несохранённых позициях
  подтверждается.
  Вкладки: «Платежи» (по умолчанию), «Документы», «История»; активная вкладка хранится в URL `?tab=`,
  старые `?tab=positions`/`items` ведут на «Платежи», `?tab=attachments` — на «Документы».
  Объединённая вкладка «Документы» содержит единый блок «Сформированные документы»: таблицу
  документов реестра и связанных счетов-фактур с колонками «Документ», «Вид», «Дата», «Статус»,
  «Действия» (на мобильных — карточки), меню «Сформировать документ» с пунктами «Сформировать счёт»,
  «Сформировать акт», «Сформировать УПД», «Сформировать договор» и «Создать счёт-фактуру»,
  подтверждением повторного формирования и ссылкой «Шаблоны документов» в шапке; у документов и
  счетов-фактур доступны «Открыть» (счёт-фактура — read-only карточка просмотра) и «Скачать PDF»
  (все строки сформированных документов скачивают PDF через `GET /documents/{id}/pdf`, в том
  числе счёт и акт). Отдельные блоки «Печатные
  формы» и «Счета-фактуры» удалены; ниже — «Загруженные файлы» (`RoleAwareAttachmentsPanel` с
  drag-drop, явной кнопкой выбора файлов, статусами, повторной загрузкой и удалением); ошибка 422
  об отсутствии шаблона показывает баннер со ссылкой в `#/settings?tab=templates`. API, маршруты и
  RBAC не изменялись.
  В блоке реквизитов «Номер» и «Дата счёта» редактируются inline через существующий
  `PATCH /invoices/{id}`: Enter/blur/выбор даты сохраняют, Escape отменяет, ошибки показываются
  inline без потери ввода; копирование и кнопка «Изменить» сохранены, без прав или для
  оплаченного/отменённого счёта поля только для чтения. Список документов счёта загружается
  по `invoiceId`, поэтому смена номера не теряет связанные документы и обновляет их отображение.
  После сохранения счёта инвалидируются запросы `['documents']`/`['document']`, поэтому таблица и
  карточка документа показывают синхронизированную с датой счёта дату. Ручное редактирование
  документа (`PATCH /documents/{id}`) задаёт дату, которую показывают таблица/карточка и PDF
  (`GET /documents/{id}/pdf`); для связанных видов «Счёт»/«Акт» PDF использует бланк и реквизиты
  счёта, но дату документа, для вида «Счёт» — номер счёта, для акта — номер документа. Если при
  формировании/создании документа или счёта-фактуры из счёта дата не указана явно, она берётся из
  счёта.
  Для строки вида «Счёт» в колонке «Документ» отображается номер счёта (`invoice.number`), а не
  внутренний номер документа реестра; собственный номер документа вида «Счёт» генерируется
  независимо от нумерации счетов (`INV-YYYY-####`). На вкладке «Документы» сделки используется
  тот же общий блок для выбранного счёта сделки (при нескольких счетах — выбор счёта), поэтому
  сформированные из сделки документы сразу видны в `#/invoices/{id}?tab=documents`; загруженные
  и ранее сформированные файлы сделки сохранены.

- Скидки счёта и позиций хранятся в процентах 0..100 (`discountPercent`) и валидируются на
  backend/frontend; `GET /invoices/{id}` дополнительно отдаёт `subtotal`, `lineDiscountAmount`,
  `invoiceDiscountAmount`, `vatAmount`, `totalAmount` (= `amount`), позиции — `subtotal`,
  `discountAmount`, `netAmount`, `allocatedInvoiceDiscount`, `totalAmount`. Сумма к оплате не
  может быть меньше уже оплаченной (`422`).
- Настройки → «Нумерация документов»: `GET /document-numbering` отдаёт все типы
  `DocumentType` с текущими/дефолтными настройками и примером; `PUT /document-numbering/{type}`
  сохраняет шаблон (`{prefix}`, `{separator}`, `{year}`, `{yy}`, `{month}`, `{number}`),
  префикс, ширину 1–10, начальный номер, период сброса и разделитель; `DELETE` сбрасывает
  к дефолту. Изменения аудируются (`document_numbering`), существующие документы не
  перенумеровываются. Чтение доступно admin/manager/accountant, запись — только admin.
- Автонумерация применяется к новым документам при `enabled=true`: счёт/договор/счёт-фактура
  принимают номер необязательным и генерируют его при отсутствии; ручной номер сохраняется;
  форма счёта показывает авто-номер из настроек (`example`) вместо обязательного поля и не
  отправляет `number` при создании; в диалоге счёта из сделки номер подставляется так же.
  Если шаблон настроен, но `enabled=false`, форма показывает редактируемое поле с примером
  номера из настроек; при загрузке настроек номер недоступен до ответа API, при ошибке
  остаётся ручной ввод с подсказкой. В таблице «Нумерация документов» отображается отдельный
  статус «Автонумерация включена/выключена», а в панели настройки — предупреждение при
  сохранённом шаблоне с выключенным переключателем. Счётчики ведутся по
  `document_type + period_key` в `document_numbering_counters`; новый период начинается с
  `startNumber`. `DocumentFlow` использует настройку для `DocumentKind` при наличии
  соответствующего типа.

## Товары (`#/products`): поиск, фильтры и сортировка
- Страница `products-page.tsx` и панель `features/inventory/ui/product-filters-panel.tsx` синхронизируют состояние с hash-URL (`q`, `status`, `sku`, `article`, `code`, `barcode`, `warehouseId`, `inStock`, `quantityFrom/To`, `costFrom/To`, `saleFrom/To`, `vatEnabled`, `vatRate`, `unit`, `trackingType`, `folderId`, `isWeighted`, `isSerialTrackable`, `writeOffStock`, `minStockState`, `sort`, `order`, `page`, `perPage`).
- Глобальный поиск с debounce 300 мс ищет по названию, SKU, артикулу, коду, артикулу поставщика и штрихкодам; несколько слов объединяются по AND (включая слова `активен`/`архив`), совпадения подсвечиваются. Фильтры работают только с реальными полями товара; диапазоны количеств/цен валидируются (`from <= to`), цены вводятся в рублях с маской и отправляются в копейках.
- Активные фильтры показываются чипами с удалением, счётчиком и кнопкой «Сбросить все» (неактивна без фильтров); на мобильных панель фильтров сворачивается, чипы остаются видимыми. Серверная сортировка по названию, SKU, количеству, себестоимости, цене продажи, НДС и статусу, пагинация с диапазоном, раздельные пустые состояния «Товаров пока нет» и «Ничего не найдено» с действием сброса, skeleton/ошибка с повтором. Кнопка «Принять товар» ведёт на `#/stock/receipts/new` и блокируется с пояснением без прав.
- `GET /products/filter-options` поставляет справочники единиц, папок, складов и типов маркировки; `GET /products/next-sku` возвращает следующий свободный SKU из нумерации без расхода счётчика.
- `ProductFormModal` (offcanvas и модальное окно): поля сгруппированы в единую сетку — SKU/единица, артикул/код, мин. остаток/склад, количество/себестоимость, цена продажи/НДС/тип маркировки; наименование и описание занимают всю ширину (описание — `TextArea`, отдельная строка). Чекбоксы настроек учёта — в две колонки. Валидация: обязательные SKU/наименование, неотрицательные себестоимость и цена продажи, НДС числом 0..100 (0 допустим); ошибки показываются под полями и в сводке `role=alert` с фокусом на первом невалидном поле, серверные ошибки SKU маппятся в форму. При несохранённых изменениях закрытие (Esc, backdrop, «Отмена») требует подтверждения; для inline-создания из приёмки действует `zeroCostDefaults`.

## Поступление товаров (`#/stock/receipts`)
- Рабочая область приёмки: на десктопе ≥1280px блок «Позиции приёмки» занимает 80% ширины, а блок итогов — 20% в одной строке (`minmax(0, 8fr) minmax(0, 2fr)`) с единым gap и выравниванием по верху; «Документы» расположены ниже отдельной строкой на 100% ширины. Поля «Номер приёмки», «Дата», «Склад» и «Поставщик» в блоке «Основные данные» выстроены в одну строку по 25% (`repeat(4, minmax(0, 1fr))`).
  На ≤1279px и мобильных — одна колонка: сначала позиции и итоги, затем документы. В левой колонке строка позиции
  использует компактную двухрядную сетку с подписями над полями, суммы выровнены вправо (`tabular-nums`), блок итогов
  занимает всю ширину колонки; sticky-панель действий не перекрывает итоги и документы благодаря нижнему отступу.

- Маршруты `#/stock/receipts` (список), `#/stock/receipts/new` (новая приёмка) и `#/stock/receipts/{id}` (черновик/проведённая приёмка); входы с `/products` («Принять товар»), `/stock` и пункта навигации «Приёмки». Список: hash-фильтры (поиск, статус, склад, даты), сортировка, пагинация, мобильные карточки, пустые/ошибочные состояния, экспорт CSV.
- Форма приёмки: автономер из `GET /stock/receipts/next-number` (можно изменить вручную), дата, поисковый выбор склада и необязательного контрагента, комментарий; многострочная таблица товаров с поиском существующего товара или созданием нового в существующем `ProductFormModal` (авто SKU из `/products/next-sku`, режим `zeroCostDefaults`: себестоимость и цена продажи нового товара по умолчанию `0,00`, пустые поля сохраняются как `0`), количеством, себестоимостью без НДС, НДС, суммой, серией/сроком годности для отслеживаемых товаров; проверка дублей с объединением, удаление строки с подтверждением; пустой список позиций показывает EmptyState с CTA «Добавить позицию», итоги вынесены в отдельный блок и выровнены вправо (`tabular-nums`), «Провести приёмку» блокируется при ошибках валидации с tooltip-причиной, ошибки сохранения/проведения показывают кнопку повтора.
- Действия: «Сохранить черновик», «Провести приёмку» (подтверждение с итогами; `POST /stock/receipts/{id}/post` идемпотентен), «Отмена»/удаление черновика; предупреждение о несохранённых изменениях при уходе. Проведённая приёмка открывается только для просмотра. Блок документов: drag-and-drop и явная кнопка «Выбрать файлы», множественная загрузка (PDF, JPG/JPEG, PNG, XLSX, DOCX до 10 МБ) с читаемым ограничением, выбор типа документа, статусы загрузки/ошибки с повтором, действия «Просмотреть»/«Скачать» и удаление с подтверждением; для новых приёмок файлы поддерживают отложенную загрузку после сохранения черновика. Заголовок формы показывает статус-бейдж рядом с названием, вторичная кнопка «К списку» вынесена вправо.
- Права: создание/редактирование/проведение/файлы — по праву создания складских движений (admin/manager), только чтение и экспорт/скачивание — accountant. Кнопки мутаций скрыты/заблокированы с пояснением без прав.

## Диалоговые окна (AppDialog)
- Единый компонент: `frontend/src/finik/shared/ui/app-dialog/` (`AppDialog`, `ConfirmDialog`, `AppDrawer`, `useDialog`, совместимый `Dialog`).
- Внутри — нативный `<dialog>`: открытие только `showModal()`, закрытие `close()`; фокус-трап, top-layer, `Esc`, `aria-modal`, возврат фокуса на триггер и блокировка scroll lock — нативные/в компоненте.
- `AppDialog`: `open`, `onClose`, `title`, `subtitle`, `children`, `footer`, `size` (`s/m/l/sm/md/lg/fullscreen`), `width`, `variant` (`modal | offcanvas`), `placement`, `preventClose`, `disableEscapeKeyDown`, `disableOutsideClick`, `initialFocus`, `returnFocus`, `qa` (→ `data-qa`).
- `AppDrawer` / `variant="offcanvas"` — боковые панели (бывшие Gravity `Drawer` и мобильное меню `app-shell`).
- `ConfirmDialog` — замена `window.confirm` и Gravity-подтверждений; `qa` по умолчанию `confirm-dialog`.
- `useDialog()` — локальное состояние `open/openDialog/closeDialog/toggleDialog`.
- `AppDialog` оборачивает содержимое в Gravity `PortalProvider` с контейнером
  `dialogRef`: попапы `Select`/`Tooltip` монтируются прямыми потомками
  нативного `<dialog>` (top layer) вне `.surface` с `overflow: hidden`.
  Глобальный перехват `Escape` в `AppDialog` не закрывает диалог, пока внутри
  открыт попап (`aria-haspopup` + `aria-expanded="true"`): первый `Escape`
  закрывает список, второй — диалог.
- `FormSelect` (`shared/ui/form-select.tsx`) — единая обёртка Gravity `Select`
  для форм: controlled-значение `string | null`, опции с цветовой меткой и
  `text` для фильтрации, `validationState="invalid"`/`errorMessage`,
  `feedback`, а для `disabled` с `disabledReason` — `Tooltip` с пояснением.
- `Dialog.Header/Body/Footer` сохранены как совместимая обёртка для существующих форм; внутри всё равно нативный `<dialog>`.
- Полный реестр мигрированных окон и правила использования: `docs/dialogs-audit.md` (копия для фронта: `frontend/docs/dialogs-audit.md`).
- Popover-панели колонок/фильтров остаются немодальными (`Popover`), на `<dialog>` не переводятся.
- В `frontend/src/finik` и `packages` запрещены `window.confirm/alert/prompt` и Gravity `Dialog/Drawer/Sheet` для модалок; проверяется линтом/ревью и тестами.


## Детальная страница товара
- Маршрут `#/products/{id}` (`product-detail-page.tsx`), переход из списка товаров.
- Данные: `GET /products/{id}`, `GET /inventory/stock?productId=`, `GET /inventory/movements?productId=`.
- Редактирование/удаление — через `ProductFormModal variant="offcanvas"` и `ConfirmDialog`.
- В `ProductFormModal` есть выбор склада и поле «Количество товара»; изменение количества сохраняется движениями `enter`/`inventory`.
- В форме сделки добавлен выбор склада списания; при переходе в `won` backend списывает товарные позиции, при возврате — `sales_return`.

- Флаг товара «Списывать со склада» (`writeOffStock`) отключает списание при реализации сделки и разрешает дробное количество для цифровых товаров.
- Себестоимость товара в форме — «Себестоимость (учётная)» с пояснением: пустое поле сохраняется как `null` («не задана»), `0` — явный ноль, отрицательные значения блокируются с ошибкой. При изменении себестоимости у товара с остатками или движениями показывается предупреждение, что исторические приходы с явной ценой автоматически не меняются. При создании товара из приёмки (`zeroCostDefaults`) себестоимость и цена продажи по умолчанию равны `0,00`, а очищенные поля сохраняются как `0`. Поле «Описание» — отдельная полноширинная строка с `TextArea` (`minRows=3`).
- Страница `#/stock`: вкладки «Остатки» и «Оценка» показывают справа колонки «Себестоимость» и «Стоимость остатка» (`tabular-nums`) с tooltip методологии (`product_cost` — учётная себестоимость для остатка без приходов, `moving_average` — средневзвешенная по приходам). Если себестоимость не задана — состояние «Себестоимость не задана» и ссылка «Заполнить» в карточку товара (`#/products/{id}`), итоговая стоимость — «—»; явный ноль отображается как `0,00 ₽`. Кнопка «Пересчитать стоимость остатков» (при праве создания движений) сначала выполняет `POST /stock/recalculate-valuation` с `dryRun`, показывает подтверждение с количеством затронутых позиций/движений и только затем применяет пересчёт с тостом; при отсутствии изменений сообщает «Пересчёт не требуется». На вкладке оценки выводится предупреждение о количестве позиций без себестоимости; на мобильных — карточки с теми же показателями и действиями.


## Карточка контрагента: редизайн и банковские реквизиты

Страница `#/counterparties/{id}` построена по схеме «компактная шапка →
карточка реквизитов → вкладки». В шапке одна primary-кнопка («Редактировать»
или «Акт сверки» при отсутствии права редактирования) и меню «…» с
действиями «Акт сверки», «Обогатить из DaData», «Перезаписать» (при праве
настроек) и «В архив»; действия скрываются по RBAC (`counterparty/update`,
`counterparty/delete`, `counterparty/enrich`,
`counterparty/reconciliation-statement`). «Удалить» в UI не дублирует
soft-delete «В архив».

Вкладки синхронизированы с `?tab=` (история браузера, fallback на
`transactions`, недоступные по модулям/правам вкладки нормализуются).
Карточка реквизитов содержит секции «Идентификация», «Адреса»,
«Руководитель и контакты» (включая должность и основание полномочий),
«Условия работы» и «Банковские реквизиты»: список карточек с бейджем
«По умолчанию», копированием, действиями изменить/сделать по умолчанию/
удалить (с подтверждением), диалогом добавления со строгой валидацией
БИК 9 цифр и счетов 20 цифр, состояниями загрузки/ошибки/пустоты и CTA по
праву `counterparty/requisite-create`. Старые одиночные банковские поля
убраны из форм создания/редактирования; legacy-данные показываются только
как fallback.

Вкладка «Операции» получила сортировку, закреплённую шапку таблицы,
пагинацию, итоги в копейках, экспорт CSV и мобильные карточки. В формах
счетов, договоров и документов добавлен выбор реквизитов контрагента
(`CounterpartyRequisiteSelect`, «По умолчанию» = `null`), сбрасываемый при
смене контрагента. Проверки доступны в Vitest и Playwright; для узких
экранов используются карточки без горизонтального скролла.
