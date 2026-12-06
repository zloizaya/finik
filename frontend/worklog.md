# Finik Frontend — Worklog

Общий worklog для всех агентов. Каждый агент ОБЯЗАН читать этот файл перед работой и дописывать секцию после завершения.

---
Task ID: 1
Agent: main (orchestrator)
Task: Планирование, установка пакетов, схема БД, мок-бэкенд по контракту API.md, фундамент фронтенда.

Work Log:
- Изучен upload/API.md (полный контракт: envelope {status, data?, error_message?, error_data?}, коды 401/403/404/409/422, деньги в копейках, даты Y-m-d).
- Установлены пакеты: @gravity-ui/uikit@7.49.0, @gravity-ui/icons@2.22.0, @gravity-ui/date-utils@2.7.2, @gravity-ui/date-components@4.1.0, @gravity-ui/navigation@6.6.0, @gravity-ui/charts@1.59.1, @gravity-ui/table@1.21.1.
- Проверены API пакетов: charts → `Chart` с data={series:{data:[...]}}; table → useTable + enableExpanding + getSubRows + TreeExpandableCell; navigation v6 → AsideHeader с menuItems/renderFooter (footerItems нет); uikit toaster → только .add (обёртка success/error нужна).
- Решение по окружению: SPA живёт на единственном маршруте `/` (hash-роутинг), мок-бэкенд — Next.js API routes `/api/...` (точное повторение контракта API.md), Prisma/SQLite.

Stage Summary:
- ВАЖНО (пивот от пользователя): пишем ТОЛЬКО фронтенд. Готовый бэкенд существует отдельно. Мок-бэкенд/сид/схема Prisma удалены (src/server, prisma/seed.ts, schema восстановлена). БД и сиды НЕ нужны.
- API-база: `NEXT_PUBLIC_API_URL` (прямой URL) или по умолчанию same-origin прокси `/finik-api` → `FINIK_API_URL` (server env, дефолт `http://localhost:8080`). Прокси в next.config.ts rewrites — решает CORS и запрещённый хардкод.
- Бэкенд в песочнице на :8080 не отвечает — превью проверяю на рендер/гварды/обработку ошибок; полный golden path проверит пользователь у себя с бэкендом.
- Фронтенд-фундамент: src/finik/** (app, pages, features, entities, shared), brand.css #2563EB, CSS Modules, ноль inline-стилей.
- RBAC-гранты фронтенда: probing-запросы секций (универсальный fallback, т.к. контракт не отдаёт роли текущего пользователя; 422 трактуем как «доступ есть» для export). README опишет.
- Проверены API пакетов: charts → `Chart` c data={series:{data:[{type:'bar-x'|'line', name, data:[{x,y}]}]}}; table → useTable({columns,data,enableExpanding,getSubRows}) + TreeExpandableCell; navigation v6 → AsideHeader menuItems/renderFooter (footerItems нет); uikit toaster → только .add/.update/.remove (обёртка success/error обязательна).

---
Task ID: 2
Agent: main (orchestrator)
Task: Фундамент фронтенда: API-клиент, RBAC, auth, шелл, роутер, эталонная фича «Кошельки».

Work Log:
- Пакеты Gravity: uikit 7.49.0, icons 2.22.0, date-utils 2.7.2, date-components 4.1.0, navigation 6.6.0, charts 1.59.1, table 1.21.1. Установлены bun add.
- next.config.ts: rewrites `/finik-api/:path*` → `FINIK_API_URL` (default http://localhost:8080). API_BASE в env.ts = NEXT_PUBLIC_API_URL ?? '/finik-api'.
- shared/api/http-client.ts: envelope {status,data?,error_message?,error_data?}, ApiError(status,message,errorData), 401 → событие finik:unauthorized, 403 → finik:forbidden (silentForbidden для проб), apiDownload (Content-Disposition).
- shared/lib: money.ts (брендированный Kopecks, parseRublesInput строгий, formatKopecks), date.ts (toApiDate/fromApiDate/formatDateRu/currentMonthRange/lastMonthsRanges), toasts.ts (notifySuccess/Error/Conflict), rbac.ts (SECTIONS + probeAllSections: probing GET по секциям, 422=разрешено), form.ts (applyServerErrors в RHF).
- features/auth: auth-store (zustand, токен в localStorage 'finik.auth.token', grants по секциям, checking), auth-api (useLoginMutation → токен → /auth/me → probeAllSections; useLogoutMutation; useMeQuery).
- app/: providers.tsx (ThemeProvider light + configure ru + QueryClient + ToasterComponent), router.tsx (hash-роутер, RouteName, navigate/replaceRoute), app-shell.tsx (AsideHeader: menuItems по grants (недоступные НЕ рендерятся), renderFooter: Swagger-ссылка + Выйти), app-root.tsx (mounted-гейт, boot: /auth/me + probes, RequirePermission: grant undefined → Loader, false → redirect #/forbidden).
- pages/: login (RHF+zod, standardSchemaResolver, validationState/ errorMessage), errors/forbidden, errors/not-found.
- ЭТАЛОННАЯ ФИЧА «Кошельки»: features/wallets/api/wallet-api.ts (все эндпоинты + инвалидации), features/wallets/ui/wallet-form-modal.tsx (Modal+RHF, create: name/currency/isActive, edit: rename), pages/wallets/wallets-page.tsx (uikit Table, TableColumn, DropdownMenu row actions, Label статусы, баланс через useWalletBalanceQuery per row, ConfirmDialog, 409 → notifyConflict).
- entities/: wallet, category (+buildCategoryTree, collectDescendantIds), transaction (+transactionFromApi), transaction-filters (toApiParams: from/to только вместе), budget (+budgetUsage), report (мапперы), setting, rbac.
- Все API-хуки фич написаны: features/{categories,transactions,budgets,reports,settings,rbac,export}/api/*.ts. Ключи запросов: shared/api/query-keys.ts (qk.*).
- Исправлен экспорт резолвера: standardSchemaResolver из '@hookform/resolvers/standard-schema'.
- Layout: gravity fonts/styles + src/styles/brand.css (#2563EB бренд-токены) + globals.css; lang="ru"; page.tsx рендерит FinikProviders → FinikApp.

Stage Summary:
- ГОТОВО: вся инфраструктура, auth, кошельки, роутинг, RBAC-гварды, api-хуки всех фич.
- ПАТТЕРН ДЛЯ СТРАНИЦ см. pages/wallets/wallets-page.tsx: PageHeader + ContentCard + Table/PlaceholderContainer + SectionLoader/ErrorState + ConfirmDialog + notifyXxx + CSS module рядом, inline-стили ЗАПРЕЩЕНЫ.
- ПАТТЕРН МОДАЛОК см. features/wallets/ui/wallet-form-modal.tsx (Modal + RHF + standardSchemaResolver + applyServerErrors).
- Запрещено: inline-стили, другие UI-библиотеки, самописные базовые компоненты, any, темная тема.

---
Task ID: 4-e
Agent: general-purpose
Task: Страница «Дашборд» (карточки, график @gravity-ui/charts, кошельки, последние транзакции, бюджеты)

Work Log:
- Прочитан worklog (Tasks 1–2), эталон pages/wallets/wallets-page.tsx, shared/ui (PageHeader, ContentCard, EmptyState, ErrorState, SectionLoader), api-хуки reports/wallets/budgets/transactions, entities (transaction, transaction-filters, budget, report), router (navigate), API.md (разделы Wallet, Budget, Report), доки @gravity-ui/charts (INDEX, get-started, axis-types, axis-labels + d.ts: ChartData/ChartXAxis/BarXSeries/ChartLegend).
- Создан pages/dashboard/dashboard-page.tsx ('use client', export function DashboardPage): 
  1) statGrid из 4 карточек: Доходы/Расходы/Прибыль (P&L текущего месяца, currentMonthRange → useIncomeStatementQuery; tone success/danger, прибыль по знаку) и Активы (useBalanceSheetQuery(today)); одинаковые запросы дедуплицируются TanStack Query (3 вызова → 1 запрос); падение карточки (напр. 403 у accountant) → значение «—» + подпись «Недоступно», страницу не роняет.
  2) График «Доходы и расходы по месяцам»: ВЫБРАН ВАРИАНТ ЕДИНОГО ЗАПРОСА useTransactionsQuery(EMPTY_TRANSACTION_FILTERS) с клиентской агрегацией по месяцам (date.slice(0,7), окно lastMonthsRanges(6)); Chart (bar-x × 2: Доходы #2563eb, Расходы #ff3d64), xAxis type 'category' с categories = label месяцев (docs/guides/axes/axis-types.md — категориальный x поддержан нативно, отдельная строка месяцев не нужна); контейнер .chartContainer height 280px; isLoading → SectionLoader, isError → ErrorState+retry.
  3) Кошельки: список строк (имя + Label валюты + баланс через useWalletBalanceQuery в WalletRow; неактивные → Label theme="clear" «Неактивен»), пусто → EmptyState.
  4) Последние 10 транзакций: сортировка date desc, id desc → slice 10; uikit Table (Дата/Тип/Сумма/Категория/Контрагент), formatSignedKopecks + цветовые классы income/expense/transfer; кнопка «Все транзакции» → navigate('transactions').
  5) Бюджеты: useBudgetsQuery; пусто → блок скрыт (null); мини-карточки в .budgetRow с Progress (useBudgetUsageQuery в BudgetCard), spent/limit/percent, thresholdExceeded → красная рамка (.budgetCardExceeded через --g-card-border-color: var(--g-color-line-danger)), usage недоступен → «Недоступно».
- Все qa присвоены: dashboard-stat-{income,expense,profit,assets}, dashboard-chart, dashboard-wallets, dashboard-recent-transactions (+dashboard-recent-transactions-table), dashboard-budgets.
- Создан dashboard-page.module.css: .page, .statGrid (repeat(auto-fit, minmax(220px,1fr)), gap 16px), .statCard, span.statValue (font-size 22px, tabular-nums), .statValueSuccess/.statValueDanger, .sectionCard/.sectionBody/.sectionHeader, .chartContainer (280px), .walletList/.walletRow/.walletMeta/.walletBalance, .tableWrapper, .amount{Income,Expense,Transfer}, .budgetRow/.budgetCard/.budgetCardExceeded. Inline-стилей нет.
- Проверки: scoped tsc (tsconfig extends проекта, include только dashboard-page.tsx + next-env.d.ts) — 0 ошибок в моём файле; eslint — 0 ошибок. Чужие файлы не менялись.

Stage Summary:
- ФАЙЛЫ: src/finik/pages/dashboard/dashboard-page.tsx, src/finik/pages/dashboard/dashboard-page.module.css (только эти два).
- График: единый useTransactionsQuery + клиентская агрегация по 6 месяцам (вариант 2 из ТЗ), Chart bar-x × 2 с категориальной осью X (labels из lastMonthsRanges), легенда снизу, lang="ru".
- ВАЖНО (найденные баги в чужих файлах — владелец должен починить, я не трогал):
  1) shared/lib/date.ts formatDateRu/fromApiDate: dateTime(value, API_DATE_FORMAT) — неверная сигнатура (позиционные аргументы), date-utils ждёт объект dateTime({input, format}); runtime-эффект: любая дата парсится как «сейчас» (проверено: dateTime('2026-01-15','YYYY-MM-DD').format → 20.09.2026). Поэтому на дашборде ЛОКАЛЬНАЯ formatDateRu с корректным объектным вызовом; при фиксе date.ts можно заменить на shared.
  2) uikit 7.49: экспорт TableColumn НЕ существует (TableColumnConfig); у колонок нет поля accessor (только id/name/template/align/...) — wallets-page.tsx использует обе несуществующие сущности (tsc падает).
  3) uikit 7.49: у Label цветовой проп — theme ('success'|'danger'|'info'|'clear'|...), а type — 'default'|'copy'|'close'|'info'; wallets-page.tsx использует type="success"/"clear" (не типа safety). На дашборде использую theme.
  4) shared/ui/shared-ui.tsx: PlaceholderContainer в этой версии принимает actions (массив/элемент), а не action → EmptyState action и ErrorState onRetry («Повторить») сейчас НЕ рендерятся; Loader не принимает children (подпись «Загрузка…» не видна); Box без пропа display. Это системно влияет на все страницы — нужен фикс в shared-ui.
- Локаль месяцев: uikit configure({lang:'ru'}) НЕ конфигурирует @gravity-ui/date-utils → label в lastMonthsRanges сейчас англ. ('Jan 2026'); подписи оси X берутся из shared lastMonthsRanges для консистентности; если настроить ru-локаль date-utils глобально — ось станет русской без правок страницы.


---
Task ID: 4-b
Agent: general-purpose
Task: Страница «Транзакции» (фильтры, CRUD, переводы, смена категории)

Work Log:
- Изучен worklog (Task 1–2), эталоны: wallets-page, wallet-form-modal, shared/ui, transaction-api, entities (transaction/transaction-filters/wallet/category), shared/lib (money/date/form/toasts), API.md раздел Transaction.
- Сверил фактические типы установленных пакетов (uikit 7.49.0, date-components 4.1.0, zod 4.3.5) с паттернами эталона — нашёл расхождения и в своём коде использовал корректные API (см. Stage Summary).
- Страница: PageHeader с кнопками «Доход»/«Расход»/«Перевод»; FilterBar: Select кошелька («Все кошельки»), Select типа (all/income/expense; переводы фильтруются сервером только при явном type), RangeDatePicker (@gravity-ui/date-components, value RangeValue<DateTime>|null → toApiDate, дефолт не задан), TextInput поиска (client-side, description/counterparty, lowercased includes, min-width 220px).
- Фильтры: useMemo({...EMPTY_TRANSACTION_FILTERS, walletId, type, from, to}) → useTransactionsQuery; поиск сознательно НЕ входит в apiFilters (иначе query key менялся бы на каждый символ). Сортировка: дата desc, затем id desc.
- Таблица TableColumnConfig<Transaction>: Дата (formatDateRu), Тип (Label xs: success/danger/info), Сумма (formatSignedKopecks + css-цвета через var(--g-color-text-positive/danger/info)), Кошелёк, Категория (categoryName ?? курсивное «Без категории»), Контрагент, Описание, НДС (vatRate ? `${v}%` : «—»), Группа перевода (Label utility #id), Действия (DropdownMenu: «Изменить» и «Сменить категорию» только для income/expense, «Удалить» theme danger).
- Удаление через ConfirmDialog; для transfer отдельный текст про удаление ОБЕИХ записей группы; успех → notifySuccess, ошибка → notifyError.
- transaction-form-modal (RHF+zod standardSchemaResolver): тип (create — фиксированный disabled Select по пропу, edit — скрыт), Select кошелька (useWalletsQuery), MoneyInput (parseRublesInput → rublesToKopecks), DatePicker (value DateTime|null, дефолт сегодня через today(), API-строка toApiDate), Select категории (useCategoriesQuery(type), «Без категории» = ''), description/counterparty (max 500), NumberInput vatRate (0–100, int, nullable). Edit: prefill из transaction (amount → (amount/100).toFixed(2).replace('.', ',')); create → useCreateTransactionMutation, edit → useUpdateTransactionMutation; 422 → applyServerErrors, успех → notifySuccess + onClose.
- transfer-form-modal: from/to Select + zod refine «не равны» (path toWalletId), MoneyInput, DatePicker (дефолт сегодня), description; useCreateTransferMutation; 422 → applyServerErrors, при пустом error_data (перевод в тот же кошелёк) → setError('toWalletId', error.message).
- transaction-category-modal: Select категории соответствующего типа + «Без категории» (null), useUpdateTransactionCategoryMutation; 422 → applyServerErrors/setError('categoryId'); в шапке контекст строки (id, дата, сумма, описание).

Stage Summary:
- Файлы (только эти): pages/transactions/transactions-page.tsx + .module.css; features/transactions/ui/transaction-form-modal.tsx + .module.css; transfer-form-modal.tsx + .module.css; transaction-category-modal.tsx + .module.css. Чужие файлы не тронуты; tsc --noEmit по этим 4 tsx — 0 ошибок (проверено на фоне общего дерева).
- ВАЖНО (расхождения с эталоном wallet-form-modal, подтверждены по node_modules):
  1) В uikit 7.49.0 у Modal НЕТ compound-частей Modal.Header/Body/Footer ни в типах, ни в рантайме (эти usage в эталоне — скрытые type/runtime-ошибки). Все три формы сделаны на Dialog (Dialog.Header caption / Dialog.Body / Dialog.Footer textButtonApply+onClickButtonApply+propsButtonApply{qa}) — тот же подход, что у уже работающего shared/ui ConfirmDialog.
  2) Label: цвет — theme ('success'|'danger'|'info'|'utility'), а не type (type принимает только default/copy/close/info).
  3) DropdownMenuItem: иконка — iconStart (icon не существует).
  4) TableColumn: в uikit это TableColumnConfig<T> (экспорта TableColumn нет) и у него нет accessor — текст ячеек отдаётся через template (string | fn).
  5) TextInput без maxLength — лимит 500 через controlProps={{ maxLength }}; Text variant — 'caption-1' (нет 'caption').
- Dialog.Header рендерит только caption (children игнорирует) — это же баг в ConfirmDialog/прочих, вне моей задачи не правил.
- qa-пропы: transaction-create-income/expense/transfer, transaction-wallet-select, transaction-type-select (фильтр и форма), transaction-period-picker (data-qa, т.к. RangeDatePicker не принимает qa; в форме — data-qa transaction-date-picker / transfer-date-picker), transaction-search, transactions-table, transaction-amount-input, transaction-category-select, transaction-vat-input, transaction-description/counterparty-input, transaction-submit, transfer-from/to-select, transfer-amount-input, transfer-description-input, transfer-submit, transaction-category-submit; строковые qa на Label по id операции.
- Решение по edit-форме: PATCH /transactions/{id} не принимает walletId/categoryId → в edit кошелёк и категория показаны disabled с подсказкой (категория меняется отдельным действием), в payload идут только amount/date/description/counterparty/vatRate.
- Стилевой обход: inline-стили не используются; период и дата-пикеры обёрнуты в css-модульные контейнеры с width, className={styles.stretch} растягивает поле пикера.

---
Task ID: 4-a
Agent: general-purpose
Task: Страница «Категории» (дерево @gravity-ui/table + CRUD + move)

Work Log:
- Изучен worklog (Task 1-2), эталоны (wallets-page, wallet-form-modal, shared/ui, category-api, entities/category, API.md раздел Category), а также реальные d.ts установленных пакетов (uikit 7.49.0, @gravity-ui/table 1.21.1, @tanstack/react-table 8.21.3, zod 4.3.5).
- Реализована страница CategoriesPage: @gravity-ui/table useTable({columns, data: CategoryNode[] из buildCategoryTree, enableExpanding: true, getSubRows, getRowId: String(id), initialState: {expanded: true}}) + <Table table={table}/>; первая колонка — TreeExpandableCell (Row из @tanstack/react-table в типизированном cell-компоненте), колонка Тип — Label theme="success"/"warning" (в uikit 7.49 цвет Label — это theme, а type — это copy/close/info!), Действия — DropdownMenu (Добавить дочернюю / Переименовать / Переместить / Удалить theme='danger', иконки iconStart).
- Фильтр по типу: Select «Все типы / Доходы / Расходы» в FilterBar → useCategoriesQuery(type); Loading → SectionLoader, ошибка → ErrorState+retry, пусто → EmptyState (отдельные тексты для фильтра).
- Удаление: ConfirmDialog (danger, предупреждение про 409 при дочерних/транзакциях), onError: ApiError 409 → notifyConflict, иначе notifyError.
- category-form-modal: union-типы props по mode (create: {name,type,parentId?}|edit: {name}); две RHF-формы (create: name+type+parentId-string, edit: name) на zod + standardSchemaResolver; parentId хранится строкой ('' = корень) и конвертируется в number|null на submit; тип в edit — Select disabled; родители — useCategoriesQuery(type) + клиентский фильтр по типу + дерево с отступами «—»; 422 → applyServerErrors, успех закрывает страница (как в эталоне).
- category-move-modal: props {category, open, onClose}; дерево из useCategoriesQuery() + collectDescendantIds — исключает саму категорию и её поддерево; «В корень» = parentId null; useMoveCategoryMutation; 422 (цикл) → setError('parentId')+notifyError, успех → notifySuccess+onClose; пока список грузится — Loader вместо формы.
- ВАЖНО (API uikit 7.49.0): у Modal НЕТ compound-частей Header/Body/Footer (это только у Dialog) — эталон wallet-form-modal с ними не компилируется и упал бы в рантайме. В своих файлах собрал layout модалок вручную (title h2 + Xmark, форма, футер с Отмена/submit) в CSS-модуле; формы смонтированы внутрь Modal и создаются заново при каждом открытии (Modal рендерит children только при open) — вместо useEffect/reset.
- TextInput без maxLength (лимит 255 через controlProps={{maxLength:255}}), как в транзакциях.
- QA: category-create (шапка), category-create-empty (пусто), category-type-filter, categories-table, category-type-{id} (Label), category-name-input, category-type-select, category-parent-select, category-create-submit, category-rename-submit, category-move-select, category-move-submit, category-form-close, category-move-close, cancel-кнопки.

Stage Summary:
- Файлы: src/finik/pages/categories/categories-page.tsx (+.module.css), src/finik/features/categories/ui/category-form-modal.tsx (+.module.css), src/finik/features/categories/ui/category-move-modal.tsx (+.module.css). Больше ничего не трогал.
- tsc --noEmit: 0 ошибок в моих файлах; eslint: 0 errors, 3 warnings react-hooks/incompatible-library (form.watch() — тот же паттерн, что в эталонной wallet-form-modal; React Compiler просто пропускает мемоизацию этих компонентов).
- ОТКЛОНЕНИЯ ОТ ЭТАЛОНА (вынужденные, uikit 7.49.0 реально установленный API): 1) Modal без Header/Body/Footer — layout вручную; 2) Label: theme вместо type; 3) DropdownMenu items: iconStart вместо icon; 4) TextInput: maxLength через controlProps. Эталонные файлы (wallets, app-root Spinner, shared/ui PlaceholderContainer icon, shared/lib/toasts, shared/lib/date) содержат те же несовместимости — их не правил, см. отчёт оркестратору.

---
Task ID: 4-c
Agent: general-purpose
Task: Страницы «Бюджеты» и «Отчёты»

Work Log:
- Прочитан worklog, изучены эталоны (wallets-page, wallet-form-modal, shared/ui, budget-api, report-api, entities, lib, API.md §5 Budget / §6 Report).
- Сверены фактические типы установленных пакетов (uikit 7.49.0, date-components 4.1.0, date-utils 2.7.2) в node_modules ДО написания кода. ВАЖНЫЕ ОТКРЫТИЯ (см. Stage Summary):
  - uikit 7.49: у Modal НЕТ статических Header/Body/Footer (они есть только у Dialog) → эталонный wallet-form-modal.tsx и модалки категорий/транзакций/настроек сломаны в рантайме и tsc. Свою модалку сверстал вручную (Modal + layout-дивы в CSS-модуле).
  - uikit 7.49: тип колонок Table — TableColumnConfig<I> (TableColumn не существует, поля accessor нет; контент ячейки — template или поле данных по id). В отчетах использован TableColumnConfig; wallets-page.tsx с TableColumn/accessor — прexisting tsc-ошибки.
  - uikit 7.49: DropdownMenuItem использует iconStart/iconEnd (не icon) — в моей странице так; в wallets-page — icon (pre-existing).
  - uikit 7.49: Label.type принимает 'default'|'copy'|'info'|'close' — 'success'/'clear' из wallets-page невалидны (pre-existing). Я использую только type="info".
  - uikit 7.49: PlaceholderContainer требует image и умеет только actions (не icon/action) → в shared-ui EmptyState кнопка action молча не рендерится, ErrorState без иконки (прexisting; не трогал — чужой файл, нужен централизованный фикс: action → actions, icon → image).
  - Tabs: легаси-компонент Tabs НЕ экспортируется из публичного API 7.49; актуальный API — TabProvider/TabList/Tab/TabPanel → использован он.
- Прогресс-бар бюджета: сверил typings Progress — top-level color-строки НЕТ (color есть только в stack/colorStops), зато есть theme: 'success'|'warning'|'danger' → применён вариант из ТЗ «Progress value/theme»: value={Math.min(percent,100)} + theme по правилу (>=100% danger; thresholdExceeded warning; иначе success), size="s", qa. Без inline-стилей.
- СТРАНИЦА «БЮДЖЕТЫ» (pages/budgets/): PageHeader + кнопка «Создать бюджет» (view="action", qa=budget-create); CSS-grid .cardsGrid карточек BudgetUsageCard (внутри хук useBudgetUsageQuery): заголовок categoryName ?? «Все расходы», Label периода dd.MM.yyyy — dd.MM.yyyy (info), лимит formatKopecks, прогресс + «Потрачено X · N%», loading → Progress loading, ошибка usage → инлайн-текст + Повторить (refetch); thresholdExceeded → класс .cardExceeded (border --g-color-line-danger + фон --g-color-base-danger-light, rgba-fallback) и строка «Порог превышен» c TriangleExclamation; DropdownMenu (Редактировать / Удалить danger) → ConfirmDialog (danger) → useDeleteBudgetMutation, 409 → notifyConflict. RHF+zod+standardSchemaResolver; 422 → applyServerErrors (+склейка periodStart/periodEnd в поле period).
- МОДАЛКА БЮДЖЕТА (features/budgets/ui/budget-form-modal.tsx): Select категории (useCategoriesQuery('expense') + опция «Все расходы» = '', в payload null), MoneyInput лимита (parseRublesInput → Kopecks, валидация >0; rublesToKopecks не нужен — parseRublesInput уже возвращает копейки-бренд), RangeDatePicker периода (@gravity-ui/date-components; форма хранит кортеж [start,end] API-строк; валидация: обе даты + isRangeValid && start!==end; в PATCH период всегда передаётся ПАРОЙ), NumberInput порога 0..100 int (дефолт 80). Edit prefill: limit → kopecksToRubles().toFixed(2).replace('.',','), период/категория/порог из entity.
- СТРАНИЦА «ОТЧЁТЫ» (pages/reports/): TabProvider+TabList/Tab/TabPanel «Прибыли и убытки | Движение денег | Баланс» (qa reports-tabs на TabList, qa на TabPanel). P&L и Cash Flow — общий период: RangeDatePicker в FilterBar, дефолт currentMonthRange (строки → fromApiDate → DateTime{start,end}); invalid-диапазон помечает пикер invalid и ставит enabled=false запросам (нет заведомо 422-запросов). Баланс — DatePicker asOf (дефолт today()). P&L: StatRow Доходы (+/success), Расходы (−/danger), Прибыль (tone по знаку) + две Table «Доходы по категориям»/«Расходы по категориям» (qa pnl-table-income/pnl-table-expense, колонки Категория/Сумма, formatKopecks, EmptyState при пустых разбивках). Cash Flow: StatRow Операционная/Инвестиционная/Финансовая/Итого изменение (tone по знаку), контейнер data-qa=cash-flow-list. Баланс: StatRow Активы/Обязательства/Капитал + таблица кошельков (Название/Валюта-Label info/Баланс на дату; id не выводится; qa balance-sheet-wallets). Каждая секция: SectionGate → SectionLoader / ErrorState(retry) / EmptyState / данные; 403 приходит как ApiError с message → отображается в ErrorState.
- Проверки: tsc --noEmit — файлы задачи чисты (0 ошибок); eslint — только warning react-hooks/incompatible-library на form.watch (как и в эталонной модалке). Остальные ошибки tsc в проекте — прexisting в чужих файлах (см. выше), не тронуты. Чужие файлы не менялись; dev-сервер/сборка не запускались.

Stage Summary:
- ФАЙЛЫ: src/finik/pages/budgets/budgets-page.tsx (+ module.css), src/finik/features/budgets/ui/budget-form-modal.tsx (+ module.css), src/finik/pages/reports/reports-page.tsx (+ module.css). Экспорты BudgetsPage/ReportsPage уже подключены в app-root.tsx.
- РЕШЕНИЯ: Progress value+theme (color-пропа в 7.49 нет, fallback-варианты из ТЗ не понадобились); табы — современный API TabProvider/TabList/Tab/TabPanel (легаси Tabs не экспортируется); Modal без статик Header/Body/Footer — ручная композиция; TableColumnConfig вместо TableColumn; DropdownMenu iconStart; период формы — кортеж строк, PATCH период только парой; деньги строго через Kopecks-утилиты, даты через @gravity-ui/date-utils + date-components.
- ДЛЯ ОРКЕСТРАТОРА: единый фикс shared-ui (EmptyState action→actions, ErrorState icon→image, Loader без children) и легаси-API в wallet/category/transaction/settings модалках + wallets-page (Modal.Header/Body/Footer, TableColumn, icon, Label.type) — иначе рантайм-падения/потеря кнопок на uikit 7.49. Мои страницы от этих проблем не зависят (кроме потери action-кнопки в EmptyState до фикса shared-ui).

---
Task ID: 4-d
Agent: general-purpose
Task: Страницы «Экспорт», «Настройки», «Роли (RBAC)»

Work Log:
- Изучен worklog (Task 1-2, параллельные 4-a/4-b/4-e), эталоны (wallets-page, wallet-form-modal, shared/ui, auth-store), API-хуки (export/settings/rbac), entities (setting, rbac), shared/lib (date, money, toasts, form), API.md (разделы Export/Settings/Rbac) и реальные d.ts uikit 7.49.0 / date-components 4.1.0 / zod 4.
- ExportPage: PageHeader + ContentCard с ExportForm. ExportForm (features/export/ui): RHF+zod (standardSchemaResolver), from/to — z.custom<DateTime|null> (isDateTime+isValid), обязательны оба, refine по isRangeValid(toApiDate(from), toApiDate(to)) с ошибкой на поле to; RangeDatePicker (@gravity-ui/date-components, value {start,end}|null, format DD.MM.YYYY) + Select csv|json; дефолт формата — из useSettingsQuery key 'export.format' (value ?? default, пока грузится csv, эффект setValue, ручной выбор приоритетнее через dirtyFields).
- Скачивание: useMutation(downloadExport({from: toApiDate, to: toApiDate, format})) → blob; программный download через document.createElement('a') + URL.createObjectURL/revokeObjectURL (без inline-стилей); успех → notifySuccess(`Файл ${filename} скачан`); 422 → applyServerErrors (errorMessage под полями) + notifyError; прочие → notifyError. Кнопка «Скачать» view="action" qa=export-download, loading=isPending. Блок-подсказка Card view="filled" (view="flat" у Card в uikit 7.49 не существует): строка date;amount;counterparty;purpose;vatRate (Text variant="code-2"), суммы в копейках со знаком, переводы исключаются.
- SettingsPage: useSettingsQuery → Table qa=settings-table: Ключ (code-2), Название, Тип (Label theme="info" «число» / «строка»), Значение (текст value + Label theme="clear" «по умолчанию» / theme="warning" «изменено», без formatKopecks по ТЗ), Действия — DropdownMenu «Изменить» (qa setting-edit-{key}) / «Сбросить к значению по умолчанию» (iconStart, disabled при value===default, qa setting-reset-{key}). Reset — ConfirmDialog danger → useResetSettingMutation → notifySuccess «Настройка сброшена».
- setting-edit-modal: props {setting, open, onClose}; schemaForKey(key, type): int → z.number().int().gt(0) (vat.rate), export.format → z.enum(['csv','json']), currency.default → regex ^[A-Z]{3}$, прочие строки → min(1); тип возврата z.ZodType<SettingFormValues, SettingFormValues> (input=output={value: number|string|null}) — очищенный NumberInput (null) даёт человекочитаемое «Введите целое число». int → NumberInput, string → TextInput, оба qa=setting-value-input; форма перемонтируется по key={setting.key} (свежий useForm на каждую настройку, без reset-эффектов). Сабмит → useUpdateSettingMutation({key, value: число|строка}); 422 → applyServerErrors, иначе notifyError; успех → notifySuccess + onClose.
- RbacPage: кнопка «Синхронизировать права» (useRbacSyncMutation, qa=rbac-sync) → notifySuccess `Синхронизация выполнена, создано: N`. Таблица ролей (useRolesQuery, qa=rbac-roles-table): Роль — Label theme="info", Описание, Права — <Disclosure summary={`Права (${n})`}><List items renderItem/></Disclosure> (максимум высоты через css-модуль). Блок «Назначение роли»: Select ролей (qa=rbac-role-select, value string[]), TextInput userId (qa=rbac-user-id-input) — дефолт подставляется из useAuthStore(s=>s.userId) через draft-паттерн (без setState-в-эффекте, eslint react-hooks/set-state-in-effect), под полем подсказка «Ваш userId: …»; «Назначить» view="action" qa=rbac-assign / «Отозвать» view="outlined-danger" qa=rbac-revoke; revoke 422 («роль не была назначена») → notifyConflict, прочее → notifyError; кнопки disabled пока роль/userId не заполнены. Блок «Все права»: usePermissionsQuery, count + List в Card со scroll-классом .permissionsList {max-height:320px; overflow-y:auto}.
- ВАЖНО (uikit 7.49.0, подтверждено по build/esm; созвучно находкам 4-e/4-a): у Modal НЕТ Modal.Header/Body/Footer (ни типов, ни рантайма) → модалка настройки сделана на Dialog (Dialog.Header caption / Body / Footer), как в shared ConfirmDialog; Label: цвет — theme (type — только default/copy/close/info, поэтому theme="clear"/"warning"/"info"); DropdownMenuItem: iconStart вместо icon; TableColumn → TableColumnConfig<T> (без accessor, template-функции); Card view не имеет 'flat' → 'filled' для подсказки.

Stage Summary:
- Файлы (только 10 из ТЗ): src/finik/pages/export/export-page.tsx (+.module.css), src/finik/pages/settings/settings-page.tsx (+.module.css), src/finik/pages/rbac/rbac-page.tsx (+.module.css), src/finik/features/export/ui/export-form.tsx (+.module.css), src/finik/features/settings/ui/setting-edit-modal.tsx (+.module.css). Экспорты: ExportPage, SettingsPage, RbacPage (подключены app-root'ом), SettingEditModal, ExportForm; 'use client' везде; без any, без inline-стилей, CSS-модули на var(--g-color-*).
- tsc --noEmit: 0 ошибок в моих файлах (минус 3 ошибки «Cannot find module ../pages/{export,settings,rbac}» в app-root); eslint: 0 errors, 2 warnings react-hooks/incompatible-library (RHF watch() — тот же паттерн, что в эталоне).
- Отклонения от буквы ТЗ (вынужденные, реальный API uikit 7.49.0): Card view="filled" вместо несуществующего "flat"; Label theme вместо type; Dialog вместо Modal для setting-edit-modal; schemaForKey(key, type) — вторым аргументом тип настройки (иначе int-схему по ключу не построить).
- БЛОКЕР ДЛЯ ОРКЕСТРАТОРА (вне моей задачи, не правил): shared/lib/toasts.ts импортирует `toaster` из '@gravity-ui/uikit' — в 7.49.0 синглтон живёт в '@gravity-ui/uikit/toaster-singleton', из главного entry не экспортируется → все notifyXxx упадут в рантайме (мой код использует notifyXxx по ТЗ, как и wallets). Фикс — одна строка импорта. Прочие известные несовместимости эталона (Modal compound, Spinner, PlaceholderContainer icon/action, TableColumn) уже описаны в 4-e/4-a.

---
Task ID: 4-d (rerun)
Agent: general-purpose
Task: Страницы «Экспорт», «Настройки», «Роли (RBAC)» — повторный запуск, аудит и доводка файлов из первого прогона.

Work Log:
- Перечитан worklog (1, 2, 4-a…4-e), эталоны (transactions-page, transaction-form-modal), shared/ui, api-хуки export/settings/rbac, entities (setting/rbac), shared/lib (date/money/form/toasts), auth-store, API.md §7–9, app-root.tsx (страницы уже подключены, гвард по грантам есть).
- Аудит 10 существующих файлов первого прогона против ТЗ повторного запуска + сверка с реальными d.ts (uikit 7.49.0, date-components 4.1.0, date-utils 2.7.2): подтверждены Button.loading, Card view 'filled'/'raised'/'outlined'/'clear' (flat НЕТ), MenuItemProps iconStart/disabled/qa (QAProps), List<T> items/renderItem (ListItemData<T> = T & {disabled?}), Disclosure summary/children/qa, Select value/onUpdate/children Select.Option, NumberInput value/onUpdate number|null, Dialog.Footer propsButtonApply (ButtonButtonProps), Text 'code-2'/'subheader-3', RangeDatePicker validationState/errorMessage/label/format/className БЕЗ qa (DatePickerProps не тянет QAProps → data-qa на обёртке), date-utils экспортирует isDateTime/isValid.
- Исправления по итогам аудита (3 отклонения от ТЗ в первом прогоне):
  1) export-form: добавлен обёрточный div data-qa="export-range-picker" вокруг RangeDatePicker (qa на самом пикере не поддержан) + классы .datePickerField/.stretch в module.css, медиазапрос обновлён;
  2) rbac-page: Label роли theme="info" → theme="utility" (по ТЗ); revoke onError — вместо notifyConflict простой notifyError с сообщением сервера (включая 422 «роль не была назначена»), лишние импорты ApiError/notifyConflict убраны;
  3) setting-edit-modal: в Dialog.Footer добавлен propsButtonApply={{ view: 'action' }} (эталонный паттерн модалок).
- Проверки: bunx tsc --noEmit → grep по pages/export|pages/settings|pages/rbac|features/export|features/settings — ПУСТО (0 ошибок в моих файлах); bunx eslint по 5 tsx — 0 errors, 2 warnings react-hooks/incompatible-library (RHF watch(), тот же паттерн, что в эталоне); grep на inline-стили/any в своих файлах — чисто. Остальные ошибки tsc — прexisting в чужих файлах (wallet-form-modal, wallets-page, shared-ui, shared/lib/date, toasts, app-root Spinner), не тронуты. Dev-сервер/сборка не запускались.

Stage Summary:
- ФАЙЛЫ (те же 10 из ТЗ, доведены до соответствия ТЗ): pages/export/export-page.tsx (+.module.css) — ExportPage; pages/settings/settings-page.tsx (+.module.css) — SettingsPage; pages/rbac/rbac-page.tsx (+.module.css) — RbacPage; features/export/ui/export-form.tsx (+.module.css) — ExportForm; features/settings/ui/setting-edit-modal.tsx (+.module.css) — SettingEditModal (+schemaForKey). 'use client', русские тексты, без any/inline-стилей, CSS-модули на var(--g-color-*).
- Ключевые решения (унаследованы от первого прогона, подтверждены): модалки только на Dialog (Modal без Header/Body/Footer в 7.49); TableColumnConfig<T> без accessor (template); Label theme (не type); DropdownMenu iconStart; TextInput maxLength через controlProps; дефолт формата экспорта из useSettingsQuery ('export.format': value ?? default, до загрузки csv, ручной выбор приоритетнее через dirtyFields); скачивание через программный <a download> + URL.createObjectURL/revokeObjectURL; userId в RBAC — draft-паттерн поверх useAuthStore (null → ''); список прав — List<string> внутри Disclosure, скролл .permissionsList {max-height:320px; overflow-y:auto}.
- Отклонения от буквы ТЗ (вынужденные, реальный API uikit 7.49.0): Card view="filled" вместо несуществующего "flat"; SchemaForKey(key, type) — тип вторым аргументом; RangeDatePicker qa — data-qa на обёртке (сам компонент qa не принимает).
- Для оркестратора остаются прexisting-проблемы из первых прогонов: Modal-compound/TableColumn/Spinner/Label.type в эталонах, PlaceholderContainer (action→actions, icon→image) и Loader children в shared-ui, dateTime(value, format) в shared/lib/date.ts, toaster-импорт в shared/lib/toasts.ts — моё от них не зависит, не правил.

---
Task ID: 4-c
Agent: general-purpose
Task: Страницы «Бюджеты» и «Отчёты» (ПОВТОРНЫЙ запуск)

Work Log:
- Повторный прогон 4-c: перечитан весь worklog (1, 2, 4-a/b/c/d/e), эталоны transactions-page.tsx и transaction-form-modal.tsx, shared/ui, budget/report/category api и entities, shared/lib, upload/API.md §5 Budget / §6 Report. Перед написанием кода сверены d.ts установленных пакетов: uikit 7.49.0 (Progress, Label, Dialog, DropdownMenu/MenuItem, NumberInput, Select, Table, Card, Box, PlaceholderContainer, legacy Tabs), @gravity-ui/date-components 4.1.0 (RangeDatePicker/DatePicker), date-utils 2.7.2 (dateTime).
- МОДАЛКА БЮДЖЕТА ПЕРЕПИСАНА НА Dialog (было: Modal с ручной композицией): Dialog.Header id+caption / Dialog.Body с формой RHF / Dialog.Footer textButtonApply+textButtonCancel+onClickButtonApply+propsButtonApply={{view:'action', qa:'budget-submit'}} — точно по эталону transaction-form-modal. Модалка сама владеет useCreateBudgetMutation/useUpdateBudgetMutation и закрывается на успехе (эталонный подход), страница только open/mode/budget/onClose.
- Поля модалки: Select категории (useCategoriesQuery('expense') + опция «Все расходы» value='' → categoryId:null, qa budget-category-select), MoneyInput лимита (parseRublesInput → Kopecks сразу; ВАЖНО: parseRublesInput УЖЕ возвращает копейки — второй rublesToKopecks НЕ применяется, иначе ×100; zod: >0), RangeDatePicker периода (форма хранит кортеж [start,end] Y-m-d строк; zod superRefine: обе даты + isRangeValid + start!==end; data-qa budget-period-picker на обёртке), NumberInput порога (0..100, allowDecimal=false, дефолт 80, qa budget-threshold-input). В PATCH период всегда парой (periodStart+periodEnd). 422 → applyServerErrors + склейка periodStart/periodEnd в поле period. Edit prefill: limit = kopecksToRubles(limit).toFixed(2).replace('.', ','), период/категория/порог из сущности.
- Прогресс-бар: по d.ts у Progress в 7.49 есть top-level theme: 'default'|'success'|'warning'|'danger'|'info'|'misc' (color — только внутри stack/colorStops) → использован Progress value={min(percent,100)} + theme (>=100% danger; thresholdExceeded warning; иначе success) size="s"; CSS-фоллбек со статичными ступенями не понадобился.
- СТРАНИЦА «БЮДЖЕТЫ»: PageHeader + «Создать бюджет» (view="action", qa budget-create); grid-сетка карточек BudgetUsageCard (хук useBudgetUsageQuery(budget.id) внутри компонента карточки, не в цикле): заголовок categoryName ?? «Все расходы», Label периода theme="info" (было неверно type="info"), «Лимит» formatKopecks, «Потрачено X · N%», thresholdExceeded → .cardExceeded (border 1px solid var(--g-color-line-danger)) + TriangleExclamation + «Порог превышен»; DropdownMenu: Редактировать / Удалить (theme:'danger') с qa budget-edit-{id}/budget-delete-{id} (MenuItem extends QAProps — qa поддерживается); удаление через ConfirmDialog danger → useDeleteBudgetMutation (409 → notifyConflict). Загрузка → SectionLoader, ошибка → ErrorState+retry, пусто → EmptyState с кнопкой «Создать бюджет».
- СТРАНИЦА «ОТЧЁТЫ»: по ТЗ нужен легаси-API Tabs (activeTab/items[{id,title}]/onSelectTab/qa) — в главном экспорте uikit 7.49 его НЕТ (там TabProvider/TabList/Tab), но он доступен сабпатом '@gravity-ui/uikit/legacy' (пакетный export "./legacy") → использован оттуда: <Tabs size="m" activeTab items onSelectTab qa="reports-tabs">, айди табов строго по ТЗ pnl/cash/balance (в прошлом прогоне был cashflow). Контент таба рендерится по activeTab вручную (у легаси Tabs нет панелей).
- Секции отчётов — отдельные компоненты со своими хуками: PnlSection (useIncomeStatementQuery: StatRow Доходы +/success, Расходы −/danger, Прибыль по знаку + две Table TableColumnConfig «Доходы по категориям»/«Расходы по категориям», qa pnl-table-income/pnl-table-expense, EmptyState при пустых разбивках), CashFlowSection (useCashFlowQuery: 4 StatRow по знаку, data-qa cash-flow-list), BalanceSection (useBalanceSheetQuery: StatRow Активы/Обязательства/Капитал + Table кошельков Название/Валюта Label theme="info"/Баланс, qa balance-sheet-wallets). Каждый блок: isLoading → SectionLoader, isError → ErrorState+retry (403 у роли покрывается), данные → контент.
- Фильтры: общий период P&L+Cash Flow — RangeDatePicker в FilterBar, дефолт currentMonthRange(); qa report-range-picker через data-qa (пикеры qa не поддерживают); невалидный диапазон — validationState='invalid'. Баланс — DatePicker asOf, дефолт today() (= toApiDate(dateTime())), data-qa report-asof-picker.
- ДАТЫ: shared/lib/date.ts до сих пор сломан (fromApiDate/formatDateRu вызывают dateTime(value, format) позиционно — date-utils 2.7 ждёт объект {input, format}; runtime-проверка bun: dateTime('2026-01-15','YYYY-MM-DD') → «сегодня»). Чужой файл не правил: в СВОИХ трёх tsx — локальные обёртки fromApiDate/formatDateRu на корректном объектном вызове с комментарием и ссылкой на worklog 4-e; из shared взяты только корректные currentMonthRange/toApiDate/today/isRangeValid/API_DATE_FORMAT/UI_DATE_FORMAT.
- Проверки: bunx tsc --noEmit | grep "pages/budgets|features/budgets|pages/reports" — пусто (0 ошибок); eslint по трём tsx — 0 errors, 1 warning react-hooks/incompatible-library (form.watch — паттерн эталона). Inline-стилей нет (grep style={{ — 0), any нет, 'use client' есть, экспорты BudgetsPage/ReportsPage/BudgetFormModal. Чужие файлы не менялись; dev-сервер/сборка не запускались.

Stage Summary:
- ФАЙЛЫ (только 6 из ТЗ, перезаписаны/уточнены при повторном прогоне): src/finik/pages/budgets/budgets-page.tsx + .module.css, src/finik/features/budgets/ui/budget-form-modal.tsx + .module.css, src/finik/pages/reports/reports-page.tsx + .module.css. Экспорты уже подключены в app-root.tsx.
- РЕШЕНИЯ: 1) модалка на Dialog по эталону (не Modal с ручным layout, как в первом прогоне); 2) Label theme (не type); 3) легаси Tabs из '@gravity-ui/uikit/legacy' — ровно тот API, что прописан в ТЗ (activeTab/items/onSelectTab/qa), табы pnl/cash/balance; 4) Progress value+theme (top-level color в 7.49 нет; CSS-ступени не понадобились); 5) qa прямо на DropdownMenuItem; 6) локальные корректные парсеры дат в своих файлах до фикса shared/lib/date.ts; 7) деньги: результат parseRublesInput — уже копейки, без повторного rublesToKopecks.
- ДЛЯ ОРКЕСТРАТОРА (найдено при повторном прогоне, чужие файлы не трогал): 1) ЭТАЛОН transaction-form-modal.tsx содержит ДЕНЕЖНЫЙ БАГ ×100: parseRublesInput уже возвращает копейки, а там результат дополнительно заворачивается в rublesToKopecks(amount) (суммы в POST/PATCH /transactions завышаются в 100 раз) — проверьте transfer/походу; 2) shared/lib/date.ts (dateTime позиционно) — ломает ВСЕ страницы через formatDateRu/fromApiDate, фикс: dateTime({input, format}); 3) shared-ui EmptyState/ErrorState: PlaceholderContainer в 7.49 требует image и умеет только actions → кнопки action сейчас не рендерятся (в т.ч. «Создать бюджет» в пустом состоянии бюджетов) + tsc-ошибки в shared-ui/confirm-dialog/money-input (Loader children, Box display, Dialog.Header children) — нужен централизованный фикс shared-ui (см. также 4-e/4-d).

---
Task ID: 5
Agent: main (orchestrator)
Task: Интеграция результатов подагентов, фиксы несовместимостей uikit 7.49, проверка tsc/lint.

Work Log:
- Перезапущены упавшие по инфраструктуре задачи 4-c (бюджеты+отчёты) и 4-d (экспорт+настройки+rbac) — выполнены успешно.
- Подтверждены и исправлены несовместимости с uikit 7.49 в эталонных файлах: toaster из '@gravity-ui/uikit/toaster-singleton'; ToasterProvider + ToasterComponent в providers; Modal → Dialog (Dialog.Header caption, Dialog.Footer textButtonApply/propsButtonApply) в wallet-form-modal; TableColumn → TableColumnConfig (без accessor, только template); Label: цвет через theme (type — поведение); DropdownMenu items: iconStart; TextInput без maxLength → controlProps; PlaceholderContainer: image (обязательный) + actions; Loader без children; Box/Text-лейауты → CSS-модули; Spinner → Loader.
- date-utils: dateTime({input, format}) (позиционные аргументы сломаны), settings.loadLocale('ru').then(setLocale) — асинхронно.
- ИСПРАВЛЕН ДЕНЕЖНЫЙ БАГ x100 в transaction-form-modal и transfer-form-modal: parseRublesInput уже возвращает копейки, лишний rublesToKopecks убран (asKopecks).
- qa-пропы на интерактивных элементах, aria-метки, role="status" у лоадеров.

Stage Summary:
- bunx tsc --noEmit: 0 ошибок в src/finik и src/app.
- bunx eslint src/finik src/app: 0 errors (10 warnings react-hooks/incompatible-library на form.watch — известный паттерн RHF, безопасно).
- GET /: 200. Все 12 страниц на месте: login, dashboard, wallets, categories, transactions, budgets, reports, export, settings, rbac, forbidden, not-found.

---
Task ID: 6
Agent: main (orchestrator)
Task: Браузерная верификация (agent-browser), фиксы по результатам.

Work Log:
- Верификация выполнялась через agent-browser с перехватом сети (браузерные моки API-ответов по контракту API.md; в код проекта ничего не добавлялось, т.к. реальный бэкенд в песочнице недоступен).
- Найдено и исправлено:
  1) Tailwind preflight (svg{display:block}) ломал inline-иконки в Gravity Button — globals.css заменён на минимальный reset; кнопки восстановлены.
  2) Label в uikit 7.49 рендерит children, а не value — все `<Label value=X/>` переведены на `<Label>X</Label>` (8 файлов).
  3) Logout не очищал сессию — useLogoutMutation теперь вызывает clear() в onSuccess; проверено: токен удаляется, редирект на #/login.
  4) RBAC «Все права» — List виртуализирован и рендерил 0 элементов — заменён на семантический ul/li.
  5) Бренд-токены: Gravity определяет --g-color-base-brand на .g-root_theme_light — переопределение через .g-root.g-root_theme_light (#2563EB подтверждён computed style).
  6) 403-страницы: align="center".
- Проверено в браузере: логин с валидацией (пустые поля → invalid + сообщения; недоступный бэкенд → понятная ошибка), полный golden path admin (дашборд со статами/графиком/кошельками/последними транзакциями/бюджетами, кошельки с балансами и Labels, дерево категорий с раскрытием и модалкой создания, транзакции с фильтрами/поиском/цветами сумм/группами переводов, бюджеты с красной подсветкой превышения, отчёты P&L/CashFlow/Баланс с переключением табов, экспорт с подсказкой формата, настройки с «изменено/по умолчанию», RBAC с ролями/правами/назначением), logout, страница 403, probing-запросы всех секций после логина (network log), корректная обработка failed-ответа API («Недоступно» на карточке), мобильная и десктопная вёрстка.
- Не проверено браузерно: 403-редирект гвардов (инструмент моков не поддерживает статус-коды; логика probePassed/grants проверена кодом), полная работа с реальным бэкендом.

Stage Summary:
- tsc: 0 ошибок; eslint: 0 errors; inline-стили: 0; GET /: 200.
- Приложение готово; для работы нужен запущенный бэкенд Finik на http://localhost:8080 (или FINIK_API_URL/NEXT_PUBLIC_API_URL).

---
Task ID: 20
Agent: main (orchestrator)
Task: Профиль пользователя (бэкенд `PATCH /auth/me`, страница `#/profile`).

Work Log:
- Бэкенд: `User` расширен nullable-профилем (`first_name`/`last_name`/`middle_name`/`email`/`phone`), миграция `0_default_change_users_add_*`.
- API: `GET /auth/me` возвращает полный профиль; `PATCH /auth/me` (`auth/me/update`, AUTHENTICATED_ROUTES — любым аутентифицированным без RBAC): все поля опциональны, пустая строка = очистка, невалидный email → 422.
- Фронтенд: страница `#/profile` (RHF + zod, поля Фамилия/Имя/Отчество/email/телефон + «Логин»/«ID пользователя»), `authApi.updateProfile` + `useUpdateProfileMutation` (инвалидация `['auth','me']` и `qk.users`).

Stage Summary:
- Список пользователей на бэкенде — в модуле Auth (`user/index`); на фронте к этому этапу сделан только `GET /users` (для RBAC-назначения), полноценный CRUD — этап 22.

---
Task ID: 21
Agent: main (orchestrator)
Task: RBAC CRUD ролей (бэкенд `POST/PATCH/DELETE /rbac/roles`, страница `#/rbac`).

Work Log:
- Бэкенд: `RbacService` + `createRole`/`updateRole`/`deleteRole`; роли возвращают `userCount`/`system`; `POST /rbac/roles` (201, `name` regex, `description`), `PATCH /rbac/roles/{name}` (description/permissions, права заменяются целиком), `DELETE /rbac/roles/{name}` (системная → 409, с назначениями → 409).
- Фронтенд: кнопка «Создать роль», таблица ролей с `userCount`, модалка `role-form-modal` (RHF+zod, чекбокс-сетка прав через `watch`), удаление через `ConfirmDialog`; поле выбора пользователя для назначения — `Select` с `filterable` из `GET /users`.

Stage Summary:
- Права новых маршрутов появляются у admin после `admin:sync`. Итог тогда: 79 tests / 335 assertions; RbacCest +12.

---
Task ID: 22
Agent: main (orchestrator)
Task: API управления пользователями (страница `#/users`).

Work Log:
- Бэкенд: `UserManagementServiceInterface` → `UserManagementService` (инжектит AuthService + RbacService + UserRepository); `UserController`: `GET/POST /users`, `GET/PATCH/DELETE /users/{id}` (роуты `user/{index,view,create,update,delete}`); валидация login-regex + password min 6; `role` в PATCH заменяет роли целиком; `password` в PATCH — смена hash; самоудаление → 409 `CannotDeleteSelfException`; удаление снимает роли, токены — `ON DELETE CASCADE`.
- `GET /users` расширен полями `email`, `phone`, `roles`; `userId` везде — строка (совместимость с RBAC).
- Фронтенд: раздел `#/users` (admin): таблица (ID/ФИО/Email/Телефон/Роль, `width="max"`), DropdownMenu Просмотреть/Редактировать/Удалить (self — disabled), модалки `user-form-modal` (create/edit, генератор пароля `user-generate-password` = `bin2hex(random_bytes(6))`, роль-Select, логин статичен при edit), `user-view-modal`, удаление через `ConfirmDialog` (danger).
- Мутации `useCreateUserMutation`/`useUpdateUserMutation`/`useDeleteUserMutation` (инвалидация `qk.users`/`qk.user`); `rbac-api` инвалидирует `qk.users` при assign/revoke/deleteRole.

Stage Summary:
- Итог: **95 tests / 398 assertions OK**, psalm чисто, typecheck 0, lint 0 errors (12 известных RHF `watch()` warnings).
- Редкие правки после: (1) `useUpdateProfileMutation` стал инвалидировать также `qk.users` — иначе таблица юзеров показывала устаревшее ФИО после правки профиля; (2) таблица `#/users` на всю ширину — `width="max"` у Gravity Table (иначе колонки поджимались к контенту).
- Репозиторий очищен (single initial-commit), remote — https://gitverse.ru/zloizaya/finik.

---
Task ID: 23
Agent: main (orchestrator)
Task: Все таблицы фронтенда — на всю ширину страницы (`width="max"`).

Work Log:
- Инвентаризация: 10 использований `<Table>`; 9 — `Table` из `@gravity-ui/uikit` (wallets, settings, users, transactions, rbac×2, reports×2, dashboard), 1 — дерево категорий на `@gravity-ui/table` (без пропа width).
- uikit-таблицам добавлен проп `width="max"` (класс `g-table__table_width_max`, таблица = ширине контейнера): `settings-page.tsx:147`, `wallets-page.tsx:179`, `transactions-page.tsx:300`, `rbac-page.tsx:333` (roles) и `:370` (assign), `reports-page.tsx:115` (P&L splits) и `:272` (balance-sheet wallets), `dashboard-page.tsx:393`; users уже был.
- Дерево категорий (`@gravity-ui/table`, у `BaseTable` в d.ts пропа width нет) — растянуто CSS в `categories-page.module.css`: `:global(table.gt-styled-table){width:100%}`.
- Отмел ложные «пустые» страницы: transactions/dashboard/recent/reports показывают EmptyState без данных — проверено с демо-данными (кошелёк, категории, 3 транзакции через API, затем подчищены).

Stage Summary:
- Проверка: `bun run typecheck` — 0 ошибок, `bun run lint` — 0 errors (12 известных RHF `watch()` warnings). DOM-проб на 1440px: все 10 таблиц = ширина контейнера (wallets/settings/users/categories/rbac×2/transactions/dashboard/reports×2 + balance-sheet вкладка). Фронт пересобран (`next build` standalone). Изменения не коммичены.

---
Task ID: 24
Agent: main (orchestrator)
Task: Этап A (P0). Документооборот: счета, договоры, дебиторка/кредиторка — ВЫПОЛНЕН.

Work Log:
- A1. Counterparty расширен: isCustomer/isSupplier, creditLimit, paymentTermDays, notes (миграция 0_default_change_counterparties_add_flags_and_terms); POST/PATCH принимают новые поля, GET /counterparties?role=customer|supplier фильтрует.
- A2. Модуль Contract: сущность + миграция 0_default_create_contracts, CRUD /contracts, activate/terminate, /contracts/{id}/invoices, /counterparties/{id}/contracts, фильтры counterpartyId/status/expiringDays.
- A3. Модуль Invoice: сущности Invoice + InvoicePayment (0_default_create_invoices), CRUD /invoices, send/cancel, payments (создаёт Transaction + связку invoice_payments), outstanding, overdue-детекция, фильтры kind/status/counterpartyId/contractId/overdue/from/to.
- A4. Отчёты AR/AP: GET /reports/receivables|payables|aging с бакетами d0_30/d31_60/d61_90/d90plus.
- A5. Фронтенд: разделы #/contracts, #/invoices, вкладки Дебиторка/Кредиторка в отчётах, вкладки Договоры/Счета/Задолженность в карточке контрагента, модалки форм и оплаты, виджет Дебиторка/кредиторка на дашборде.
- RBAC: manager — contract/* и invoice/*; accountant — просмотр договоров/счетов + AR/AP; counterparty/create — только admin.

Stage Summary:
- Полный прогон под APP_ENV=test: **201 tests, 1114 assertions OK** (ContractCest 16, InvoiceCest 31, ReportCest 11, CounterpartyCest 11; BankCest 37/232). Psalm — No errors. Фронт: typecheck 0, lint 0 errors (17 известных RHF warnings), next build OK.
- Документация: AGENTS.md (локально), CHANGELOG.md, API.md (Counterparty/Contract/Invoice/AR-AP + таблица ролей), README.md, Postman — 91 запрос / 15 папок.
- Закоммичено 09d180f и запушено в origin/dev.

---
Task ID: 25
Agent: main (orchestrator)
Task: Этап B (P0). Платёжный календарь и план-факт бюджетов.

Work Log:
- B1 backend: модуль PaymentSchedule (Domain/Enum+Entity+ValueObject+Repository+Service, Application/Service, Infrastructure/Repository, Api/Controller `ScheduledPaymentController` CRUD+mark-paid + `PaymentCalendarController` forecast). Миграция `0_default_create_scheduled_payments` (FK → counterparty/contracts/invoices/wallet/category, `SET NULL`). Роуты `scheduled-payment/{index,view,create,update,delete,mark-paid}`, `payment-calendar/index` (`/reports/payment-calendar`). RBAC: manager + admin (`scheduled-payment/*` — префикс у manager, `payment-calendar/index` — точечный роут).
- B2 backend: `Budget.planAmount` (nullable) + сущность `BudgetPlan` (уникален `(budget_id, period_start)`), миграция `0_default_change_budgets_add_plan_amount_and_create_budget_plans`. Сервис: `getPlan/setPlanAmount/upsertPlan/deletePlan/planVsFact` (план месяца = сумма пересекающих `budget_plans`, иначе `planAmount ?? 0`; variance/percent). Роуты `budget/plan|plan/update|plan/delete|plan-vs-fact`. `BudgetPresenter` + `planAmount`, `BudgetPlanPresenter`. `AccessControlMiddleware::OBJECT_ROUTES` += budget/plan*. API-форма план-факта — `{planned, actual, variance, variancePercent, byPeriod[]}`.
- Тесты: PaymentScheduleCest (19 tests / 62 assertions), BudgetCest (13 tests / 71 assertions, +6 план-факт). Прогон под APP_ENV=test — OK. admin:sync — 33 items. psalm — No errors (99.75%).
- B3 frontend: секция `payment-calendar` (SectionKey + SECTIONS-проба `GET /reports/payment-calendar?from=&to=` — manager видит календарь, accountant — нет), RouteName `payment-calendar`, NAV_ITEM с иконкой Calendar, страница `#/payment-calendar` (`pages/payment-calendar/`): RangeDatePicker (месяц по умолчанию) + Select кошелька, график Line остатка (`@gravity-ui/charts`) + таблица по дням с итогами, реестр плановых платежей (Label статус/направление, действия Редактировать/Оплатить/Удалить), модалки `payment-form-modal` и `mark-paid-modal` (RHF+zod+Dialog). Хуки `useScheduledPaymentsQuery`/`useCreateScheduledPaymentMutation`/… + `usePaymentCalendarQuery` (qk.scheduledPayments/paymentCalendar).
- В карточке бюджета — вкладки «Использование» / «План-факт» (Tabs из uikit/legacy): установка месячного плана (TextInput ₽, POST /budgets/{id}/plan, null = снять) + таблица по месяцам план/факт/отклонение/%. `Budget` есть `planAmount`; entities `budget.ts` (+BudgetPlan/PlanVsFact/...FromApi), хуки `useBudgetPlanQuery/useSetBudgetPlanMutation/usePlanVsFactQuery`.

Stage Summary:
- Фронт: typecheck 0 ошибок, lint 0 errors (19 известных RHF `watch()` warnings: 17 прежних + 2 новых из payment-form/mark-paid). Билд standalone не пересобирался (проверка на реальном бэкенде).
- Docs: API.md (план-факт, payment-calendar, section 14 PaymentSchedule, таблица ролей), AGENTS.md (этап B), Postman (папка «Payment Schedule» + plan/plan-vs-fact в Budget, переменные scheduledPaymentId/budgetId). API.md + Postman — в коммите; AGENTS.md/worklog — локальные.
- Полный прогон codecept (226 тестов) под APP_ENV=test — все зелёные (2 фейла в прогонах были артефактами перегрузки машины/осиротевших транзакций: InvoiceCest таймауты при двух параллельных прогонах; ReportCest:cashFlowIgnoresTransfers — остаточный income от прерванного прогона, в изоляции OK 16 assertions).
- Запушено в origin/dev: коммит 8b48b40 «Этап B: платёжный календарь и план-факт бюджетов (back + frontend)» (51 файл, +5461/−52).

---
Task ID: 26
Agent: main (orchestrator)
Task: Этап C (P0). Повторяющиеся операции — backend + frontend.

Work Log:
- C1 backend: модуль `src/Module/Recurring/` — entity `RecurringRule` (name, frequency daily|weekly|monthly|quarterly|yearly, interval, dayOfWeek 1..7, dayOfMonth 1..31, startDate/endDate, nextRunAt, template JSON через VO `TransactionTemplate`, autoCreate, isActive), enum `RecurrenceFrequency`, VO `RecurringRunResult`, репозиторий (`findActiveDue`/`findByName`/`findAll id ASC`), `RecurringService` (create/update/delete/toggle/runNow/runDue), миграция `0_default_create_recurring_rules`. Роуты `recurring-rule/{index,view,create,update,delete,run-now,toggle}`. RBAC: `recurring-rule` в префиксах manager, admin:sync — 21 item.
- Консоль: `recurring:run [--as-of=]` (активные ∧ autoCreate ∧ nextRunAt≤asOf: создаёт транзакции для ВСЕХ вхождений до asOf, сдвигает nextRunAt, деактивирует правила за endDate; идемпотентно) и `recurring:list`.
- Исправления в ходе тестов: `queryBool()` в index (BooleanValue принимает только "1"/"0"); `assertTemplateTargets()` — валидация кошелька/категории шаблона на create/update → 404; контроллер ловит WalletNotFound/CategoryNotFound.
- Тесты: `tests/Api/RecurringCest.php` — 23 tests / 101 assertions OK (`make test -- Api --filter Recurring`). Фокус: создание правил (в т.ч. dayOfWeek/dayOfMonth/null), runNow (с датой и по умолчанию), toggle, runDue (as-of=2026-06-30 → created=6 deactivated=0, повторный запуск → 0), endDate → deactivated, фильтр isActive=0/1, 404 на id.
- C2 frontend: секция `recurring` (SectionKey + emptyGrants + SECTIONS-проба GET /recurring-rules; routeName `recurring-rule/index`), RouteName `recurring`, NAV_ITEM после «Бюджеты» (ClockArrowRotateLeft). Страница `pages/recurring/recurring-page.tsx`: FilterBar (периодичность/статус), Table width="max" (Название/Периодичность/Шаблон с суммой+кошельком/Следующий запуск/Автосоздание/Статус/действия), RowActions DropdownMenu (Запустить сейчас — Play активным, Вкл/Выкл — Power, Изменить — Pencil, Удалить — TrashBin), ConfirmDialog на удаление, EmptyState. Модалка `features/recurring/ui/recurring-form-modal.tsx` (RHF+zod): название/периодичность/интервал/dayOfWeek (только weekly)/dayOfMonth (monthly|quarterly|yearly)/start+end DatePicker (qa не передаём — его нет у DatePicker)/шаблон (тип/amount MoneyInput/кошелёк/категория по типу/контрагент filterable/описание/НДС)/autoCreate (+isActive в edit). Хуки `features/recurring/api/recurring-api.ts`: useRecurringRulesQuery + create/update/delete/toggle + useRunRecurringRuleNowMutation (инвалидирует recurring-rules + transactionsAll + payment-calendar + scheduled-payments). Entity `entities/recurring.ts` (+ recurringRuleFromApi, amounts → asKopecks), qk.recurringRules/recurringRule.

Stage Summary:
- Фронт: typecheck 0 ошибок, lint 0 errors (20 известных RHF `watch()` warnings: 19 + recurring-form), next build OK, ручной smoke: GET /recurring-rules и фильтры isActive=1/0 200 на живом бэкенде.
- Docs: API.md (раздел 15 Recurring + строка в таблице ролей), AGENTS.md (этап C), CHANGELOG.md — в коммите; worklog — локальный.
- Коммит: «Этап C: повторяющиеся операции (back + frontend)», пуш в origin/dev.

---
Task ID: 27
Agent: main (orchestrator)
Task: Этап G (P1). НДС как расчёт + счета-фактуры.

Work Log:
- G1 backend: `src/Module/Vat/` — `VatServiceInterface` (`extractVat(amount, rate, included) → VatBreakdown{net,vat,gross}`, `calculateVat(net, rate)`, целочисленный half-up, ставка 0..100), VO `VatBreakdown`, `VatInvalidRateException` (422). `Transaction`: +`vat_included` (bool, default true), +`vat_amount` (int nullable), `getNetAmount()/getGrossAmount()`, `setVat()`. `TransactionService::recalculateVat()` в `create()`/`update()` (эффективные `$vatRate ?? текущий`, `$vatIncluded ?? текущий`). Controller: `vatIncluded` в create (default true) и PATCH (`array_key_exists` → `?bool`). Presenter: `vatIncluded`, `vatAmount`, `netAmount`, `grossAmount`. Миграция `0_default_change_transactions_add_vat_amount`.
- G2 backend: `VatInvoice` (таблица `vat_invoices`, soft delete), enum `VatInvoiceKind` (sale|purchase) / `VatInvoiceStatus` (draft|issued|paid|cancelled), репозиторий (`findPage`/`findByPeriod`/`existsNumber` с учётом удалённых), `VatInvoiceService` (CRUD + issue/cancel/pay + snapshot/аудит), `VatInvoicePresenter` (counterpartyName), `VatInvoiceController` (index с фильтрами/пагинацией, create, view, update, issue, cancel, pay, delete, restore). Исключения: `VatInvoiceNotFoundException` (404), `VatInvoiceNumberAlreadyExistsException` (409), `VatInvoiceInvalidTransitionException` (409), `VatInvoiceInvalidAmountsException` (422). Миграция `0_default_create_vat_invoices`. Роуты `vat-invoice/*`, `report/vat`.
- Книга НДС: `ReportServiceInterface::vatReport(from, to)` + `bookTotals()` (только issued|paid, `payableVat = purchases − sales`, разбивки `byRate`/`byCounterparty`) + `vatByTransactions()` (income/expense со ставкой, перевод в RUB по курсу даты, локальный `$rateCache` — никакого состояния в сервисе). Валюта отчёта фиксирована RUB, `baseCurrency` не принимается.
- Решения: `POST /vat-invoices/{id}/pay` добавлен сверх ТЗ (иначе `paid` недостижим); DELETE (soft) доступен из любого статуса (аудит, тестируемость); update запрещён для paid/cancelled; номер глобально уникален, `existsNumber` включает удалённые (иначе 500 от unique-индекса); PATCH со своим же номером допустим (исключение $id). Фронтенд для G не делался (в TZ не описан).
- RBAC: accountant — префикс `vat-invoice` (+ `report/vat` через `report/*`), manager — 403. `admin:sync` — 30 items.
- Тесты (написаны, НЕ прогонялись по директиве): `tests/Unit/Vat/VatServiceTest.php` (18), `tests/Api/VatCest.php` (8), `tests/Api/VatInvoiceCest.php` (34, `_after` — `yii counterparty:clear`).

Stage Summary:
- Миграции применены (`migrate:up` — обе), `composer yii-config-rebuild`, перезапуск app; live-проверки curl: НДС в операциях (вкл./сверху, пересчёт при PATCH), CRUD счёта-фактуры, все переходы статусов (409 на повтор), 409 на несогласованные переходы/занятый номер, 422 на несогласованные суммы/ставку 150, soft delete + restore, занятость номера удалённого счёта, книга НДС (sales/purchases/payableVat/byTransactions, USD-конвертация по курсу 92.50, 422 без курса), RBAC (admin/accountant 200, manager 403). Dev-БД убрана (0 операций, 0 счетов-фактур, 1 кошелёк).
- Psalm — No errors. Swagger — 200, 92 paths (+7 VAT). Фронт не менялся (typecheck/lint не гонялись).
- Docs: TZ.md (блок статуса G + отклонения), CHANGELOG.md, API.md (раздел 18 VAT + поля НДС в контракте операции + таблица ролей + TOC), README.md, AGENTS.md (локально), Postman (папка VAT, 126 запросов/19 папок, переменная `vatInvoiceId`, `vatIncluded` в теле операций, `counterparty` → `counterpartyId`).
- Грабля окружения: при load average > 10 FrankenPHP-воркер не успевает инициализировать DI за 30 c → краш-луп (`failed to initialize workers`). Помогает `docker compose stop app && sleep 20 && docker compose up -d app` с ожиданием 30–60 c.
- Изменения не закоммичены; `AGENTS.md` и `frontend/worklog.md` — локальные.

---
Task ID: 28
Agent: main (orchestrator)
Task: Этап H (P1). Вложения и печатные формы (PDF) — фронтенд H3.

Work Log:
- `features/attachments/`: `api/attachments-api.ts` (`useAttachmentsQuery` с `perPage=200`, `useUploadAttachmentMutation` — `FormData` без ручного Content-Type, `useDeleteAttachmentMutation`), `ui/attachments-panel.tsx` (Gravity `DropZone` + список: имя, размер (Б/КБ/МБ), дата, кнопки «Скачать»/удалить; `data-qa` для DOM-проб; здесь же экспортируется `RoleAwareAttachmentsPanel` — права владения по `roles` из `GET /auth/me`: admin|manager — dropzone и удаление, accountant — только чтение).
- `features/pdf/api/pdf-api.ts` — единственная мутация `useDownloadPdfMutation` (`PdfDocumentKind` = `invoice|act|contract|vat-invoice`); кнопки «PDF»/«Акт PDF» в карточках и в списках счетов/договоров. Скачивание — `shared/lib/download.ts` (fetch с Bearer → blob → object URL + `a[download]`), т.к. `<a href>` вернёт 401.
- Вкладка «Вложения» подключена в `invoice-detail-page`, `contract-detail-page`, `counterparty-detail-page`, `vat-invoice-detail-page`; кнопки «PDF»/«Акт PDF» — в карточке счёта, «PDF» — в договоре и счёте-фактуре.
- `entities/attachment.ts` (`Attachment`, `attachmentFromApi`, `formatFileSize`), ключи `qk.attachments(entityType, entityId)` в `shared/api/query-keys.ts`, тип `MeResponse` расширен `roles`.
- **Попутный фикс:** `useWalletsQuery(params?, { enabled })` — 7 модалок (оплата счёта, операция, перевод, плановый платёж, банковское подключение, повторяющаяся операция, роль) больше не запрашивают `GET /wallets`, пока закрыты. Причина: у бухгалтера нет `wallet/*`, 403 закрытой модалки уводил на экран «Доступ запрещён» даже при открытой карточке счёта.

Stage Summary:
- Проверка: `bun run typecheck` — 0 ошибок; `bun run build` — OK; DOM-пробы headless Chrome + CDP (`/tmp/h3-probe.mjs`, `/tmp/cdp-attach.mjs`, `/tmp/cdp-acc.mjs`): карточка счёта (вкладки Платежи/Вложения/История, dropzone, «PDF»/«Акт PDF»), загрузка файла через input с появлением в списке, карточка договора (PDF + dropzone), карточка контрагента (вкладка Вложения), бухгалтер — список и «Скачать» без dropzone и кнопок удаления. Dev-БД за собой подчищена (0 вложений, 0 счетов, 5 seeded контрагентов).
- Линт фронта после фикса модалок не гонялся (проверить `bun run lint`); backend psalm чистый, Swagger 200.
- Docs: TZ.md (блок статуса H + отклонения), CHANGELOG.md, API.md (раздел 19 Attachment/PDF, `roles` в `/auth/me`, строки в таблице ролей), README.md (возможности, env `ATTACHMENT_STORAGE_PATH`, структура), AGENTS.md (локально), `.env.example`. Postman — см. ниже. Изменения не закоммичены.

---
Task ID: 31
Agent: main (orchestrator)
Task: Этап I (P1). Уведомления и алерты — фронтенд I3.

Work Log:
- `entities/notification.ts`: `Notification`, `NotificationRule`, `NotificationChannel`, `NotificationStatus`, `NotificationEvent`, `NotificationRuleInput`, `UnreadCount`, `fromApi`-мапперы; ключи `qk.notifications(params)`, `qk.notificationsAll`, `qk.unreadCount`, `qk.notificationRules(params)`, `qk.notificationRule(id)` в `shared/api/query-keys.ts`.
- `features/notifications/api/notifications-api.ts`: `useNotificationsQuery` (фильтры `status`/`channel`/`event`/`unread` — значения передаются строками, бэкенд принимает перечисление через запятую), `useUnreadCountQuery` (без `enabled`-гейта, `staleTime` 30 c), `useNotificationRulesQuery` + мутации `useMarkNotificationReadMutation`, `useReadAllNotificationsMutation`, `useRetryNotificationMutation`, `useDeleteNotificationMutation`, CRUD правил. После read/read-all/retry/delete инвалидируются `qk.notificationsAll` и `qk.unreadCount`.
- `pages/notifications/notifications-page.tsx`: `FilterBar` (статус/канал/прочитанные), `Table width="max"` (событие, канал, тема, статус `Label`, время отправки, чтение/повтор/удаление в `RowActions`), `DataPagination`, `ConfirmDialog` на удаление, кнопка «Прочитать все» с показом количества. Broadcast-записи помечены в колонке адресата как «все пользователи».
- `pages/notifications/notification-rules-page.tsx` (admin): фильтры (событие/канал/активность), таблица правил (имя, событие, канал, условия, адресаты, активность, действия), `ConfirmDialog` на удаление, `notification-rule-form-modal.tsx` — RHF + zod: имя, событие (`Select` из 5 событий), канал (`Select` из 4), условные блоки порогов (`percentAtLeast` для `budget.threshold`, `balanceBelow` для `balance.low`, `daysLeftBelow` для `contract.expiring`, `throttleHours` всегда), произвольные условия (textarea `key: value`, JSON), адресаты (список строк: userId / e-mail / chat id / URL), шаблон темы, `Switch` активности. В PATCH отправляются только изменённые поля через `dirtyFields`, `subject: null` очищает тему.
- Маршруты: `notifications` (все аутентифицированные) и `notification-rules` (admin) в `app-root.tsx`; секции добавлены в `auth-store` (`SectionKey`, `emptyGrants`) и пробы `GET /notifications` / `GET /notification-rules` в `shared/lib/rbac.ts`. Страница правил открывается через пункт «Правила уведомлений» в меню шестерёнки навбара (`grants['notification-rules'] === true`).
- `app-navbar.tsx`: колокольчик (`Bell` из `@gravity-ui/icons`) с `useUnreadCountQuery` (`refetchInterval`), бейдж `NotificationBadge` из `@gravity-ui/components`, переход по клику на `navigate('notifications')`; при `grants.notifications !== true` колокольчик не рендерится.
- Иконка бейджа/`bellWrap` — новые стили в `app.module.css`; колокольчик скрыт на узких экранах (медиазапрос), чтобы не ломать шапку.

Stage Summary:
- Проверка: `bun run typecheck` — 0 ошибок; `bun run lint` — 0 errors, 22 warnings (известный паттерн `react-hooks/incompatible-library` на `watch()` в RHF-модалках, включая новую форму правил); `bun run build` — OK.
- DOM-пробы headless Chrome + CDP: admin — бейдж «9» в навбаре, после «Прочитать все» бейдж исчезает; входящие — 20 строк на странице + «Найдено: 93», фильтры и пагинация работают; страница правил показывает созданное правило, форма создания с `percentAtLeast=25` и точным условием `budgetId=1` отрабатывает, тема с подстановкой сохраняется; manager — «входящие» доступны, колокольчик и пункт «Правила уведомлений» скрыты, прямой переход на `#/notification-rules` даёт экран «Доступ запрещён». Probe-правило и созданные уведомления за собой удалены.
- Docs: `API.md` (раздел 20 «Notification — уведомления и правила» + строки в таблице ролей + TOC), `README.md` (возможности, консольные команды), `CHANGELOG.md`, `TZ.md` (блок статуса I с отклонениями), `AGENTS.md` («Нюансы этапа I»), Postman — папка Notification (12 запросов, переменные `notificationId`/`notificationRuleId`).

---
Task ID: 32
Agent: main (orchestrator)
Task: Этап M (сверх ТЗ). Шаблоны печатных документов (DocumentTemplate) — фронтенд + перенос справочника плейсхолдеров на страницу.

Work Log:
- `features/document-template/document-types.ts` — единый `DOCUMENT_TYPES` (4 вида с подписями) вместо дублирования списка в фильтре таблицы, форме и каталоге.
- `features/document-template/ui/placeholder-catalog.tsx` — справочник плейсхолдеров **вынесен из модалки на страницу**: карточка «Доступные плейсхолдеры» под таблицей шаблонов, `DataPagination`, свой `Select` вида документа, подсказка про `{{…}}`. При «Все виды» — свёрнутые `Disclosure` со счётчиками ключей, при конкретном виде — один раскрытый список. Запрос один: `GET /document-templates/placeholders` без вида отдаёт все виды сразу, `documentType` нужен только для подсветки.
- `ui/document-template-form-modal.tsx` — **единая** форма создания/правки (были отдельные upload/edit-модалки): `template` передаётся для edit-режима, в нём скрыты блок файла и тип документа (их меняют действия строки).
- `ui/template-file-field.tsx` — общий инпут файла с `TEMPLATE_ACCEPT = '.docx,.xlsx'`, `MAX_TEMPLATE_SIZE = 10_485_760`, `validateTemplateFile`/`nameFromFileName`; `ui/template-warnings.tsx` — предупреждение об `unknownPlaceholders` из ответа.
- Entities `entities/document-template.ts` дополнены `DocumentTemplateType`, `PlaceholderDefinition`, `PlaceholdersCatalog`, `CreateDocumentTemplatePayload`, `ReplaceDocumentTemplateFilePayload`, `UpdateDocumentTemplatePayload`; ключи `qk.documentTemplatesAll/documentTemplates/documentTemplate/documentTemplatePlaceholders`.
- Стили: `ui/document-templates-tab.module.css` (карточка каталога) и `ui/document-template.module.css` (модалка, высота выросла/унифицирована).

Stage Summary:
- Проверка: `bun run typecheck` — 0 ошибок; `bun run lint` — 0 errors, 30 warnings (известный паттерн `react-hooks/incompatible-library` на `watch()` в RHF-модалках); `bun run build` — OK.
- DOM-проба headless Chrome + CDP: порядок блоков вкладки `toolbar @192 → карточка таблицы @240 → карточка каталога @496`, 0 видимых строк до раскрытия, 19 ключей после раскрытия «Счёт», +13 по «Договору», 17 в «Счёт-фактура» (включая `{{amount.vat}}`); в модалке 0 узлов `[data-qa^=document-template-placeholder]`, высота 274 px. Артефакт проб: ранняя «вспышка» вкладки на «Системные» — следствие синтетического `element.click()` по попапу `Select`, на настоящих событиях мыши не воспроизводится.
- **Грабля `Disclosure`:** свёрнутое содержимое Gravity остаётся в DOM (`li` всех 4 видов есть, `getBoundingClientRect().height === 0`) — «свёрнутость» проверять по высоте/наличию в DOM, не по `textContent`; раскрывает клик по `button.g-disclosure__trigger` (клик по центру `section` не срабатывает).
- Docs: `README.md` (возможности, env `DOCUMENT_TEMPLATE_STORAGE_PATH`, структура фронта, команды `recurring:*`/`counterparty:clear`, ссылки на TZ/worklog/RELEASE-CHECK), `API.md` (оглавление: «Пагинация»/«Соглашения»; §30 — расположение справочника), `CHANGELOG.md` (перенос справочника + общий `document-types.ts`), `TZ.md` (раздел про DocumentTemplate сверх ТЗ, L3 → реализован, чек-лист Postman), `AGENTS.md` (локально: фактические пути/хуки/entities вместо устаревших). Postman — раздел Document Templates уже полный.

---
Task ID: 33
Agent: general-purpose (subagent)
Task: Карточка контакта — показывать дополнительные поля после импорта amoCRM, даже если определения недоступны.

Work Log:
- Причина: `ContactSidebar` рендерил `CustomFieldsCard` только при наличии активных `show_in_card` определений; значения из `GET /contacts/{id}` без доступного определения (архив/нет прав/импорт без справочника) не попадали в UI.
- `features/contacts/ui/contact-custom-fields.tsx` — отдельный компонент секции: грузит `/contact-custom-fields`, отделяет значения без определений, прокидывает loading/error/retry и рисует общий `CustomFieldsCard` с заголовком «Дополнительные поля».
- `features/custom-fields/lib/custom-fields.ts` — `customFieldFallbackLabel` (`client_segment` → «Client segment», `amo_field_42` → «Поле amoCRM #42») и `formatCustomFieldValueWithoutDefinition` (строки, числа, boolean, массивы; без угадывания денег/дат).
- `features/custom-fields/ui/custom-fields-card.tsx` — новые props `title`, `valuesWithoutDefinitions`, `loading`, `loadError`, `onRetry`; fallback-строки с `data-fallback`, ошибка справочника не скрывает значения, кнопка «Повторить».
- `ContactSidebar` заменяет встроенную логику на `<ContactCustomFields contact={contact} />`; экспорт из `features/contacts/ui/index.ts`. API-контракты и сущности не менялись.

Stage Summary:
- Проверка: `bun run typecheck` — 0 ошибок; `bun run lint` — 0 ошибок; Vitest `custom-fields.test.ts`, `custom-fields-card.test.tsx`, `contact-custom-fields.test.tsx` — 13 тестов passed; полный `bun run test` — 48 файлов / 247 тестов passed. `bun run build` — OK в temp-копии `/tmp/opencode/finance-frontend-build` (node_modules через hardlink, живой `.next` не тронут).
- Docs: `docs/frontend.md` (карточки и fallback), `CHANGELOG.md` (Unreleased). Изменения не закоммичены.
