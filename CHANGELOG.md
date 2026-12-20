# Changelog

Все значимые изменения проекта Finik. Формат — [Keep a Changelog](https://keepachangelog.com/ru/1.1.0/).
Версии следуют [SemVer](https://semver.org/lang/ru/).

## [Unreleased]

### Added
- **ФОТ: этап 8 — отпускные, пособия, расчёт при увольнении, удержания и
  отчётность НДФЛ.** Добавлены таблицы `vacation_calculations`,
  `employee_benefits` + `benefit_accruals`, `severance_calculations`,
  `enforcement_documents` + `enforcement_withholdings`,
  `payroll_income_entries`, `payroll_report_exports`; `payroll_payments`
  получил additive-поля `deduction_amount`/`payable_amount` (legacy-строки не
  пересчитываются). Отпускные: средний заработок 12 месяцев/29,3 с неполными
  месяцами, исключениями из политики и ручными override, статусы
  `draft/approved/paid/cancelled`, пересечение — `409`, выплата через
  `TransactionService` на `payableAmount`, вкладка «Отпускные» в UI и карточке.
  Пособия: беременность/роды 140/156/194 дня, 2 года/исключённые дни, лимиты и
  МРОТ; уход до 1,5 лет 40 % с минимумами/максимумом и месячным графиком;
  режимы `informational` (по умолчанию, без расходов/НДФЛ/взносов) и
  `employer_paid` (выплата и налоги по настройкам), ручные корректировки,
  вкладка «Пособия» с маркером режима. Расчёт при увольнении: средний дневной
  по рабочим дням 12 месяцев, выходное пособие с кратностью и освобождением в
  пределах лимита/3 средних заработков, компенсация неиспользованного отпуска
  (авто из утверждённых отпусков или вручную), статусы/выплата, предзаполнение
  из приказа об увольнении. Исполнительные документы и журнал удержаний:
  проценты/фиксированная сумма, приоритеты и пропорциональное распределение,
  капы 50/70 % из политики, перенос долга, additive `deductionAmount` и
  `payableAmount` для зарплаты/отпускных/пособий/расчёта при увольнении,
  реестр CSV/JSON и отметка перечисления. НДФЛ: единый регистр
  `payroll_income_entries` с настраиваемыми кодами доходов, предпросмотр
  6-НДФЛ/2-НДФЛ, локальный XML-экспорт через вложения с реестром и повторным
  скачиванием, проверка обязательных данных (ИНН из документа `inn`,
  `birthDate`, `address`, статус, коды) → `422`, legacy-предупреждение.
  Новые маршруты `payroll/vacation/*`, `payroll/benefit/*`,
  `payroll/severance/*`, `payroll/enforcement-document/*`,
  `payroll/enforcement/*`, `payroll/tax-report/*` (admin/accountant, manager —
  `403`); без автоматической отправки в ФНС/СФР/банки. Unit/Api/Vitest-тесты,
  Swagger OA, документация и UI-вкладки «Отпускные», «Пособия», «Увольнение»,
  «Удержания», «Отчётность НДФЛ» на `#/payroll` и в карточке сотрудника.
- **ФОТ: больничные листы (этап 7).** Таблица `sick_leaves` с черновиком/утверждением/отменой,
  ручными доходами за два расчётных года и стажем, снимком расчёта `breakdown`
  (средний дневной заработок с предельными базами политики, МРОТ-минимум,
  проценты 60/80/100 по стажу и настраиваемые ставки причин, разбивка по месяцам,
  первые дни работодателя и информационная доля СФР, НДФЛ по частям, взносы
  только на долю работодателя). Маршруты `payroll/sick-leave/*`: список,
  предварительный расчёт `POST /payroll/sick-leaves/calculate`, CRUD черновика,
  утверждение с проверкой пересечений/дублей номера и отмена (блокируется при
  пересечении с выплаченным начислением). Утверждённые больничные включаются в
  расчёт/пересчёт начислений ФОТ долей работодателя без двойного вычета дней с
  отсутствиями; выплаченные начисления не пересчитываются (предупреждение).
  Расширена конфигурация политики ФОТ (`sickLeaveBaseLimits`,
  `sickLeaveExperienceRules`, `sickLeaveCauseRatesBps`), политика/права
  admin/accountant, UI-вкладка «Больничные» на `#/payroll` и в карточке
  сотрудника, тесты Unit/Api/Vitest.
- **ФОТ: статутный расчёт РФ (этап 6).** Добавлены эффективные политики ФОТ
  (`payroll_policies`, прогрессивный НДФЛ, тарифы и предельная база взносов,
  МРОТ, районный коэффициент), производственный календарь
  (`production_calendar_days`), налоговые профили сотрудников
  (`employee_payroll_profiles`) и корректировки (`payroll_adjustments`).
  Расчёт начислений стал пропорциональным по рабочим дням с учётом частичного
  приёма/увольнения и отсутствий, оклад берётся из активных трудовых договоров
  (fallback `Employee.salary`), НДФЛ и взносы считаются нарастающим итогом с
  начала года; снимок расчёта сохраняется в `payroll_payments.breakdown`,
  `policy_id`/`recalculated_at`. Старые начисления остаются legacy без
  бэкфилла. Новые маршруты: `GET/POST/PATCH /payroll/policies`,
  `GET /payroll/policies/current`, `GET/PUT /payroll/calendars/{year}`,
  `GET/PUT /payroll/profiles/{employeeId}`,
  `GET/POST/PATCH/DELETE /payroll/adjustments`, `POST /payroll/{id}/recalculate`;
  мутации политик/календаря — admin, чтение — admin/accountant. Исправлен
  `totalCost` отчёта по ФОТ (`gross + contributions`), демо-сиды заполняют
  политику, календарь и профили идемпотентно; UI `#/payroll` получил детали
  расчёта, пересчёт и вкладки настроек.
- **Календарь кадровых событий и уведомления (модуль «Сотрудники»).** Добавлен
  `GET /employees/calendar?from=&to=&types=` (`employee/calendar/index`, admin/manager/accountant):
  дни рождения, годовщины, испытательный срок, окончание договоров, истекающие
  документы/сертификаты/согласия и отсутствия, стабильная сортировка. В
  `NotificationEvent` добавлены `employee.document_expiring`,
  `employee.contract_expiring`, `employee.probation_ending`, `employee.birthday`
  (с текстами и `requiresScan()`), консольная команда `employee:scan` с
  дедупликацией. UI: раздел «Календарь кадров» (`#/employees/calendar`, скрыт
  при отключённом `employee`), вкладка «Отсутствия» и ссылка на начисления
  сотрудника в карточке, виджет «Кадровые события (30 дней)» на дашборде;
  PayrollPage понимает `?employeeId=`.
- Модуль «Сотрудники»: анкета сотрудника — образование, сертификаты, воинский учёт, согласия (отзыв без удаления) и контакты; вкладка «Анкета» в карточке, права чтения для бухгалтера и изменения для admin/manager.
- Модуль «Сотрудники»: штатное расписание — должности, штатные единицы, покрытие/вакансии, назначение и освобождение сотрудников; раздел `#/staffing` и блок в карточке сотрудника.

- **Кадровые договоры, приказы и история** (модуль «Сотрудники»): договоры с допсоглашениями, запрет двух активных основных договоров (409), расторжение по приказу; кадровые приказы с подписанием и PDF по шаблону `hr-order-{type}` (422 без шаблона), автозапись истории по изменениям должности/оклада/статуса и событиям договоров/приказов; вкладки карточки сотрудника и RBAC (manager — кадровые операции, accountant — чтение, admin — всё).

- **Модуль «Сотрудники»: документы сотрудников.** Выделен backend-модуль
  `Employee` (префиксы `employee`, `employee-user`, `employee-document-kind`)
  и RBAC-права `employee/document/*`, `employee-document-kind/*`. Добавлены
  справочник видов документов (8 базовых видов создаются миграцией и
  идемпотентно `db:seed`) и документы с сериями/номером, сроком действия,
  вложением, архивом и уникальностью `(employee, kind, number)`. API:
  `GET/POST/PATCH /employee-document-kinds`, `GET/POST/PATCH/DELETE
  /employees/{id}/documents`, `GET /employees/documents/expiring?days=30`.
  Вложения расширены типом `employee` и опциональным `meta` (в т.ч.
  `meta.documentId`). В карточке сотрудника добавлена вкладка «Документы» с
  формой, загрузкой файла и бейджем истекающего срока; вкладка скрыта без
  права чтения. Бухгалтер имеет read-only доступ к кадровым документам,
  manager — к справочнику только на чтение, мутации видов — admin.
- **Стадии задач по рабочим пространствам.** Добавлены `task_stages` и
  CRUD `/task-stages` (`task-stage/*`: чтение admin/manager/accountant,
  мутации admin), reorder стадий и `409` при использовании/последней стадии.
  У пространства появились `doneStageId`/`cancelledStageId`; миграция создаёт
  по 5 базовых стадий в каждом пространстве и переносит существующие задачи.
  Задачи получили `stageId`/`stage`; `POST/PATCH /tasks`, `move` и
  `bulk-status` принимают `stageId`, `complete`/`reopen` работают через
  указатели пространства, legacy `status` синхронизируется для обратной
  совместимости. В «Настройки → Задачи» добавлена подвкладка «Стадии»
  (crud/reorder, read-only для manager/accountant), в форме пространства —
  выбор стадий завершения/отмены. На `/tasks` канбан строится по стадиям
  выбранного пространства, drag&drop отправляет `stageId`, в «Моих задачах»
  показывается таблица с колонкой «Стадия»; диалог создания и карточка задачи
  позволяют выбрать стадию. Обновлены ленты сделки/контакта, проектные задачи,
  подзадачи, экспорт и e2e-моки.
- **Imbox: редизайн страницы.** Правая панель свойств объединяет вкладки
  «Клиент», «Сделки», «Обращение» и «Заметка» с сохранением активной вкладки
  в URL и localStorage. Сообщения сгруппированы по датам, поддерживают
  кликабельные ссылки и виртуализацию длинных историй. Вместо недоступной
  формы ответа показываются причина и альтернативные действия; добавлены
  подтверждения закрытия обращения и создания сделки, копирование контактов,
  доступные вкладки, touch-targets и поддержка `prefers-reduced-motion`.
- **Imbox: сворачиваемый список и вложения из amoCRM.** На desktop/tablet
  список диалогов автоматически сворачивается при открытии беседы (и
  разворачивается кнопкой в шапке; мобильная навигация без изменений).
  CSV-импорт скачивает файлы из столбца `Медиа` в `imbox_attachments` и
  отдаёт их через `GET /imbox/attachments/{id}/download`; ошибки скачивания
  не откатывают импорт и повторяются при следующем запуске.
- **Imbox: панель сделок клиента.** В свойствах открытого диалога внизу
  добавлена секция «Сделки»: показывает сделки контакта и компании (с
  объединением и дедупликацией), позволяет создать сделку с предзаполненными
  контактом/компанией. Если у диалога ещё нет привязанной сделки, созданная
  автоматически привязывается к нему.
- **Рабочие пространства задач.** Задачи получили общее для компании
  пространство (`task_workspaces`, `tasks.workspace_id`): миграция создаёт
  дефолтное «Общие задачи» и переносит в него существующие задачи, `db:seed`
  восстанавливает дефолт. CRUD пространств — `/task-workspaces`
  (`task-workspace/*`, мутации admin, чтение admin/manager/accountant),
  удаление дефолтного или используемого пространства — `409` с `usageCount`.
  `GET /tasks` и `/tasks/board` фильтруют по `workspaceId`; режим
  `mine=assignee` отдаёт строго задачи-назначения пользователя (в отличие от
  прежнего `mine=1` «исполнитель или автор»). На `/tasks` появился селектор
  «Мои задачи» + пространства (выбор в localStorage и hash
  `?workspace=`), создание из активного пространства/дефолта, смена
  пространства в карточке задачи; в «Настройки → Задачи» — подвкладка
  «Пространства» с CRUD и read-only для manager/accountant.

- **Оркестратор установки и удаления build-time пакетов.**
  `bin/finik-modules install|remove <ключ|composer-пакет>` обновляет корневой
  `composer.json`/`composer.lock`, frontend workspace-зависимость и
  `bun.lock`, перегенерирует артефакты, при необходимости собирает образы и
  деплоит их по SSH. Поддерживаются `--dry-run`, `--build`, `--deploy`,
  `--keep-sources`, `--tag`, `--host`, `--ssh-key`, `--ssh-user`,
  `--remote-dir`, `--compose`, `--app-image`, `--frontend-image`,
  `--health-url` и `--json`. Манифесты резервируются и восстанавливаются при
  ошибке; данные БД не удаляются. Если исходники пакета были удалены обычным
  `remove`, `install` восстанавливает их из `git HEAD`.
- **Метаданные build-time пакетов в реестре модулей и настройках.** `GET /modules`
  теперь возвращает необязательный объект `package` (имя и версия Composer-пакета,
  ревизия, frontend-пакет и каталог, путь миграций, слоты). Вкладка «Модули»
  показывает эти данные в карточке и диалоге «Подробнее» и поясняет разницу между
  runtime-переключателем и установкой/удалением пакета через пересборку образа.
  Для core-модулей поле `package` равно `null`; API и данные не меняются.
- **Read-only проверка подключения build-time пакетов.** `bin/finik-modules doctor`
  (и `doctor --json`) проверяет Composer path-репозиторий и `require`, наличие
  frontend workspace-пакета и зависимость в `frontend/package.json`, а также
  актуальность сгенерированных артефактов. Команда ничего не меняет и завершается
  с кодом 1 при расхождениях.
- **Read-only статус build-time пакетов.** `bin/finik-modules status`
  (и `status --json`) показывает установленные пакеты с манифестом
  `extra.finik-module`: ключ, Composer-пакет, версию, ревизию, число команд,
  каталог миграций, а также актуальность сгенерированных артефактов.
  Команда ничего не устанавливает и не меняет; при устаревших артефактах
  завершается с кодом 1.

### Changed

- **Imbox: предупреждение OAuth amoCRM перенесено в настройки CRM.** Со
  страницы Imbox полностью убран баннер OAuth (переавторизация, статус
  подключения и подсказка для не-админов). Предупреждение и кнопка
  авторизации теперь показываются только в «Настройки → CRM → Интеграция»
  в карточке «Подключение amoCRM»; после OAuth возврат ведёт на подвкладку
  «Интеграция».

- **Imbox: backend-модуль вынесен в Composer-пакет `finik/module-imbox`.**
  Исходники перенесены в `modules/backend/imbox/src`, миграции — в
  `modules/backend/imbox/migrations`, DI-привязки и маршруты — в
  `modules/backend/imbox/config`. Namespace `App\Module\Imbox` сохранён,
  маршруты `/imbox/*` (порядок, методы, имена и middleware) и команда
  `imbox:import-chats` не изменились; команда регистрируется из манифеста
  пакета. Cycle находит сущности через `@root/modules/backend`, Swagger
  обходит `Api`-каталог пакета, миграции учитываются в `/ready`, а
  `frontendPackage`/`frontendPath` переехали из `config/modules/core.php`
  в манифест пакета. Реестр модулей, миграций, команд и frontend-артефакты
  перегенерированы; API-контракты, права и поведение не изменились.

- **Frontend: Imbox вынесен в build-time пакет `@finik/feature-imbox`.**
  Лента диалогов Imbox и блок последних диалогов перенесены в Bun-workspace
  `frontend/packages/feature-imbox`. Ядро больше не импортирует
  `features/imbox` и `pages/imbox` статически: маршрут `imbox` рендерит
  `ImboxPage` через `ModuleSlot`, а карточки контакта, контрагента и сделки —
  `ImboxRecentConversations` с прежними пропсами. Модуль `imbox` объявляет
  `frontendPackage`/`frontendPath` в манифесте (после backend-экстракции —
  `finik/module-imbox`), поэтому пакет попадает в
  `module-exports.generated.ts`. API-контракты, права, маршруты и поведение не
  изменились.

- **Frontend: CRM Automation вынесена в build-time пакет
  `@finik/feature-crm-automation`.** Список правил, конструктор правила,
  журнал срабатываний и dry-run перенесены в Bun-workspace
  `frontend/packages/feature-crm-automation`. Ядро больше не импортирует
  `features/crm-automation` и `pages/crm-automation` статически: маршруты
  `crm-automation`, `crm-automation-new` и `crm-automation-rule` рендерят
  `CrmAutomationPage`/`CrmAutomationRuleEditorPage` через `ModuleSlot` с
  сохранением key-контекста редактора. Core-модуль `crm-automation` объявляет
  `frontendPackage`/`frontendPath` в `config/modules/core.php`, поэтому пакет
  попадает в `module-exports.generated.ts`, не становясь Composer-пакетом и
  записью `modules.lock.json`. Генератор также пропускает импорт frontend-пакета,
  если по `frontendPath` нет `package.json` (пакет не установлен). API-контракты,
  права, маршруты и поведение не изменились.

- **Frontend: Bizon365 вынесен в build-time пакет `@finik/feature-bizon365`.**
  Настройки Bizon365, вкладка контрагента и страница вебинаров перенесены в
  Bun-workspace `frontend/packages/feature-bizon365`. Ядро больше не импортирует
  `features/bizon365` и `pages/bizon365` статически: настройки и карточка
  контрагента используют `ModuleSlot` (`Bizon365SettingsTab`,
  `Bizon365CounterpartyTab`), а маршрут `bizon365-webinars` рендерит
  `Bizon365WebinarsPage` из сгенерированного реестра. Манифест
  `finik/module-bizon365` объявляет `frontendPath:
  "packages/feature-bizon365"`, поэтому пакет попадает в
  `module-exports.generated.ts` вместе с остальными модулями. API-контракты,
  права, маршруты и поведение не изменились.

- **Frontend: Salebot вынесен в build-time пакет `@finik/feature-salebot`.**
  Настройки Salebot, вкладка контрагента и страница клиентов перенесены в
  Bun-workspace `frontend/packages/feature-salebot`. Ядро больше не импортирует
  `features/salebot` и `pages/salebot` статически: настройки и карточка
  контрагента используют `ModuleSlot` (`SalebotSettingsTab`,
  `SalebotCounterpartyTab`), а маршрут `salebot-clients` рендерит
  `SalebotClientsPage` из сгенерированного реестра. Манифест
  `finik/module-salebot` объявляет `frontendPath: "packages/feature-salebot"`,
  поэтому пакет попадает в `module-exports.generated.ts` вместе с остальными
  модулями. API-контракты, права, маршруты и поведение не изменились.

- **Frontend: CRM вынесен в build-time пакет `@finik/feature-crm`.** Настройки
  CRM, справочники (воронки, стадии, типы, теги, валюты), пользовательские
  сопоставления, 1С и вкладка «Сделки из CRM» карточки контрагента перенесены
  в Bun-workspace `frontend/packages/feature-crm`. Ядро больше не импортирует
  `features/crm` статически: настройки и карточка контрагента используют
  `ModuleSlot` (`CrmSettingsTab`, `CounterpartyCrmEventsTab`), а реестр
  `module-exports.generated.ts` импортирует пакет благодаря `frontendPath` в
  манифесте `finik/module-crm`. `entities/crm.ts` остаётся в ядре как общий
  контракт типов и мапперов; общий CSS справочников вынесен в `shared/ui`.
  API-контракты, права и поведение не изменились.

- **Frontend: первый build-time пакет UIS и слоты модулей.** UIS-фронтенд
  (настройки, журнал звонков, click-to-call, типы и хуки `/uis/*`) перенесён в
  Bun-workspace `frontend/packages/feature-uis` (`@finik/feature-uis`).
  `frontend/package.json` получил `workspaces: ["packages/*"]` и зависимость
  `workspace:*`, а Next собирает исходники пакета через `transpilePackages`.
  Ядро больше не импортирует пакет статически: настройки, карточка сделки и
  вкладка «Звонки» контрагента используют `ModuleSlot`, который читает
  сгенерированный `frontend/src/finik/app/module-exports.generated.ts`.
  Генератор `bin/finik-modules` добавляет в реестр только манифесты с
  `frontendPath`; если таких пакетов нет, реестр пуст и слоты ничего не
  рендерят. Пропсы, права, API-контракты и поведение UIS не изменились.

- **CRM: интеграция amoCRM вынесена в отдельный Composer-пакет.** Исходники
  подключения, импорта, пользовательского маппинга, Amo-контроллеров,
  сервисов, сущностей и репозиториев перенесены в
  `modules/backend/crm-amocrm` (`finik/module-crm-amocrm`, namespace
  `App\Module\Crm` сохранён). Пакет добавляет 11 маршрутов `/crm/amocrm/*`
  и семь команд `crm:amocrm:*` через `extra.config-plugin`; контракты и
  репозитории, нужные Imbox, остались в `finik/module-crm`. `AmoCrmProvider`
  регистрируется DI-тегом `crm-provider` из пакета. Миграции пока остаются в
  `finik/module-crm`, чтобы сохранить их порядок.

- **CRM: драйвер Битрикс24 вынесен в отдельный Composer-пакет, реестр
  провайдеров собирается через DI-тег.** `Bitrix24Provider` перенесён в
  `modules/backend/crm-bitrix24` (`finik/module-crm-bitrix24`, namespace
  `App\Module\CrmBitrix24`); `AmoCrmProvider` перенесён в
  `finik/module-crm-amocrm`. Оба драйвера регистрируются DI-тегом `crm-provider`, а
  `CrmProviderRegistry` получает их через `TagReference`, поэтому новый
  CRM-провайдер подключается своим `extra.config-plugin` без правки реестра.
  Пакет не объявляет `extra.finik-module`, не входит в реестр модулей и не
  меняет сгенерированные артефакты; коды провайдеров (`amocrm`, `bitrix24`),
  маршруты webhook'ов и поведение нормализации не изменились.

- **CRM: backend-модуль вынесен в Composer-пакет.** Исходники перенесены в
  `modules/backend/crm/src`, 12 миграций — в
  `modules/backend/crm/migrations`, DI-привязки, маршруты и события — в
  `modules/backend/crm/config` и подключаются через `extra.config-plugin`.
  Namespace `App\Module\Crm` сохранён, поведение маршрутов (`crm/*` и
  `GET /counterparties/{id}/crm-events`), DI-привязок (включая
  `AmoReadApiFactoryInterface` для Imbox) и обработки webhook не изменились.
  Две общие команды `crm:webhook:generate` и `crm:event:replay` объявлены в
  манифесте пакета и попадают в `config/console/commands.generated.php`;
  `crm-automation` остаётся в ядре.
  Пакет `finik/module-crm` подключён path-репозиторием Composer с symlink;
  реестр модулей, миграций и фронтенд-артефакты генерируются из
  `extra.finik-module`.

- **Bizon365: backend-модуль вынесен в Composer-пакет.** Исходники перенесены
  в `modules/backend/bizon365/src`, миграция — в
  `modules/backend/bizon365/migrations`, DI-привязки и маршруты — в
  `modules/backend/bizon365/config` и подключаются через `extra.config-plugin`.
  Namespace `App\Module\Bizon365` сохранён, поведение маршрутов (`bizon365/*`)
  и DI-тег `crm-automation-metrics` не изменились. Пакет
  `finik/module-bizon365` подключён path-репозиторием Composer с symlink;
  реестр модулей, миграций и фронтенд-артефакты генерируются из
  `extra.finik-module`.

- **Salebot: backend-модуль вынесен в Composer-пакет.** Исходники перенесены
  в `modules/backend/salebot/src`, миграция — в
  `modules/backend/salebot/migrations`, DI-привязки, маршруты и слушатель — в
  `modules/backend/salebot/config` и подключаются через `extra.config-plugin`.
  Namespace `App\Module\Salebot` сохранён, поведение маршрутов (`salebot/*`,
  включая `Idempotency-Key` у `POST /salebot/clients/{id}/send-message`) и
  подписка на `BusinessEvent` не изменились. Команда `salebot:sync-clients`
  теперь объявлена в манифесте пакета и попадает в
  `config/console/commands.generated.php`. Пакет `finik/module-salebot`
  подключён path-репозиторием Composer с symlink; реестр модулей, миграций и
  фронтенд-артефакты генерируются из `extra.finik-module`.

- **UIS: backend-модуль вынесен в Composer-пакет.** Исходники перенесены в
  `modules/backend/uis/src`, миграция — в `modules/backend/uis/migrations`,
  DI-привязки, маршруты и слушатель — в `modules/backend/uis/config` и
  подключаются через `extra.config-plugin`. Namespace `App\Module\Uis`
  сохранён, поведение маршрутов (`uis/*`, включая `Idempotency-Key` у
  `POST /uis/callback`) и подписка на `BusinessEvent` не изменились. Cycle
  находит сущности пакета через `@root/modules/backend`, Swagger обходит
  `Api`-каталоги пакета, а миграция учитывается в `/ready`. Пакет
  `finik/module-uis` подключён path-репозиторием Composer с symlink; реестр
  модулей, миграций и фронтенд-артефакты теперь генерируются из
  `extra.finik-module`. Production-образ копирует `/app/modules`, иначе
  symlink-пакет из `vendor` остаётся без исходников.

### Fixed

- **CI: публикация образов в GitVerse Registry большими слоями и квота.**
  `crane push` отправлял каждый blob одним `PATCH`, и после обновления
  `oven/bun:1-slim` новый базовый слой (~82 МБ) получал `413` от QRATOR;
  кроме того, общая квота registry — 320 MiB на все container-пакеты, и
  новые слои не помещались при старых blob'ах. Workflow `publish-images`
  теперь публикует tar-архивы Kaniko через
  `.gitverse/scripts/push_image_chunked.py`: скрипт удаляет blob'ы, на которые
  ссылались только перезаписываемые теги, загружает blob'ы через Docker
  Registry API v2 чанками по 8 МиБ и ставит manifest под тегами SHA и
  `latest` (старый manifest перезаписываемого тега на время загрузки может
  быть недоступен).
- **UIS: настройки без `APP_MASTER_KEY`.** `GET /uis/settings` больше не
  падает с 500, если мастер-ключ не задан: webhook-URL не генерируется,
  ответ содержит `webhookConfigured=false` и `webhookError`, а вкладка
  настроек показывает предупреждение. Сохранение access-токена без ключа
  возвращает 422 с пояснением вместо необработанного исключения.
- **Frontend Docker-сборка с workspace-пакетами.** `frontend/Dockerfile`
  копирует каталог `packages` до `bun install --frozen-lockfile`, иначе
  Docker-сборка падала на отсутствующих workspace-пакетах
  `@finik/feature-*`, хотя они перечислены в `bun.lock`.
- **Карточка контакта: сделки и диалоги.** Счётчик «Сделки» в ленте контакта
  стал ссылкой на `#/deals?view=table&contactId={id}` (таблица с фильтром по
  основному контакту сделки); пустой правый блок «Сделки» убран. Клик по
  диалогу в блоке «Диалоги» открывает именно это обращение
  (`#/imbox?conversation={id}`), а не общий список Imbox.
- **Imbox: OAuth scope из claim `scopes`.** Парсер access-токена amoCRM теперь
  читает фактически выданные права из claim `scopes` (массив), сохраняя
  поддержку старого claim `scope` (строка через пробел). Это убирает ложную
  ошибку «Не удалось определить фактические scope» для свежих токенов amoCRM и
  показывает точную причину: в токене отсутствует `external_chat_history`.

### Added

- **CRM-автоматизация: опциональные метрики интеграций.** Провайдеры метрик
  Salebot, Bizon365 и UIS больше не внедряются напрямую в
  `CrmAutomationEntityGateway`. Добавлен нейтральный контракт
  `CrmAutomationMetricsProviderInterface` и реестр с DI-тегом
  `crm-automation-metrics`; каждый модуль регистрирует свой адаптер, а шлюз
  объединяет уже префиксованные ключи снимка. Если интеграция не установлена,
  автоматизация продолжает работать без её метрик.

- **Модули: build-time пакеты и генератор артефактов.** Добавлены манифест
  `extra.finik-module`, загрузчик и генератор `bin/finik-modules`
  (`generate|check|plan`), build-time артефакты реестра, миграций, команд,
  frontend-пакетов и `modules.lock.json`, таблица `module_installations` и
  разделение реестра на `core.php` + `generated.php`. Runtime-переключатели
  `module_states` сохранены; установка и удаление кода выполняются пересборкой
  образа, а не `PATCH /modules/{key}`. Добавлен CI-workflow `modules-ci` с
  проверкой артефактов, backend/frontend и наборами модулей `core`,
  `core+uis`, `core+all`.

- **Сделки: фильтр по контакту.** `GET /deals` принимает `contactId` и
  фильтрует по `deals.contact_id` (как `GET /contacts/{id}/feed`), сохраняя
  постраничный `total`. В SPA фильтр передаётся в URL
  (`#/deals?view=table&contactId={id}`), принудительно включает таблицу и
  показывает сбрасываемый баннер «Сделки контакта #N»; в persisted
  `deals-view-store` контакт не сохраняется.

- **Imbox: импорт исторических чатов из CSV.** Добавлена консольная команда
  `imbox:import-chats`, которая загружает выгрузку чатов amoCRM в
  `imbox_conversations`, `imbox_messages` и участников. Поддерживаются
  `--dry-run`, `--limit`, `--status`, `--force-status`, `--include-empty`,
  `--responsible-map`, `--backfill-responsible` и `--account-id`. Импорт
  идемпотентен, исторические сообщения создаются с исходными датами и
  прочитанными, ответственные сопоставляются с пользователями Finik по ФИО и
  `crm_user_mappings`, а несопоставленные сделки сохраняются как беседы без
  сделки. Каналы `ru.mobilon.services`/`ru.mobilon.max` распознаются как MAX,
  `com.wazzup24.wz` — как WhatsApp.

- **Сотрудники: карточка `#/employees/{id}` и расширенный профиль.** Список
  сотрудников стал навигационным: строка (и мобильная карточка) ведёт в
  карточку, в списке появилось подразделение, а меню действий убрано. Карточка
  показывает личные данные, работу, оплату труда и историю аудита; действия
  «Изменить», «Уволить» (с подтверждением) и «Удалить» (в меню «…») учитывают
  права. API `GET/POST/PATCH /employees` получил обратносовместимые поля
  `phone`, `email`, `birthDate`, `managerId`/`managerName`, `employmentType`,
  `schedule`, `probationEndDate`, `address`; `manager_id` — FK на
  `employees(id)` с `ON DELETE SET NULL`. Форма сотрудника валидирует телефон
  `+7XXXXXXXXXX`, email, дату рождения в прошлом и запрещает выбрать
  руководителем самого себя.

- **Аудит: редизайн журнала и расширение API.** `GET /audit` принимает
  обратносовместимые `sort=createdAt|user` и `order=asc|desc` (по умолчанию
  `createdAt desc`); в ответ добавлены `userName`/`userEmail` автора (null для
  системных записей и удалённых пользователей). Страница `#/audit` получила
  компактные фильтры с пресетами периода и синхронизацией в hash-URL,
  группировку по дням, сортировку по дате/пользователю, мобильные карточки,
  человекочитаемые названия сущностей/полей и структурированный дифф
  «было → стало» с code-блоком и копированием JSON.

- **Сотрудники: опциональная привязка к системным пользователям.** Новый
  admin-only маршрут `PUT /employees/{id}/user` (`employee-user/update`)
  связывает карточку сотрудника с учётной записью (`employees.user_id`,
  nullable, `ON DELETE SET NULL`). Один пользователь — не более одного
  сотрудника (частичный уникальный индекс); уволенному сотруднику назначить
  пользователя нельзя (`409 EMPLOYEE_TERMINATED`), отвязать — можно. В списке
  сотрудников admin видит колонку «Пользователь», в карточке — «Привязать
  сотрудника» / «Открыть профиль» (переиспользован `UserViewModal`) /
  «Изменить привязку» / «Отвязать». Для остальных ролей блок и колонка скрыты,
  `GET /users` не запрашивается.

- **CRM: маппинг пользователей amoCRM → Finik и ответственный в сделках.**
  Новая admin-вкладка `Настройки → CRM → Пользователи` сопоставляет
  пользователей из сырого архива amoCRM с сотрудниками Finik
  (`GET/PUT/DELETE /crm/amocrm/user-mappings`). При загрузке сделок
  `crm:amocrm:load --entity=leads` проставляет `deals.responsible_id` по
  непустому маппингу; без маппинга существующий ответственный не меняется.
  Для уже загруженных сделок добавлена команда
  `crm:amocrm:apply-user-mappings` (читает raw-сделки один раз, без полного
  re-import). Миграция не требуется — таблица `crm_user_mappings` уже была.
- **Imbox: OAuth-статус по фактическим scope из JWT.** `GET /imbox/amocrm/oauth/status`
  больше не доверяет сохранённым в БД scope: выданные права читаются из claim
  `scope` действующего access-токена (резерв — ответ OAuth) при обмене кода,
  refresh и проверке статуса. Если `external_chat_history` отсутствует или
  список получить не удалось, токен помечается `invalid`, а `reauthRequired`
  становится `true`. Ошибка **403 `Invalid scope`** от
  `GET /api/v4/talks/{id}/messages` теперь сохраняется в подключении, убирает
  `external_chat_history` из scope и больше не оставляет UI в состоянии
  «подключено». Миграция не требуется.
- **Сделки: фильтры «Только свежие» / «Только мои» и ограничение видимости
  для менеджеров.** `GET /deals` и `GET /deals/kanban` принимают `fresh=1`
  (обновлены за 30 дней), `updatedFrom=Y-m-d`, `mine=1`, `responsibleUserId`
  (синоним `responsibleId`). Фильтры применяются к таблице, постадийным
  страницам канбана и суммам колонок. Новая admin-настройка
  `crm.managers_see_only_own_deals` («Менеджеры видят только свои сделки»,
  дефолт `false`) ограничивает manager списком/канбаном/карточкой/экспортом
  и мутациями чужих сделок (`404`); admin всегда видит всё, accountant не
  ограничивается. Настройка доступна в `Настройки → CRM → Основные`,
  `PATCH /settings/...` и `PATCH /crm/settings`.
- **Канбан сделок: виртуализация и постраничная загрузка.** Колонка больше не
  рендерит все 13 000+ карточек: в DOM живут только видимые строки + overscan
  (`@tanstack/react-virtual`), первая страница — 50 сделок на стадию, следующие
  50 догружаются у конца списка. `GET /deals/kanban` получил обратносовместимый
  `includeDeals=false` (только метаданные колонок + `total`), карточки грузятся
  через существующий постраничный `GET /deals?pipelineId=&stageId=&page=&perPage=`.
  Drag&drop сохранён через `DragOverlay`, активная строка не размонтируется при
  автоскролле; optimistic move обновляет загруженные страницы колонок.
- **amoCRM: связи сделок с контактами.** Выгрузка сделок запрашивает
  `with=contacts,catalog_elements`; для старого raw-архива добавлена опция
  `crm:amocrm:extract --refresh-links` (Entity Links API, без повторной
  загрузки карточек). Новая таблица `deal_contacts` хранит все связи и
  `is_main`, `deals.contact_id` остаётся основным контактом. `crm:amocrm:verify`
  сравнивает raw-связи с локальными, добавлена диагностика
  `crm:amocrm:verify-links`.
- **Карточка контакта: дополнительные поля после импорта.** Значения
  `customFields` из `GET /contacts/{id}` больше не пропадают, если для них нет
  доступного определения в `/contact-custom-fields` (поле архивировано,
  импортировано без справочника или недоступно роли). Секция «Дополнительные
  поля» показывает такие значения с подписью из code (`client_segment` →
  «Client segment», `amo_field_42` → «Поле amoCRM #42»), сохраняет
  человекочитаемые названия и форматирование для известных определений,
  показывает загрузку и ошибку справочника с повтором.
- **CRM → Интеграция: запуск миграции из UI.** В блоке «Миграция из amoCRM»
  добавлены кнопки «Извлечь из amoCRM» и «Загрузить в Finik» (admin-only):
  `POST /crm/amocrm/import/extract` и `POST /crm/amocrm/import/load`
  синхронно запускают те же сценарии, что CLI-команды без аргументов, и
  возвращают `totals` (extracted/loaded/skipped/failed) + список `runs`.
  После запуска история обновляется; при отсутствии подключения кнопки
  заблокированы с подсказкой.
- **Imbox (диалоги).** Read-only импорт бесед и истории сообщений из amoCRM:
  таблицы `imbox_conversations`, `imbox_messages`,
  `imbox_conversation_participants`, `POST /imbox/sync` (admin), фильтры,
  статусы, избранное, прочитанность и привязка к сделке/контакту/контрагенту.
  Страница `#/imbox` в стиле imBox без composer; блоки «Диалоги» в карточках
  сделки, контакта и контрагента.
- **Imbox: OAuth amoCRM для истории чатов.** Добавлено отдельное OAuth 2.0
  подключение со scope `external_chat_history` (токены шифруются `SecretBox`),
  таблица `imbox_amocrm_oauth_tokens`, статус/старт/callback
  `/imbox/amocrm/oauth/*`, автоматический refresh и понятные ошибки
  переавторизации/тарифа в `POST /imbox/sync`. OAuth client ID/secret
  задаются в `Настройки → CRM → Подключение amoCRM`
  (`PUT /crm/amocrm/connection/oauth`), а redirect URI и URL возврата во
  frontend вычисляются из текущего запроса и сохраняются в state — env для
  них не нужен. Долгоживущий токен миграции сохранён и продолжает работать
  отдельно. UI Imbox показывает admin кнопку «Авторизоваться в amoCRM для
  доступа к чатам».
### Added
- **Модуль «Отсутствия» (Absence).** Новый раздел «Персонал → Отсутствия»
  (`#/absences`) с календарём на месяц/неделю: сотрудники — строки, дни —
  столбцы, блоки окрашены цветом типа. Клик по пустой ячейке создаёт
  отсутствие на эту дату, клик по блоку открывает редактирование. Доступны
  фильтры по типу и сотруднику, мобильный список, состояния загрузки/пустоты/
  ошибки. Backend: таблицы `absence_types`/`absences` (мягкое удаление,
  CHECK `end_date >= start_date`, FK `users` CASCADE/SET NULL, `absence_types`
  RESTRICT), миграция идемпотентно создаёт базовые типы `vacation`,
  `sick_leave`, `other`; `db:seed` досоздаёт их в dev/test. API:
  `GET /absences`, `GET /absences/calendar`, `GET /absences/employees`,
  `POST/PATCH/DELETE /absences`, CRUD и `reorder` для `/absence-types`.
  Пересечение периода того же сотрудника — `409 ABSENCE_OVERLAP` с
  конфликтующими датами; удаление используемого типа — `409
  ABSENCE_TYPE_IN_USE` с `usageCount` (UI предлагает архив). RBAC: manager
  ведёт отсутствия любых сотрудников и читает типы, accountant — только
  чтение, мутации типов — admin. Административная вкладка
  «Настройки → Отсутствия» управляет типами, цветом, порядком и архивом.
- **CRM → Интеграция (UI).** Раздел переоформлен в пять нумерованных карточек:
  подключение amoCRM (суффикс `.amocrm.ru`, показ/скрытие токена, OAuth-приложение),
  миграция с копируемыми CLI-командами, провайдеры и webhook-секреты,
  значения по умолчанию и журнал событий. Добавлены скелетоны, пустые/ошибочные
  состояния, адаптивные карточки таблиц и мобильные фильтры.
- **Интеграция UIS.** Журнал звонков, публичный webhook
  `/uis/webhook/{secret}` с проверкой секрета, настройки в
  `Настройки → UIS Телефония`, маппинг сотрудник → внутренний номер,
  исходящие звонки из карточки контрагента и сделки, матчинг звонков с
  контрагентами/контактами по телефону и read-only метрики `uis.*` для
  CRM Automation. Подробности — `docs/uis-integration.md`.
- **Интеграция Bizon365.** Синхронизация вебинаров, зрителей и заказов через
  API v2 (`X-Token`), таблицы `bizon365_settings/webinars/viewers/orders`,
  матчинг с контрагентами и контактами по email/телефону, метрики
  `bizon365.*` для CRM Automation, страница вебинаров и вкладка в карточке
  контрагента. Подробности — `docs/bizon365-integration.md`.
- **Интеграция Salebot.** Двусторонний обмен: публичный webhook
  `/salebot/webhook/{token}` (native-сообщения проекта + custom-события из
  воронки), автосоздание контрагента/контакта и матчинг по телефону/email,
  история сообщений, отправка из Finik, синхронизация клиентов, маппинг этапов
  Salebot → Finik с переносом сделки, исходящие уведомления о сделках/задачах.
  Настройки — в `settings`, API-ключ шифруется `SecretBox`. Подробности —
  `docs/salebot-integration.md`.
- **Строки сделки (`deal_items`).** Позиции с decimal-количеством, ценой и
  суммой в копейках, НДС включён в цену. API `GET/POST/PUT/PATCH/DELETE
  /deals/{id}/items`, вкладка «Товары» в карточке сделки, пересчёт суммы
  сделки по строкам. Импорт архивных связей amoCRM:
  `crm:amocrm:import-deal-items`.
- **Строки счёта (`invoice_items`).** Позиции с НДС, пересчёт суммы счёта,
  API `GET/POST/PUT/PATCH/DELETE /invoices/{id}/items` и создание счёта из
  сделки с копированием позиций: `POST /invoices/from-deal/{dealId}`.
  В экспорт 1С добавлена табличная часть `Товары` у счетов.
  Для PDF счёта/акта добавлен плейсхолдер `{{invoice.items_table}}`.
  В шаблон достаточно вставить его отдельным абзацем — при рендере он
  заменяется HTML-таблицей позиций.
- **Миграция из amoCRM (read-only ETL).** Долгоживущий токен хранится
  зашифрованным (`crm_amocrm_credentials`), проверяется через `account()->getCurrent()`;
  добавлены admin-эндпоинты `GET/PUT/DELETE /crm/amocrm/connection`,
  `POST /crm/amocrm/connection/test`, `GET /crm/amocrm/import/runs` и карточка
  подключения в настройках CRM. Extract-фаза (`crm:amocrm:extract`) сохраняет
  сырой gzip-JSON и метаданные, load-фаза (`crm:amocrm:load`) идемпотентно
  переносит воронки/этапы, компании, контакты, сделки, задачи, примечания,
  метаданные звонков (`crm_calls`), историю событий (`crm_amocrm_events`)
  неразобранное в отдельную воронку (`crm_unsorted`), покупатели, каталоги
  и их элементы (`crm_customers`, `crm_catalogs`, `crm_catalog_elements`),
  товары товарного каталога → `Inventory\Product`; связи сделок с товарами
  в `crm_amocrm_entity_products` + CSV; добавлена сверка `crm:amocrm:verify`;
  теги контрагентов хранятся в `counterparties.tags`; определения
  дополнительных полей создаются по `field_code`/id, значения переносятся с
  конвертацией типов. Подробности — `docs/amocrm-migration.md`. Пилот на
  5 компаниях закрыл: загрузку этапов воронок из `statuses`, уникальность
  статусов в разрезе воронки (amoCRM переиспользует id 142/143), разделение
  одноимённых компаний и несколько примечаний на одного контрагента/контакт.
- **CRM Automation: пользовательские поля контрагентов (PR4).**
  `EntityCustomFieldDefinitionProvider` обобщён на сделки и контрагентов:
  `GET /crm/automation/meta` отдаёт активные неархивные определения как
  `custom.<code>` с label/type/operators/options/referenceTarget и включает их
  в `customFields.counterparty`. Снимки контрагента в условиях, `changed_from/
  to`, `field_ref`, журнале и действии `set_field` содержат custom-значения;
  запись идёт через общий `CustomFieldServiceInterface` с публикацией
  `counterparty.updated` (before/after), архивированные/неактивные поля
  скрыты из meta, но остаются resolvable для старых правил. Значения для
  периодических правил грузятся пачкой без N+1. Контакт в автоматизации не
  участвует. `db:seed` идемпотентно добавляет демо-поля контактов
  (`preferred_channel`, `birthday`, `influence_level`) и контрагентов
  (`industry`, `company_size`, `key_client`, `contract_status`) со значениями
  на seeded-записях, не перезаписывая ручные изменения.
- **Пользовательские поля контактов и контрагентов (PR1+PR2, backend).**
  Подсистема Deal обобщена: `deal_custom_fields` переименована в
  `custom_field_definitions` с `entity_type` (`deal|contact|counterparty`) и
  уникальностью code/name в рамках типа; значения сделок сохранены в прежней
  таблице, добавлены `contact_custom_field_values` и
  `counterparty_custom_field_values` (FK на владельца/определение,
  `ON DELETE CASCADE`, unique `(field_id, entity_id)`). Общий сервис
  `CustomFieldService` принимает тип сущности; `DealCustomFieldServiceInterface`
  остался обратно-совместимым фасадом. Добавлены
  `/contact-custom-fields` и `/counterparty-custom-fields`
  (CRUD/reorder, RBAC: чтение — admin/manager/accountant, мутации — admin),
  `customFields` в `POST/PATCH/GET` контактов и контрагентов с defaults,
  required и путями ошибок `customFields.<code>`. Reference-цели расширены
  `contact`; списки не отдают значения (без N+1), карточки — отдают.
  Маршруты привязаны к модулям `contact`/`counterparty`; при отключении —
  `404 module_disabled`, данные сохраняются. На этапе PR1+PR2 CRM Automation
  не менялась; поддержка контрагентов добавлена в PR4.
- **Demo seed: типы задач и пользовательские поля сделок.** `db:seed` теперь
  назначает типы четырём демо-задачам, создаёт три задачи в лентах сделок
  (звонок/письмо/встреча) и семь демо-полей карточки сделки
  (`lead_source`, `client_segment`, `budget_confirmed`, `decision_maker`,
  `next_contact_at`, `expected_margin`, `communication_channels`) со значениями
  для восьми демо-сделок. Seed идемпотентен: поля — по коду, значения не
  перезаписываются, задачи — по заголовку; повторный запуск не создаёт
  дублей и не затирает ручные изменения.
- **Deal: пользовательские поля сделок (PR1, backend).** Новые таблицы
  `deal_custom_fields` / `deal_custom_field_values` и API
  `GET/POST/PATCH/DELETE /deal-custom-fields` + `POST /deal-custom-fields/reorder`
  (RBAC: чтение — admin/manager/accountant, мутации — admin). Поддержаны типы
  `text/textarea/integer/money/number/boolean/date/datetime/select/multiselect/reference`,
  деньги — целые копейки, reference — белый список
  `user/counterparty/project/contract/legal_entity`. `code` неизменяем,
  дубликаты code/name и смена типа используемого поля — `409`, используемые
  поля архивируются вместо удаления с сохранением значений, `usageCount` —
  число сделок. `POST/PATCH /deals` принимают `customFields` (карта
  `{code: value}`): при создании проверяются обязательные активные поля и
  применяются defaults, при обновлении — только переданные поля, `null`
  очищает необязательное, отсутствие ключа сохраняет значения; ошибки — `422`
  с путями `customFields.<code>`. `GET /deals/{id}` возвращает `customFields`.
  Сервис `DealCustomFieldServiceInterface` переиспользуем CRM Automation
  (`custom.<code>`), включая `valuesForDeals()` без N+1.
- **Deal + CRM Automation: пользовательские поля в правилах (PR2, backend).**
  `GET /crm/automation/meta` сливает активные неархивные custom-поля сделки в
  `fields.deal` как `custom.<code>` с label, типом, операторами, options и
  referenceTarget; select/multiselect получают enumValues, денежные значения
  остаются в копейках. Снимки сделки (`DealService` и
  `CrmAutomationEntityGateway`) содержат все `custom.*`, поэтому условия,
  `changed_from`/`changed_to`, `between`, `field_ref` и `deal.field_changed`
  работают для пользовательских полей. `set_field` пишет `custom.<code>` через
  `DealCustomFieldServiceInterface`, валидирует тип/опции/reference и
  активность определения, публикует `deal.field_changed` с before/after и
  продолжает цепочку правил; журнал действия содержит field/normalized value.
  Архивные/неактивные поля скрыты из meta и запрещены для новых `set_field`,
  но остаются resolvable для старых правил; неизвестные `custom.*`
  поддерживаются для обратной совместимости.
- **Deal: пользовательские поля в UI и CRM Automation (PR3, frontend).**
  Настройки → CRM → «Поля сделки»: таблица с кодом/типом/обязательностью/
  видимостью/порядком/`usageCount`, создание и редактирование, редактор опций
  select/multiselect и цели reference, значение по умолчанию, архивирование
  используемых полей. Вкладка скрыта при выключенном модуле `deal`, мутации —
  по правам `deal-custom-field/*`. Форма сделки показывает активные
  `show_in_form` поля всеми типами (деньги — копейки в API), применяет defaults
  и проверяет обязательные при создании; при редактировании сохраняет
  backend-семантику (новое обязательное поле не блокирует несвязанное
  сохранение), `422 customFields.<code>` раскладывается по контролам. В
  сайдбаре карточки появился блок «Дополнительно» для `show_in_card` с
  форматированием money/date/datetime/boolean/select/multiselect/reference.
  CRM Automation автоматически получает `custom.<code>` в meta, условия и
  `set_field` (options/enum/reference/array), архивные поля не предлагаются,
  старые правила читаются с предупреждением. E2E:
  `frontend/e2e/deal-custom-fields.spec.ts`.
- **Task: типы задач в остальных композерах и CRM-автоматизации (PR3).**
  Композеры задач в сделке, проекте, контакте и подзадачах используют общий
  справочник `task-types` и отправляют `typeId`; для новых задач тип больше не
  пишется в `description` (в сделке остаётся только `Время: …`), старые
  описания читаются legacy-парсером и не перезаписываются. Лента сделки
  показывает `taskType`/`TaskTypeBadge`, таблица проекта и лента контакта —
  бейдж типа. `create_task` в CRM Automation принимает `taskTypeId` и
  проверяет, что тип активен. Manager/accountant получили узкий read-only вход
  в «Настройки → Задачи» без доступа к остальным настройкам. Инвалидация
  списков задач расширена на ленты/счётчики сделок и контактов. E2E:
  `frontend/e2e/task-types.spec.ts` (deal/project/contact/read-only settings).
 - **Task: типы задач в UI (PR2, frontend).** Настройки → Задачи → «Типы
  задач»: таблица (название, цвет, порядок, активность, `usageCount`),
  создание/редактирование, активация/выключение и удаление с обработкой `409`.
  Мутации скрыты без прав `task-type/create|update|delete`, вкладка гейтится
  модулем `task`. В задачах появился необязательный тип: select в создании и
  карточке, бейджи в канбане/таблице/карточке, фильтр `typeId`; после изменения
  справочника инвалидируются списки, доска, карточка задачи и контрольные
  счётчики. E2E: `frontend/e2e/task-types.spec.ts`.
- **Task: справочник типов задач (PR1, backend).** Новый справочник
  `task_types` (`GET/POST/PATCH/DELETE /task-types`) с уникальностью имени без
  учёта регистра, `usageCount` и запретом удаления используемого типа (`409`).
  Базовые типы `Звонок`/`Письмо`/`Встреча`/`Другое` создаются миграцией и
  идемпотентным `db:seed`; старые описания `Тип: …` переносятся в `tasks.type_id`
  без изменения текста. Задачи получили опциональный `typeId` (создание,
  обновление, фильтр), а API — `taskTypeId`/`taskType`, включая доску, контроли,
  ленту сделки и снимки CRM-автоматизации. RBAC: чтение — admin/manager/accountant,
  мутации — admin.
- **CRM Automation: демо-правила и расширенные шаблоны.** Добавлена
  идемпотентная команда `crm-automation:seed` (dev/test only): создаёт
  пять глобальных правил для seeded-сделок — первый контакт
  (`deal.created`), уведомление о крупной сделке от 1 000 000 ₽
  (`deal.created` + `amount`), комментарий при переходе в «Переговоры»
  (`deal.stage_changed` + `stageId`), счёт при успешном закрытии
  (`deal.closed_won`) и задачу разобрать причины проигрыша
  (`deal.closed_lost`). `GET /crm/automation/templates` расширен до восьми
  заготовок (смена этапа, проигрыш, напоминание по зависшей сделке) в
  формате обычного payload правила.
- **CRM Automation: визуальный конструктор (Stage 2).** Раздел
  `CRM → Автоматизация` со списком правил (фильтры, пагинация, DnD
  приоритета, тест/запуск/копия/удаление/активация), конструктор
  «Когда → Если → Тогда» с рекурсивными AND/OR-группами, динамическими
  формами `paramsSchema`, `branch`/`delay`/`run_rule`, dry-run-панелью,
  журналом срабатываний и webhook-доставок, шаблонами и автосохранением
  черновика (30 с и при уходе, TTL 30 дней). Клиентская валидация повторяет
  серверные JSON Schema и мержит `422` в поля; `409` версии — диалог
  «загрузить актуальную / сохранить как копию». RBAC: manager — просмотр,
  dry-run и запуск; admin — мутации.
- **CRM Automation: движок триггеров и действий (PR2).** Условия с
  AND/OR-группами до 5 уровней и операторами `eq..between`, `changed_from/to`,
  `field_ref`, суммами в копейках и custom-полями; 18 actions с финальными
  JSON Schema и обработчиками (`set_field`, `change_stage`, задачи,
  уведомления, счета, заявки, документы, HTTP/webhook, `delay`, `branch`,
  `run_rule`, вложения и др.). Асинхронное исполнение `crm:automation:run`
  (3 попытки, таймаут 5 минут), recursion guard на 25 шагов, `runOnce`,
  `stopOnMatch`, логи и журнал webhook-доставок. Публикация `AutomationEvent`
  из deal/invoice/contract/counterparty/scheduled-payment, идемпотентность
  событий/ручных запусков, SSRF-защита (HTTPS-only, private/loopback/link-local,
  DNS pinning, без редиректов), dry-run `/rules/{id}/test`, ручной
  `/rules/{id}/run`, планировщик `crm-automation:schedule` с периодом
  `(ruleId, periodKey)` и housekeeping черновиков. Документация — API.md §43A.
- **СберБизнес: передача платежей и опрос статуса.** `SberBankProvider`
  создаёт рублёвое платёжное поручение через `POST /fintech/api/v1/payments`
  без `digestSignatures` (черновик `CREATED` на подпись в СберБизнесе) и
  опрашивает `GET /fintech/api/v1/payments/{externalId}/state`. Канал
  `bank_api` теперь работает и для Сбера; `externalId` — UUID v4, сумма
  переводится из копеек в строку рублей без float. Для выписок и платежей
  согласие OAuth должно включать `GET_STATEMENT_ACCOUNT` и `PAY_DOC_RU`.
- **Module-aware слушатели и фоновые задачи.** Слушатели бизнес-событий и
  job-обработчики помечаются `#[RequiresModule('...')]`. Выключенный модуль
  больше не выполняет свои listener'ы, а job завершается как
  `skipped/module_disabled` без вызова обработчика. Состояние модуля
  проверяется в момент выполнения, а не при сборке контейнера.
- **Вкладка «Платежи» в сделке.** Вкладка «Проводки» заменена на
  «Платежи»: все ручные и счёточные оплаты с датой, суммой, типом,
  статусом, автором и номером счёта, а также итоги «сумма сделки /
  оплачено / осталось оплатить» с прогрессом в сайдбаре и над таблицей.
  Добавлен `GET /deals/{id}/payments`; `invoice_payments` получил
  `source`, `method` и `status`. Старые ссылки `?tab=postings`
  открывают «Платежи».
- **Таблица модулей в настройках.** Вкладка «Модули» переделана в
  Gravity UI Table с поиском, фильтрами по группе и статусу, сортировкой,
  пагинацией и заголовками групп. Параметры представления сохраняются в
  hash-адресе, на узких экранах таблица заменяется карточками, отключение
  модуля подтверждается диалогом с описанием последствий.
- **Независимые модули (Phase 1).** Добавлен реестр модулей
  `config/common/modules.php`, таблица `module_states`, middleware
  `ModuleAccessMiddleware` (выключенный модуль → `404 module_disabled`),
  API `GET /modules` и `PATCH /modules/{key}` (admin), команды
  `module:list|enable|disable|sync` и синхронизация в `admin:sync`.
  `/auth/me` теперь возвращает карту `modules`, `/rbac/permissions` —
  метаданные для группировки. На фронтенде появились вкладка «Модули»,
  скрытие пунктов меню/вкладок настроек и редирект с закрытого маршрута на
  первый доступный; RBAC-пробы пропускают выключенные модули. Все модули по умолчанию включены,
  поэтому поведение существующих установок не меняется.
- **Пилот «Контрагенты».** При выключенном модуле `counterparty` скрываются
  пункт меню и поле контрагента; счёт, договор и VAT-счёт можно оформить на
  контакт (`contracts.counterparty_id` и `vat_invoices.counterparty_id` стали
  nullable, добавлен `contact_id`).
  Модуль `contact` вынесен отдельно: при его выключении скрываются контакты
  и поля контакта. Существующие данные сохраняются.
- **Скрытие модуля «Проекты».** При выключенном `project` скрываются пункт
  меню и страницы проектов, селектор проекта во всех формах и фильтрах,
  колонки «Проект» в таблицах, блоки проекта в карточках и фильтр в отчётах.
  Привязки `project_id` сохраняются и возвращаются после включения модуля.
- **Скрытие контрагентов и контактов.** При выключенном `counterparty`
  скрываются поля контрагента в формах сделки, операции, заявки, проекта,
  повторяющегося платежа и шаблона, колонки в таблицах сделок, операций,
  заявок и документов, блоки в карточках, ссылки в меню сделки и вкладки
  «Дебиторка»/«Кредиторка»/«Клиенты» в отчётах. При выключенном `contact`
  скрывается поле контакта в форме и карточке сделки. Данные сохраняются.
- **Скрытие зависимых вкладок и блоков.** При выключении модулей скрываются
  вкладки задач, документов, счетов и проводок в сделке, вкладки задач,
  бюджетов и заявок в проекте, задачи и счётчики в ленте контакта, кнопка
  «Сгенерировать УПД», поле бюджета и «Бюджетный светофор» в заявке,
  секция «Передача в банк» и отчёт «ОСВ». Запросы скрытых разделов не
  выполняются. Права в форме роли сгруппированы по модулям.
- **Скрытие перекрёстных ссылок и вкладок.** В карточке контрагента
  скрываются вкладки контактов, договоров, счетов, задолженности и CRM,
  в карточке договора — вкладка счетов, в карточке контакта — блок сделок.
  Ссылки на контрагента, договор и контакт в карточках счёта, договора и
  сделки заменяются текстом, если соответствующий модуль выключен; запросы
  скрытых разделов не выполняются.
- **Реестр отчётов с зависимостями.** Вкладки отчётов теперь описываются
  реестром с полем `requires`: «ОСВ» требует `accounting`,
  «Дебиторка»/«Кредиторка» — `invoice`, «Клиенты» — `counterparty` и
  `customer-analytics`. Скрытые вкладки не запрашивают данные, активная
  вкладка переключается на P&L; кнопка «Ретро-НДС» скрывается без `vat`.
- **Диагностика модулей (Phase 4).** Добавлена команда `module:doctor`:
  проверяет ссылки и циклы в `hardDeps`, выключенные core-модули,
  несовместимое состояние `module_states`, пропущенные/лишние строки и
  архитектурные границы по `use`-импортам. Флаг `--strict` завершает
  команду ошибкой при предупреждениях. Существующие 36 нарушений
  зафиксированы в baseline, а `ModuleArchitectureTest` блокирует появление
  новых.
- **Закупки в Inventory: заявки и партии.** Добавлены заявки на закупку
  (`purchase_requests`, `purchase_request_items`,
  `purchase_request_approvals`) и партии закупок (`purchase_batches`,
  `purchase_batch_items`, `purchase_batch_requests`). Заявка описывает
  потребность без склада/даты/поставщика, поддерживает проект и
  подразделение, редактирование/удаление черновика автором или admin,
  многошаговое согласование (один шаг; два — выше настройки
  `purchase.approval_threshold`) и закрывается по мере закупки. Партия
  собирается из согласованных позиций с частичным включением,
  транзакционной проверкой over-procurement, опциональными складом
  (автоподстановка единственного) и поставщиком. API:
  `/purchase-requests*`, `/purchase-batches*`; RBAC — manager
  (создание/согласование/закупка), accountant (просмотр и решение), buyer
  (закупки/партии без согласования), admin (всё). Действия UI скрываются по
  правам конкретных маршрутов.
- **Партии закупок: PDF, email и ручная отправка.**
  `GET /purchase-batches/{id}/pdf` формирует системный бланк (mPDF) с
  реквизитами партии, поставщиком (если указан), исходными заявками и
  позициями; черновик переходит в `pdf_generated`.
  `POST /purchase-batches/{id}/email` формирует тот же PDF и отправляет его
  вложением через `MAILER_DSN` явному получателю или на e-mail поставщика;
  отправка пишется в аудит, статус `sent` не меняется.
  `POST /purchase-batches/{id}/mark-sent` фиксирует `sent_at`/статус `sent`
  и пишет действие в аудит. На карточке партии кнопки доступны по правам и
  без поставщика.

### Fixed
- **RBAC: дубли системных ролей в `GET /rbac/roles`.** `RbacService::getRoles()`
  сравнивал значения имён ролей с картой `roleName => true` через
  `array_diff()`, поэтому `admin`/`accountant`/`manager`/`buyer` попадали ещё
  и в кастомные роли — API отдавал 8 записей при 4 ролях в БД. Теперь diff
  идёт по ключам (`array_diff_key`), каждая системная и кастомная роль
  возвращается ровно один раз; добавлен API- и unit-регресс-тест.
- **RBAC: выдача доступа к кошелькам в форме роли.** В диалоге создания/правки
  роли появились поиск прав по маршруту и названию модуля, быстрый фильтр
  модулей с количеством прав (включая «Счета (wallet)»), переключатель
  «Выбрать все»/«Снять все» для группы и мастер-чекбокс «Доступ к кошелькам»
  (все `wallet/*` права). Блок «Кошельки» теперь явно объясняет, что его
  галочки только ограничивают доступ, а сам доступ выдаётся правами
  `wallet/*`; при выбранных кошельках без `wallet/*` показывается
  предупреждение с подсказкой отметить `wallet/index`. Права не выдаются
  автоматически — только по явному действию пользователя.
- **Отсутствия: сотрудники вместо системных пользователей.** Раздел
  `#/absences` больше не показывает пользователей из `GET /users`: subject
  отсутствия переведён с `absences.user_id` на `employees.id`
  (`employeeId`, `employeeName`), поэтому в календаре и фильтрах видны все
  сотрудники, включая тех, у кого нет учётной записи. `GET /absences/employees`
  отдаёт `{employeeId, fullName, position, status}` из `employees`; создание и
  правка принимают `employeeId` (алиас `employee_id`), несуществующий
  сотрудник — `422`, пересечение проверяется по сотруднику, а `409` содержит
  `employeeId`/`employeeName`. Новая миграция добавляет `employee_id`,
  бэкфиллит его через `employees.user_id`, ставит NOT NULL/FK/индекс и удаляет
  старый `user_id`; при отсутствии соответствия миграция останавливается и
  перечисляет id записей, не удаляя данные.
- **Сделка: счета и приём оплаты.** В диалоге «Новый счёт» контрагент,
  контакт, проект и договор подставляются из сделки с проверкой доступа и
  загрузки; пользовательские изменения не перетираются, при смене
  контрагента зависимые поля очищаются. «Принять оплату» больше не показывает
  список счетов: всегда открывается форма с суммой сделки, ручным методом и
  подключёнными платёжными системами; при отсутствии счёта он создаётся
  автоматически и привязывается к сделке. Контакт передаётся в счёт только
  при совпадении с контрагентом сделки, поэтому приём оплаты не зависит от
  контакта. Валидация, ошибки и состояния загрузки приведены в соответствие.
- **Расчёт ФОТ.** Исправлен разбор ответа `POST /payroll/calculate`:
  фронтенд теперь читает `totalGross`/`totalNet` и суммы в `payments[]`,
  поэтому ошибка `Kopecks value must be an integer, got undefined` больше не
  возникает после массового расчёта.
- **Модульбанк: импорт исторических выписок.** Пустой или некорректный ИНН
  контрагента теперь нормализуется в `null` (не нарушает CHECK-ограничение
  `counterparties_inn_format_check`), а слишком длинные назначения платежа
  обрезаются до 255 символов. Синхронизация контрагентов дополнительно ищет
  существующую карточку по ИНН, если не совпали `externalId` и пара
  ИНН + расчётный счёт, поэтому не создаёт дубликаты контрагентов, загруженных
  из выписок.

### Changed
- **Production-сборка.** CI больше не запускает `install-php-extensions`:
  backend собирается на публичном FrankenPHP, а готовые расширения
  (`intl`, `gd`, `pgsql`, `zip`, `opcache`) копируются из последнего
  опубликованного `finikerp-app:latest` (bootstrap-донор). Старый `/app`
  в финальный образ не попадает. Это устраняет таймаут GitVerse на установке
  Alpine-пакетов и не раздувает образ от сборки к сборке.
- **Заявки на закупку: отдельные страницы создания и редактирования.**
  Модальная форма заменена маршрутами `#/purchase-requests/new` и
  `#/purchase-requests/{id}/edit`; список и карточка ведут на них, после
  сохранения открывается карточка, несохранённые изменения подтверждаются
  диалогом. Из формы убраны оценочная цена и НДС: если клиент их не передал,
  `POST/PATCH /purchase-requests` берёт `costPrice` и `vatRate` из карточки
  товара (явно переданные значения, включая `vatRate: null`, по-прежнему
  приоритетны), итог и порог двухшагового согласования считаются по этим
  ценам. Примечание к позиции стало многострочным `TextArea`, как
  «Обоснование», и показывается в таблице позиций карточки.
- **Phase 4: границы модулей Deal и Report.** Интерфейсы активности и
  документов сделки перенесены в `Application`, поэтому `Domain` больше не
  импортирует сущности задач, счетов, документов и проводок. Импорт CSV
  зависит от `ImportParserInterface`, MIME-тип DOCX вынесен в контракт
  `DocumentTemplateServiceInterface`, а `Report` больше не ссылается на
  исключение кошелька. Baseline архитектурных нарушений сокращён с 36 до 28.
- **Phase 4: границы Pdf, Payroll, Categorization, Bot, TransactionTemplate и
  Inventory.** Контракты `PdfGeneratorInterface`, `CategorizationServiceInterface`,
  `BotOperationExecutorInterface` и `TransactionTemplateServiceInterface`
  перенесены в `Application`. `PayrollPayment` хранит `walletId`/`transactionId`
  вместо ссылок на сущности `Wallet`/`Transaction`, а презентер сам загружает
  название кошелька. Baseline архитектурных нарушений сокращён с 28 до 13.
- **Phase 4: скалярные ссылки в Bank, Budget, FixedAsset, Inventory и
  LegalEntity.** `TaxRegime` перенесён в `Shared`, `BankConnection` хранит
  `walletId`, `Budget` — `categoryId`, `FixedAsset` — `walletId` и `categoryId`,
  `StockMovement` — `transactionId`. Презентеры загружают названия кошельков и
  категорий через репозитории. Baseline архитектурных нарушений сокращён с 13
  до 7.
- **Phase 4: скалярные ссылки в Categorization.** `CategorizationRule` больше
  не хранит отношения `Category`, `Wallet`, `LegalEntity` и `Project` —
  остались только ID. `CategorizationMatch` также возвращает `categoryId`;
  сервисы и презентеры загружают категорию через репозиторий. Baseline
  архитектурных нарушений сокращён с 7 до 2.
- **Phase 4: скалярная категория транзакции.** `Transaction` больше не хранит
  отношение `Category` — остался только `categoryId`. Сервисы, презентеры,
  экспорт 1С и авто-категоризация загружают категорию через
  `CategoryRepositoryInterface`. Baseline архитектурных нарушений сокращён
  с 2 до 1 (осталась связь `Transaction` с `Wallet`).
- **Phase 4: скалярный кошелёк транзакции.** `Transaction` больше не хранит
  отношение `Wallet` — остался только `walletId`; `legalEntityId` передаётся
  явно из загруженного кошелька. Презентеры и сервисы получают валюту и имя
  кошелька через `WalletRepositoryInterface`. Baseline архитектурных
  нарушений сокращён с 1 до 0.
- **Phase 5: приёмка модулей.** Добавлены Playwright-сценарии
  `frontend/e2e/modules.spec.ts`: при выключенном `counterparty` счёт
  создаётся на контакт, при выключенных `counterparty` и `contact` создание
  заблокировано, после включения поля возвращаются. Для `project` проверены
  скрытие пункта меню и редирект прямого перехода с `#/projects` на дашборд, отсутствие
  поля проекта в форме счёта и сохранение проекта после повторного включения
  модуля. При входе карта модулей применяется до RBAC-проб, поэтому запросы
  выключенных модулей не отправляются. Полный E2E — 27 тестов.
  `admin:sync`, `migrate:up` и `cycle:schema` выполнены идемпотентно.
- **Модульбанк: контрагенты и JSON-платежи.** `POST /bank/correspondents/sync`
  теперь собирает контрагентов из истории операций за последние 365 дней по
  всем счетам (`contragentName`/`contragentInn`, дедупликация по ИНН или
  названию, стабильный `externalId`). Передача платежа переведена с
  «Клиент-Банк» на JSON `POST /operation-upload` с `targetStatus: "InSigning"`;
  `Id` из ответа сохраняется как `externalId`. Ошибка `Error` из JSON-ответа
  обрабатывается как отказ банка.
- **Асинхронные селекторы проектов и юрлиц.** Формы и фильтры больше не
  загружают весь справочник: выпадающие списки используют серверный поиск
  Gravity Select (`filter`/`onFilterChange`) с debounce 300 мс, первой
  страницей 30 записей и поиском от 2 символов по названию/коду проекта или
  названию/ИНН юрлица. Выбранное значение восстанавливается по id даже вне
  текущей страницы; пустые/загрузка/ошибки показываются в самом селекторе.
  Глобальный фильтр юрлица хранит в Zustand/persist только `{id, name}` и
  догружает карточку по id. Для таблиц добавлены batch-эндпоинты
  `GET /projects/names?ids=` и `GET /legal-entities/names?ids=`, поэтому
  колонки «Проект»/«Юрлицо» больше не тянут все страницы справочников.
- **Публикация production-образов.** Добавлены `frontend/Dockerfile` и
  CI-workflow GitVerse (Kaniko) для сборки `finikerp-app` и
  `finikerp-frontend` с тегами `latest` и SHA. `docker-compose.prod.yaml`
  переведён на готовые образы без bind-mount исходников, добавлен one-shot
  сервис `migrate`. В backend-образ включён `resources/` (шаблоны внешнего
  согласования) и заранее создан `/app/runtime` с правами `appuser`;
  production-сборка переведена на Alpine (`docker/Dockerfile.prod`), чтобы
  слои укладывались в лимит GitVerse Registry. Добавлен готовый стек
  `docker-compose.portainer.yaml` для NPM/Portainer.
- **Редизайн раздела «Зарплата».** «Сотрудники», «Начисления» и «Отчёт по ФОТ»
  получили единые таблицы с правым выравниванием сумм и табличными цифрами,
  двухстрочные ячейки ФИО + должность, семантические метки статусов, меню
  действий «…», подтверждения увольнения и отмены начисления, скелетоны, пустые и
  ошибочные состояния, карточный режим до 1024px и фильтры в поповере.
  Поиск сотрудников — с debounce и подсказками; сортировка и фильтры
  сохраняются в URL. Отчёт по ФОТ получил иерархичную сводку, встроенный выбор
  периода и пустое состояние с CTA «Рассчитать ФОТ». Для `GET /employees` и
  `GET /payroll` добавлены параметры `sort` и `order`.
- **PDF печатается только из загруженных DOCX/XLSX-шаблонов.** Dompdf и
  встроенные HTML-бланки `resources/templates/pdf/` удалены; HTML → PDF
  выполняет mPDF. Все PDF-эндпоинты (счёт, акт, договор, счёт-фактура,
  решение о дивидендах, акт сверки, документ) принимают необязательный
  `?templateId=`. Без активного шаблона — `422 document_template_missing`, при
  нескольких активных — `422 document_template_ambiguous` со списком
  `availableTemplates`, при неверном `templateId` — `422
  document_template_not_selectable`. UI на 422 открывает Gravity-модалку выбора
  шаблона, а при пустом списке показывает тост со ссылкой на
  `#/settings?tab=templates`. Вкладка шаблонов расширена всеми видами
  документов (включая дивиденды, акт сверки, УПД/ТОРГ-12/ТТН и прочие).
  Демо-сид создаёт реальные DOCX-файлы шаблонов, а не только записи в БД.
  Тесты: Unit `DocumentTemplateResolverTest`; Api `DocumentTemplateCest`
  (422 без шаблона, явный `templateId`).

### Added
- **Очистка базы данных из настроек.** На вкладке «Безопасность» страницы
  `/settings` добавлена опасная зона с полной очисткой БД. Удаляются все
  бизнес-данные и пользователи, кроме первого администратора; сохраняются
  миграции и определения ролей/прав RBAC. Операция выполняется одной
  транзакцией, требует ввода контрольной фразы `УДАЛИТЬ ВСЕ ДАННЫЕ`
  (GitHub-style подтверждение) и доступна только администратору
  (`POST /settings/security/purge`). Для ops добавлена команда
  `db:purge --force`.
- **Демо-сиды для всех сущностей.** `db:seed` теперь создаёт данные не
  только для базовых справочников и финансовых операций, но и для остальных
  модулей: проекты, контакты, склад, сотрудники и расчёты, основные средства,
  документы и шаблоны, бухгалтерские периоды/проводки, бюджеты, правила
  категоризации и повторяющиеся операции, налоги, задачи, уведомления,
  банковские подключения, ботов, CRM, импорт, задания, аудит, вложения,
  идемпотентность, API-токены, согласования, заявки на оплату и платёжные
  поручения, НДС и журнал слияния контрагентов. Сиды идемпотентны: повторный
  запуск возвращает `0 created` по каждой сущности.
- **Модульные миграции Cycle ORM.** Историческая цепочка из 96 миграций
  схлопнута в 44 файла по DDD-модулям:
  `src/Module/<Module>/Migration/`. Cycle находит их через
  `vendorDirectories`; порядок задаётся timestamp в имени файла. Цикл
  `Inventory → Payroll → Transaction` разорван двумя файлами `Transaction`.
  Корневой `migrations/` оставлен staging для `migrate:create`. Схема,
  CHECK/FK и данные `Основное` сохранены; старые файлы — в
  `migrations.legacy.20261113/`.
- **Ответственный пользователь и флаг доступности для контрагентов и
  контактов.** Миграция `20261112.120000` добавляет в `counterparties` поля
  `responsible_user_id` (FK → `users`, `ON DELETE SET NULL`) и
  `is_available_for_all` (`bool`, по умолчанию `true`); в `contacts` —
  `is_available_for_all` (колонка `responsible_id` уже существовала).
  DTO `POST/PATCH` обоих модулей принимает `responsibleUserId` (`Integer`)
  и `isAvailableForAll` (`Boolean`); при создании ответственный по умолчанию —
  текущий пользователь. Презентеры возвращают `responsibleUserId` /
  `responsibleUserName` у контрагента и `responsibleId` / `responsibleName`
  у контакта. См. `API.md` §11, §37.
- **Модуль «Контакты».** Новый раздел `#/contacts`: список с поиском и
  фильтром по статусу, карточка контакта с редактированием ФИО прямо в
  заголовке, боковой карточкой реквизитов и лентой (связанные задачи и
  комментарии с редактированием/удалением). Бэкенд: модуль `src/Module/Contact`
  с таблицами `contacts` и `contact_comments` (мягкое удаление, частичные
  уникальные индексы по телефону и email), CRUD `/contacts`, привязка
  `/contacts/{id}/link|unlink`, `GET /counterparties/{id}/contacts`, лента
  `/contacts/{id}/feed` и комментарии `/contacts/{id}/comments`. Телефон
  нормализуется в `+7XXXXXXXXXX`. Вкладка «Контакты» на карточке контрагента
  переведена с localStorage на реальный API. У сделок появилось поле
  `contactId` (миграция `20261112.110200`), задачи поддерживают
  `entityType=contact`, вложения — `entityType=contact`. Тесты: Unit (785),
  Api `ContactCest`.
- **Фильтры на карточке кошелька и автор операции.** Страница `#/wallets/{id}`
  получила фильтры по периоду, типу, сумме (от/до), категории, контрагенту и
  сотруднику, а также колонку «Кто создал». В `transactions` добавлены
  `source_type` (`user|bank|system`), `created_by_user_id` и
  `bank_connection_id` (миграция `20261110.120000`): ручные операции
  атрибутируются текущему пользователю, банковская выгрузка — подключению банка,
  остальные — системе; старые операции бэкфиллятся из `audit_logs` и
  `bank_statement_imports`. `GET /transactions` принимает `amountFrom`,
  `amountTo`, `categoryId`, `counterpartyId`, `employeeId` и `type=transfer`,
  а презентер отдаёт `createdByType/createdByUserId/createdByName/bankConnectionId`.
  Тесты: Unit (612), Api `TransactionCest`.
- **Контрольные виджеты и дубли контрагентов.** Дашборд получил блок
  «Контроль сроков»: просроченные задачи (плюс «без движения» и «скоро срок»),
  ближайшие налоги на 30 дней, некомплектные документы и черновики без движения.
  На странице контрагентов — раздел «Дубли и обогащение»: поиск групп дублей,
  выбор канонической карточки и объединение, а также предпросмотр и применение
  массового обогащения DaData. На карточке счёта появилась кнопка
  «Сгенерировать УПД». `GET /documents/export?format=csv|json` теперь использует
  общий сериализатор `ExportService`. Идемпотентность распространена на все
  ресурсные POST-маршруты (кроме auth/webhook/multipart-исключений).
- **Фонды (Q4).** Модуль `Fund`, таблицы `funds` и `fund_allocations` (миграция
  `20261107.140000`). Закрепление части остатка под цели без движения денег:
  CRUD `/funds`, пополнение/изъятие `/funds/{id}/allocations`, остатки
  `/funds/balances` и свободные деньги `/funds/free-cash` (кошельки − активные
  фонды). Уникальность имени в разрезе юрлица, CHECK `amount <> 0`, запрет
  изъятия больше остатка (422), мягкое удаление фонда. Динамическая настройка
  `fund.safety_ratio` (по умолчанию 300‰). Дашборд собственника получил
  `fundsAllocated`/`freeCashAfterFunds` без двойного вычитания. Frontend:
  раздел «Фонды», карточки с целью и прогрессом, модалки пополнения/изъятия и
  истории, блок свободных денег на дашборде. Тесты: Unit
  `FundBalanceCalculatorTest` (9), Api `FundCest` (12), Vitest мапперов.
  Документация — API.md §46, docs/funds.md.
- **Подразделения (Q5).** Модуль `Department`, таблица `departments` и миграция
  `20261107.130000`; `department_id` (FK `SET NULL`) в `transactions`, `budget`,
  `contracts`, `invoices`, `fixed_assets`, `scheduled_payments`, `employees`.
  CRUD `/departments`, `/departments/tree`, RBAC admin/manager (чтение — также
  бухгалтер), проверки уникальности, self-parent и циклов. Фильтр `departmentId`
  в 7 списках и 9 отчётах, `departmentId/departmentName` в презентерах.
  Frontend: раздел «Подразделения», селекторы в 7 формах, фильтр отчётов,
  колонка в операциях и бюджетах. Тесты: Unit `DepartmentServiceTest` (10),
  `DepartmentReportFilterTest` (9), Api `DepartmentCest` (8), Vitest дерева.
  Документация — API.md §2.1.
- **Статьи и аналитика операций (Q6).** Новая таблица `articles` (миграция
  `20261107.120000`) и CRUD `GET/POST /articles`, `GET/PATCH/DELETE /articles/{id}`,
  `POST /articles/{id}/restore`; доступ admin/manager, бухгалтер — 403.
  Уникальность имени в разрезе типа (`lower(name), type`), CHECK типа,
  привязка к категории с проверкой совпадения типа. В `transactions` добавлены
  `article_id`, `product_id`, `employee_id` (FK `SET NULL`); создание/редактирование
  операции принимает `articleId/productId/employeeId` с проверкой типа статьи и
  её категории. P&L возвращает `incomeByArticle`/`expenseByArticle`; в презентере
  операции — `articleName/productName/employeeName`. Frontend: раздел «Статьи»,
  селекторы аналитики в форме операции, колонки в списке и таблицы P&L по статьям.
  Тесты: Unit `ArticleServiceTest` (7), Api `ArticleCest` (6), Vitest мапперов.
  Документация — API.md §3.1, §4, §6.
- **Шаблоны операций (Q3).** Таблица `transaction_templates` (миграция
  `20261107.100000`), CRUD и `POST /transaction-templates/{id}/apply` (200):
  шаблон дохода/расхода/перевода с суммой, кошельками, категорией, НДС и
  признаком общего доступа. Применение подставляет дату (сегодня) и сумму,
  разрешает overrides, запрещает смену типа и межюрлицовый доступ к чужим
  шаблонам. RBAC: admin/manager (бухгалтер — 403). Frontend: раздел
  «Шаблоны операций» в навигации — таблица с сортировкой по названию, сумме
  и дате изменения, поиск с подсказками, фильтры по типу, кошельку и доступу
  с сохранением в URL, пагинация, карточки на мобильных. Создание,
  редактирование, дублирование, общий доступ и удаление с подтверждением —
  в правых панелях; применение шаблона с блокировкой типа операции.
  Тесты: Unit `TransactionTemplateServiceTest` (10), Api `TransactionTemplateCest` (6).
  Документация — API.md §4.
- **ОСВ и карточка счёта (Q2).** `GET /reports/trial-balance` — оборотно-сальдовая
  ведомость по категориям с сальдо на начало (строго до `from`), оборотами за
  период и сальдо на конец (`opening + debit − credit`); переводы исключены,
  дивиденды считаются расходом. `GET /reports/account-card` — карточка категории
  с накопительным остатком и пересчётом каждой операции по курсу её даты.
  Добавлены агрегаты `TransactionRepositoryInterface`, VO `CategoryBalanceAggregate`,
  `CategoryTurnoverAggregate`, `AccountCardEntry`, RBAC `report/trial-balance` и
  `report/account-card`, вкладка «ОСВ» и модалка карточки счёта с CSV-экспортом.
  Тесты: Unit (ReportService) и Api `TrialBalanceCest` (4). Документация — API.md §6.
- **EBITDA в P&L (Q1).** `GET /reports/income-statement` теперь возвращает
  `ebitda`, `ebitdaMarginPercent` (nullable при нулевой выручке),
  `amortization`, `taxes` и `methodology` с явной методологией расчёта.
  `ReportService` инжектит `TaxServiceInterface`; амортизация берётся из
  `depreciation_entries` и фильтруется по юрлицу актива, налоги — через
  `TaxService::calculate`. При `method=accrual` добавляется warning
  `ebitda.tax_basis_cash` (налоги всегда по кассовому методу). Frontend:
  карточка EBITDA и `≈ EBITDA margin` с tooltip. Документация — API.md §6.
- **Task (EPIC-4) — задачи и канбан.** Таблица `tasks` (миграция
  `20261106.160000`), entity/enums `TaskStatus`/`TaskPriority`, репозиторий с
  явной сортировкой `board_position ASC, id ASC`. Сервисы `TaskService`
  (create/update/delete/restore, move в транзакции с `FOR UPDATE`, bulk-status
  до 200, assign, complete/reopen), `TaskBoardService`, `TaskControlService`.
  API `/tasks` (реестр, CRUD, board, controls, move/complete/reopen/assign,
  bulk-status), RBAC `task/*` для admin/manager/accountant. События
  `task.created|completed|overdue|due_soon`, уведомления
  `TASK_OVERDUE`/`TASK_DUE_SOON`, команда `task:scan`. Frontend: группа
  «Работа», `#/tasks` канбан с drag-and-drop, карточка задачи, аудит.
  Тесты: Unit 5, Api `TaskCest` (6). Документация — API.md §45.
- **Tax calendar (EPIC-3) — налоговый календарь.** Таблицы `tax_obligations`
  и `tax_calendar_rules` (миграция `20261106.140000`), сиды 19 правил для
  4 режимов, `TaxCalendarService` (идемпотентная генерация на год, список,
  upcoming, оплата/отмена, детектор просрочки), команды
  `tax:calendar:generate` и `tax:scan`. API `GET /tax/calendar` сохраняет
  `{year,dueDates}` и добавляет `obligations/total/upcoming`; CRUD
  `/tax/obligations`, pay/cancel; правила `/tax/calendar/rules` только admin
  (`calendar-rule/*`). Уведомление `tax.obligation_overdue` добавлено в
  `NotificationEvent` + текст. Тесты: Unit 6, Api `TaxCalendarCest` (4).
  Документация — API.md §27.
- **DocumentFlow (EPIC-2) — единый документооборот.** Таблицы `documents` и
  `document_requirements` (миграция `20261106.120000`), entity/enum
  `Document`/`DocumentKind`/`DocumentStatus`, репозитории и сервисы
  `DocumentService`, `DocumentRegistryService`, `DocumentControlService`.
  Уникальность номера — выражение `(kind, number, COALESCE(counterparty_id, 0))`;
  удалённый документ номер не освобождает. Генерация `{PREFIX}-{YYYY}-{NNNN}`,
  комплектность по требованиям (`upd/torg12/ttn`), контроль дублей и
  зависших черновиков, массовый архив до 200. API: `/documents` (реестр,
  CRUD, completeness, generate, archive-bulk, controls, export, PDF), сиды
  `document_requirements` в `db:seed`. Вложения: `entityType=document`,
  guard без DI-цикла Attachment↔Document, каскад по `document.deleted`.
  RBAC `document/*` — admin+manager, accountant — чтение/комплектность/
  контроль/PDF/экспорт. Тесты: Unit 4, Api `DocumentCest`,
  `DocumentAttachmentCest`. Документация — API.md §44.
- **Counterparty (EPIC-1) — DaData, дедупликация, объединение и акт сверки.**
  Модуль `src/Module/DaData/`: PSR-18 клиент suggestions/cleaner с
  `Authorization: Token`, `X-Secret`, таймаутом 10 с, одним ретраем на
  5xx/429, проверкой URL через `UrlGuard`; VO `PartySuggestion`,
  `CleanAddress/Name/Phone/Email`; динамические настройки
  `dadata.enabled/api_key/secret/suggestions_url/cleaner_url` (секреты —
  SecretBox), API настроек только admin. Контрагент получил поля `okved`,
  `legal_address`, `actual_address`, `director_name`, `status`,
  `dadata_synced_at`, `dadata_payload`, `merged_into_id`; CHECK-констрейнты
  ИНН/КПП/ОГРН и сервисная валидация → 422. Новые методы:
  `POST /counterparties/{id}/enrich` (fresh-пропуск 24 ч, `force`),
  `POST /counterparties/enrich` (bulk до 1000, предпросмотр, ошибки по
  строкам), `POST /counterparties/deduplicate`, `POST /counterparties/merge`
  (перенос связей + merge log), `POST /counterparties/{id}/dadata/clean`,
  `GET /counterparties/{id}/reconciliation-statement` (JSON/PDF, период до
  2 лет, переводы исключены). DELETE/restore: повторное удаление и
  восстановление объединённого — 409. Импорт дедуплицирует контрагентов по
  ИНН/ОГРН, добавлена колонка `counterpartyOgrn`. RBAC: admin — все,
  accountant — `enrich` и `reconciliation-statement`; `admin:sync`.
  Тесты: Unit 16, Api `CounterpartyDaDataCest` (10),
  `ReconciliationStatementCest` (6), регрессии CounterpartyCest.
  Документация — API.md §8/§11.
- **OneC (P7) — прямая выгрузка в 1С:Бухгалтерия (EnterpriseData).** Модуль
  `src/Module/Job/OneC/` расширен: `OneCBuhExportService`
  (`exportCounterparties`/`exportInvoices`/`exportBankDocuments`/
  `exportClientBank`/`exportEnterpriseData` → `GeneratedDocument`), форматтер
  `EnterpriseDataFormatter` (подмножество XDTO: `Catalog_Контрагенты`,
  `Document_СчетФактураВыданный`, `Document_ПоступлениеНаРасчетныйСчет`,
  суммы в рублях, общий корень `<EnterpriseData>`), реестр форматов
  `OneCFormatRegistry`, переиспользование `OneCClientBankExchangeFormatter`
  (P3). API: `GET /1c/export/enterprise-data?from=&to=&types=` (сырой XML,
  `types=counterparties,invoices,payments`), `GET /1c/export/client-bank?from=&to=`
  (текст `1CClientBankExchange` 1.02, реквизиты организации — заглушки),
  `POST /1c/push/{target}` (заготовка HTTP-сервиса: без настройки
  `1c.webhook_url` → 422). Настройка `1c.webhook_url` добавлена в
  `SettingKey` (валидация: пусто либо `http(s)://`), доступна через
  `GET/PATCH /settings/1c.webhook_url`. Маршруты `onec/enterprise-data`,
  `onec/client-bank`, `onec/push` (RBAC `onec/*` — admin+accountant,
  `admin:sync`). Тесты: Unit `EnterpriseDataFormatterTest`,
  `OneCClientBankExchangeFormatterTest`; Api `OneCBuhExportCest` (8).
  Документация — API.md §29 и `docs/1c-enterprise-data.md`.
- **Crm (P2) — интеграция с amoCRM / Битрикс24 («сделка выиграна → плановый
  платёж»).** Модуль `src/Module/Crm/`: таблица `crm_events` (миграции
  `20261014.100000`/`110000`), unique-индекс `(provider, external_id,
  event_type)` — идемпотентность ретраев CRM. Публичный
  `POST /crm/webhook/{provider}/{secret}` принимает событие сделки и создаёт
  `ScheduledPayment` (направление `in`): `deal_won` — платёж (дата
  `deal.closes_at` или `today + crm.default_due_days`), `deal_lost` — отмена
  `planned`-платежа, `deal_stage_changed` — опционально по настройке.
  Контрагент резолвится по ИНН → email → названию. Провайдеры — реестр
  (`amocrm`, `bitrix24`), SDK CRM в ядро не тянется. Заголовок `X-Signature`
  (HMAC-SHA256, необязательный). API: `GET /crm/events`, `GET /crm/providers`,
  `GET /crm/webhook-url/{provider}`, `PATCH /crm/settings`,
  `GET /counterparties/{id}/crm-events`; консоль `crm:webhook:generate`,
  `crm:event:replay`. Настройки — динамические ключи `crm.*` (таблица
  `settings`). Также карточка контрагента получила nullable-поля `email`
  (unique) и `phone`. RBAC: `crm/*` — только admin (журнал контрагента —
  accountant/manager), `crm/webhook` — публичный. Документация — API.md §43 и
  `docs/crm-integration.md`.
- **PaymentExecution (P3) — передача согласованных заявок в банк.** Модуль
  `src/Module/PaymentExecution/`: таблицы `payment_submissions` и
  `payment_exports` (миграции `20261013.110000/120000/121000`). Три канала
  передачи: `file_1c` (файл «Клиент-Банк» через `GET /payment-exports/{id}`),
  `bank_api` (через подключение банка + `payment:status:poll`), `webhook`
  (HTTP-callback, обратный статус — публичный
  `POST /bank/webhook/{provider}/{secret}` с секретом из настройки
  `bank.webhook_secret.{provider}`, SecretBox). Статусы передачи:
  `pending_signature → sent → signed → executed` + терминальные
  `rejected`/`failed`; повторная передача возможна только после терминального
  статуса, отзыв активной передачи — `POST .../bank/unsubmit`.
  API: `POST /payment-requests/{id}/bank/submit|unsubmit`,
  `GET /payment-requests/{id}/bank/status`, `GET /payment-submissions`
  (пагинация + фильтры channel/status/paymentRequestId), `GET /payment-exports/{id}`.
  Настройка `payment.execution.default_channel` (дефолт `file_1c`).
  Консоль: `payment:status:poll`, `bank:webhook:secret`.
  RBAC: бухгалтер (и менеджер по префиксу) — передача/статус; webhook —
  публичный с секретом в URL. Документация — API.md §42.
- **Фронтенд:** в карточке заявки на оплату (`#/payment-requests`) секция
  «Передача в банк»: выбор канала, отправка, отзыв, статус последней передачи
  и скачивание файла выгрузки 1С. Хуки `useBankStatusQuery`,
  `useBankSubmitMutation`, `useBankUnsubmitMutation`,
  `useDownloadPaymentExportMutation`; entity `PaymentSubmission`.

### Fixed
- **Загрузка курсов ЦБ падала с HTTP 500.** ЦБ публикует больше валют,
  чем ведётся в справочнике (например, AUD). Импорт пытался сохранить курс
  неизвестной валюты и падал по FK `currency_rates.currency → currencies.code`.
  Теперь валюты, отсутствующие в справочнике, пропускаются и учитываются
  в `skipped`; импорт поддерживаемых валют завершается успешно. Покрыто
  `CurrencyCbrImportTest`.
- **Настройки банка падали на неизвестном провайдере.** Список подключений
  падал с `Unknown bank provider 'stub'`, если в БД осталось подключение
  с провайдером, не зарегистрированным в текущем окружении. Презентер
  `BankConnectionPresenter` теперь показывает человекочитаемое имя из
  `BankProviderCode::label()` и не пытается читать настройки неизвестного
  провайдера. Демо-сид создаёт подключение через `modulbank`; существующие
  записи `stub` продолжают отображаться.
- **CSV-экспорт портил отрицательные суммы.** Защита от формул Excel добавляла
  апостроф к числовым значениям (`-30000` → `'-30000`), ломая машинный CSV.
  Теперь числа возвращаются без экранирования, а опасные нечисловые префиксы
  (`=`, `+`, `-`, `@`, таб, CR) по-прежнему нейтрализуются. Покрыто `ExportCest`.
- **Swagger отдавал 500 после EPIC-1…4.** В `TaxController` осталась мёртвая
  копия `GET /tax/calendar`, а новые OA-атрибуты не объявляли `responses` —
  `swagger-php` падал на merge/валидации. Дубликат удалён, всем операциям
  DaData/Document/Tax/Task добавлены ответы 200/401/403/422;
  `/swagger/json-url` снова 200, 256 путей без операций без `responses`.
- **`migrate:down` для новых миграций падал.** Генератор оставлял
  `drop()->delete()` (метод `delete()` у null) и передавал имена вместо
  массивов колонок в `dropForeignKey()/dropIndex()`. Исправлены миграции
  EPIC-1…4 и ранее затронутые `crm_events`, `payment_submissions`,
  `payment_exports`; rollback четырёх миграций EPIC и повторный `migrate:up`
  проверены.
- **E2E-мок дашборда не содержал `/reports/anomalies`.** Компонент аномалий
  падал на `report.frequency.length`, из-за чего часть Playwright-тестов
  видела «This page couldn't load». В мок добавлены `items`, `frequency`,
  `summary`.
- **Повторная загрузка выписки создавала дубли операций.** Модуль Import не
  проверял, что строка уже импортирована: загрузка того же файла (или новой
  выгрузки с пересекающимися строками) создавала дубликаты и искажала итоги.
  Добавлена таблица `import_row_fingerprints` (миграции `20261014.130000`,
  `131000`): `sha256`-отпечаток нормализованного содержимого строки (кошелёк,
  дата, тип, сумма, номер платёжного документа, ИНН, контрагент, назначение;
  регистр и пробелы нормализуются) с уникальным индексом не даёт импортировать
  строку повторно. Номер документа (`documentNumber`, для выписок 1С — колонка
  `Номер`) входит в отпечаток, поэтому разные платёжные поручения с одинаковыми
  суммой/датой/контрагентом (например, пополнение на 300 ₽, п/п №54 и №15)
  импортируются оба и не считаются дублем.
  `POST /imports/commit` пропускает уже импортированные строки и возвращает
  счётчик `skippedDuplicates`; сессия хранит `skippedDuplicatesCount`. В UI
  мастера импорта добавлен показатель «Дубли». Мягко удалённые операции
  отпечаток сохраняют — вернуть их можно через `POST /transactions/{id}/restore`.
- **Внешние ключи в шести миграциях создавались как `NO ACTION`, а не
  `CASCADE`/`SET NULL`.** В `cycle/migrations` опции FK читаются ключами
  `'delete'`/`'update'`; написанные в них `'onDelete'`/`'onUpdate'` молча
  игнорировались (алиасы зовутся в обратную сторону). Затронуты
  `notifications`, `notification_reads`, `payment_submissions`,
  `payment_exports` и `categorization_rules` (×2-миграции). Исходные миграции
  исправлены, для уже применённых баз добавлена корректирующая
  `20261014.120000_0_0_default_fix_foreign_key_actions` — `alterForeignKey`
  пересоздаёт 11 ключей с сохранением имён. Проверено `pg_get_constraintdef`
  (`ON DELETE CASCADE`/`SET NULL`, `ON UPDATE CASCADE`).
- **Чип «Сколько потратили в этом месяце?» в ассистенте отвечал «Не понял
  вопрос»** — парсер не знал ни относительных периодов («в этом месяце»,
  «в прошлом месяце», «с начала года», «в этом/прошлом году»), ни расходов
  без указанной категории (для `spend_by_category` предмет был обязателен).
  Добавлены относительные периоды; категория теперь опциональна — без неё
  ассистент отдаёт общий итог за период и до пяти крупнейших статей
  (`byCategory`), с категорией — как раньше сумму по ней и долю. Попутно
  описания периода вырезаются из текста до разбора предмета, иначе «на этой
  неделе потратили на аренду» давало предмет «этой неделе потратили на
  аренду». Текст ответа заодно приведён к читаемому виду («За период с … по
  …» вместо «За …..»). §36 API.md переписан под фактический контракт и
  дополнен таблицей поддерживаемых вопросов.
- **Фронтенд не гидрировался за статическим CSP** (регрессия фазы 2 аудита):
  `script-src 'self'` из `next.config.ts` блокировал инлайн-бутстрап Next.js
  App Router — страница висела на «Загрузка приложения…». CSP перенесена в
  `frontend/src/proxy.ts` (Next 16) с per-request nonce и `'strict-dynamic'`;
  Gravity `fonts.css` (Google Fonts) разрешён в `style-src`/`font-src`;
  корневой layout получил `dynamic = 'force-dynamic'` (иначе статический
  пререндер делает инлайн-скрипты на сборке, где nonce ещё нет). Проверено
  Playwright-пробой (мастер импорта: загрузка CSV → сопоставление колонок).
- **Консоль dev-режима пестрила ошибкой CSP про `eval()`** (регрессия того же
  фикса): React в development-режиме вызывает `eval()` для отладочных фич и
  падал под `script-src 'nonce-…' 'strict-dynamic'` («eval() is not supported in
  this environment», «React requires eval() in development mode»). `'unsafe-eval'`
  теперь добавляется в `script-src` **только при `NODE_ENV !== 'production'`**
  (`frontend/src/proxy.ts`). В production `eval()` не используется
  (`grep -r "eval(\|new Function(" .next/static/chunks/` → 0 вхождений), поэтому
  прод-CSP остаётся строгим — проверено на собранном контейнере: заголовок
  без `unsafe-eval`, в dev — с ним.
- **Вкладка «Мессенджеры» в `#/settings` падала с `Encrypted data is corrupted`**
  (500 на `GET /bot/settings`): признаки `tokenConfigured`/`webhookConfigured`
  вычислялись через расшифровку, поэтому одна строка в таблице `settings`,
  записанная другим мастер-ключом, ломала всю карточку. Введены
  `BotSettingsServiceInterface::hasToken()`/`hasWebhookSecret()` — признак
  наличия проверяется без расшифровки; `getToken()`/`getWebhookSecret()` для
  реальной работы бота по-прежнему расшифровывают и сообщают об ошибке явно.
  Unit-тесты `BotSettingsServiceTest` (9).

### Added
- **Боты для Telegram и MAX — ввод операций из мессенджера** (этап P6):
  - Модуль `src/Module/Bot/`: webhook `POST /bot/webhook/{provider}/{secret}`
    (публичный bypass в `AccessControlMiddleware` — вместо Bearer секрет в
    URL и/или заголовке `X-Telegram-Bot-Api-Secret-Token`/`X-Max-Bot-Secret`),
    привязка аккаунтов `POST /bot/link-code` (201, одноразовый код на 10
    минут), `DELETE /bot/link`, `GET /bot/links` (admin) и настройки
    `GET/PATCH /bot/settings`.
  - `CommandParser`: знак `−`/`+`/по умолчанию (`expense`), суммы
    `5000`/`5 000,50`/`5к`/`5к500`/`1,5к` (разделители — NBSP, narrow NBSP,
    пробел, `_`; суффикс «к»/«k» распознаётся только вне слова, поэтому
    `25000km пробег` не превращается в 25 000 000 ₽), параметры
    `/категория`, `/кошелёк`, `/проект`, `/дата` (с синонимами) и команды
    `/start`, `/help`, `/link`, `/unlink`, `/balance`, `/last`, `/whoami`.
  - Автокатегоризация операций без явной категории через
    `CategorizationServiceInterface` (этап J1).
  - Провайдеры `TelegramBotProvider`/`MaxBotProvider` за общим
    `BotProviderRegistry`; токен бота шифруется общим
    `App\Shared\Security\SecretBox` (мастер-ключ `BANK_CREDENTIALS_MASTER_KEY`)
    и в API-ответах не отдаётся — только `tokenConfigured`/`webhookConfigured`.
  - **Идемпотентность webhook'а:** повтор того же `update_id`/`event_id`
    (мессенджер ретраит вызов, пока не получил быстрый 200) не создаёт
    дубликат транзакции — журнал `bot_processed_updates` с уникальным
    индексом `(provider, update_id)`, захват записи до обработки; очистка —
    `php yii bot:updates:purge [--days=30]`.
  - **Семантика `ok`:** `true` — сообщение обработано ботом (в т.ч. штатные
    отказы: не привязан, чат не в списке, бот выключен — бот отвечает
    подсказкой), `false` — ошибка конфигурации/разбора. Вебхук отвечает
    `200` всегда (кроме 401/404), иначе мессенджеры уйдут в ретраи.
  - Консоль: `bot:webhook:setup|delete|secret {provider}`, `bot:updates:purge`.
  - Frontend: вкладка «Мессенджеры» в `#/settings` (таблица провайдеров с
    включением, токеном, webhook'ом, дефолтным кошельком/направлением,
    списком разрешённых чатов) и блок привязки в `#/profile` (выдача кода,
    отвязка, admin-список привязок).
  - Тесты: unit `CommandParserTest` (в т.ч. регрессия «к» внутри слова),
    `TelegramUpdateParserTest`, `MaxUpdateParserTest`; Api `BotCest` (31
    тест: создание операций, привязка/отвязка, защита секретом, дедупликация
    повторного `update_id`, RBAC, настройки).
  - Документация: `docs/bots.md` (BotFather, MAX, настройка, команды для
    сотрудников), API.md §41.

- **Дашборд собственника «Сколько я могу вывести»** (этап P4):
  - `GET /reports/owner-dashboard?asOf=&baseCurrency=&legalEntityId=` —
    свободный кэш (остатки кошельков − резерв: НДС к уплате за квартал,
    НДФЛ/взносы и невыплаченный net ФОТ за месяц, плановые платежи и
    одобренные заявки на 30 дней, кредиторка по счетам `payable`), чистая
    прибыль (3 мес. и YTD, с добавлением обратно выплаченных дивидендов),
    дивидендный потенциал `min(YTD-прибыль − выплачено, freeCash ×
    safeRatio)` и запас прочности в месяцах. Методология закреплена полем
    `methodology` (`free_cash_reserves`) и в `docs/owner-dashboard.md`.
    Защита от двойного счёта: плановые платежи с `invoiceId` и одобренные
    заявки с linked payment не попадают в резерв повторно.
  - Настройка `dividend.safe_ratio` (дефолт 0.5); `db:seed` создаёт
    категорию типа `dividend` («Дивиденды»); выплата собственнику —
    expense-операция с этой категорией.
  - `GET /reports/dividend-decision/pdf` — печатное решение о дивидендах
    (встроенная форма + поддержка шаблонов вида `dividend-decision`).
  - Frontend: секция `#/owner-dashboard` (admin/accountant): карточки
    «Рекомендуемая выплата/Свободные деньги/Остатки/Зарезервировано»,
    stacked bar cash vs reserved, расшифровка резерва, прибыль и
    дивиденды, фильтр «На дату», кнопка PDF.
  - RBAC: `report/owner-dashboard` и `report/dividend-decision-pdf` —
    admin и accountant (manager — 403); `admin:sync`.
  - Тесты: unit `OwnerDashboardCalculatorTest`, Api `OwnerDashboardCest`.

- **Провайдер Модульбанк в модуле Bank** (по `Modulbank.md`):
  - `modulbank` в `GET /bank/providers`: поля `token` (секрет) и `sandbox`
    (булево — заголовок `sandbox: on`; JSON-булево в `credentials`
    нормализуется в `"1"`/`"0"`, чекбокс в форме подключения на фронте).
  - REST API `https://api.modulbank.ru/v1` (Bearer, все `POST`):
    `account-info` (проверка подключения + резолв id счёта) и
    `operation-history` с пагинацией `records`/`skip`; контрагенты
    возвращаются пустыми (у API нет справочника). Не реализовано:
    `operation-upload`/`sign`, QR Pay, номинальные счета, веб-хуки, OAuth.
  - Коды ошибок провайдера для `test`/`sync`: `422` — неверный токен,
    `404` — счёт не найден, `502` — ошибка API (в т.ч. TLS), `503` — лимит;
    системный сбой прерывает синхронизацию с логом `failed`, а не повторяется
    в каждом дне периода.
  - TLS: в образ добавлен корень Russian Trusted Root CA (`docker/ca/`,
    whitelist в `.dockerignore`) — без него `api.modulbank.ru` падает с
    `self-signed certificate in certificate chain`.
  - Песочница: токен `sandboxtoken`, даты игнорируются, id операций
    регенерируются на каждый запрос (повторный sync дублирует — особенность
    демо-данных, в проде id стабильны).

- **Рентабельность по клиентам и когортный аналитика** (этап P1):
  - `GET /reports/customer-profitability` — доход/прямые расходы/маржа по
    контрагентам за период: методология `direct_costs_only` (косвенные не
    распределяются), сортировка `margin|income|ltv`, постраничные строки
    (`byCounterparty` + `total/page/perPage/pages`, итоги — по всем),
    фильтры `projectId`/`legalEntityId`/`counterpartyId`, конвертация в
    базовую валюту с `warnings` при отсутствии курса.
  - `GET /reports/customer-cohorts` — матрица когорт «месяц первой оплаты ×
    месяц окна»: `newCustomers`/`activeCustomers`/`retainedCustomers`,
    `retentionPercent`, накопленный `ltv` (1..36 месяцев).
  - Backend: SQL-агрегаты `aggregateByCounterpartyPeriod`/`firstIncomeByCounterparty`
    (`CycleTransactionRepository`), VO `CustomerProfitability{,Report}`/
    `CustomerCohort{,Report}`, `CustomerAnalyticsCalculator` (unit-тесты) и
    `CustomerAnalyticsService`; RBAC-роуты у manager (accountant — по
    `report/*`), `admin:sync`.
  - Frontend: вкладка «Клиенты» на странице отчётов (итоги + таблица +
    пагинация + матрица когорт с графиком LTV) и вкладка «Рентабельность»
    в карточке контрагента (окно 12 месяцев); entity/хуки
    `customer-analytics`.
  - Тесты: unit `CustomerAnalyticsCalculatorTest` (10), Api
    `CustomerAnalyticsCest` (9, в т.ч. RBAC и `currency_rate_unavailable`
    на CHF-кошельке).
- **Import — поддержка банковских выписок** (1С «Клиент-Банк» + Statement XLSX,
  демо-образцы из `files_demo/`):
  - `ClientBankExchangeParser` — формат `1CClientBankExchange` (CP1251,
    секции `СекцияДокумент`/`КонецДокумента`); направление определяется по
    расчётным счетам (`ПлательщикСчет`/`ПолучательСчет` против `РасчСчет`),
    дата — по `ДатаПоступило`/`ДатаСписано` (дата исполнения, а не платёжки),
    имя контрагента склеивается из `Плательщик1/2/3` (или `Получатель1/2/3`).
  - `BankStatementXlsxParser` — выписка Statement с двухуровневой шапкой
    «Обороты» → `Приход`/`Расход`; строка с ненулевым оборотом = одна
    операция; ИНН очищается от КПП после запятой; итоги без дат пропускаются.
  - Оба парсера нормализуются в стандартные колонки (`Дата`, `Тип`, `Сумма`,
    `Контрагент`, `ИНН контрагента`, `Назначение платежа`), поэтому
    `suggestedMapping` подхватывает их без правок UI. Реестр парсеров
    (`ImportParserRegistry`) теперь проверяет специализированные форматы до
    универсальных CSV/XLSX (порядок в DI важен).
  - Тесты: unit `ClientBankExchangeParserTest`/`BankStatementXlsxParserTest`
    (фикстуры + реальные файлы из `files_demo/`, skip при отсутствии), Api
    `ImportCest` +3 (preview/commit обоих форматов на реальных файлах).
- **Import — импорт операций из CSV/XLSX** (мастер в три шага):
  - Бэкенд-модуль `src/Module/Import/`: сессии предпросмотра
    (`import_sessions`, миграция `20261012.100000`), парсеры CSV
    (автоопределение разделителя `; , | \\t` и кодировки UTF-8/Windows-1251,
    срез BOM) и XLSX (PhpSpreadsheet: даты по серийнику/формату ячейки,
    формулы считаются, битые — как текст), стейдж-хранилище на диске
    (`IMPORT_STORAGE_PATH`, дефолт `/data/imports`, том `import_data`).
  - API: `GET /imports` (журнал, пагинация), `GET /imports/{id}`,
    `POST /imports/preview` (multipart, 201 — колонки, первые строки,
    предложенный маппинг, кодировка/разделитель), `POST /imports/commit`
    (`{sessionId, mapping, defaults:{walletId, categoryId?}}` →
    `{imported, skipped, errors}`; поддерживает `Idempotency-Key`; файл
    удаляется после успеха). Ошибки строки не прерывают импорт. Консоль
    `import:purge --days=N` (0 — все).
  - RBAC: префикс `import` у admin и manager (accountant — 403);
    `admin:sync` → 12 items.
  - Фронтенд: секция «Импорт» (`#/imports`, группа «Аналитика»), журнал
    загрузок + мастер (`ImportWizardModal`: файл → маппинг колонок с
    предзаполнением эвристики и превью первых строк → итог со списком
    ошибок), клиентский лимит 10 МБ.
  - Тесты: unit `CsvParserTest`/`XlsxParserTest`/`ImportMappingTest`/
    `ImportRowTest` (Итого Unit `OK (358 tests, 1339 assertions)`), Api
    `ImportCest` (21 test, 82 assertions — happy-path CSV/XLSX, cp1251,
    ошибки 404/409/413/422, идемпотентность, RBAC). Psalm `No errors found!`,
    PHPStan `[OK] No errors`.
  - Документация: API.md §38 (+ строка в таблице ролей), Postman-папка
    **Import** (preview/commit/журнал).

### Безопасность
- **Фаза 0 аудита (REPORT #1–#4, #23)** — устранены блокеры прод-развёртывания:
  - **Webhook-секреты (#1)**: из DI удалены дефолтные значения
    `finik-telegram-secret`/`finik-max-secret`; незаданный (пустой) секрет
    отключает webhook-эндпоинты `POST /webhooks/telegram|max`
    (`503 Service Unavailable` вместо обхода проверки), убрана ветка
    «пустой секрет = пропуск» в `WebhookController::checkSecret()`.
  - **API-токены (#2)**: в БД хранится только sha256-хеш (`api_tokens.token_hash`,
    колонка `token` удалена миграцией `20261011.100000`); `authenticate()`
    отклоняет и удаляет просроченные сессии (`API_TOKEN_TTL_DAYS`, по умолчанию
    30 дней, `0` — бессрочные); смена пароля пользователя
    (`PATCH /users/{id}`, `PATCH /auth/me`) отзывает все его токены
    (`AuthService::revokeTokensForUser`).
  - **SSRF через .docx/.xlsx-шаблоны (#3)**: `OfficeTemplateRenderer` вычищает
    внешние связи (`TargetMode="External"`) из всех `*.rels`-частей пакета до
    чтения PhpWord/PhpSpreadsheet — картинки/гиперссылки наружу не загружаются.
  - **Docker/prod (#4, #23)**: `docker-compose.prod.yaml` — Postgres без проброса
    порта наружу, обязательный `POSTGRES_PASSWORD` (компоуза падает без него),
    тома `attachment_data`/`document_template_data`/`caddy_*` отделены от
    системного `/data`; в dev-compose комментарий «порт 5432 — не для прода».
  - Тесты: `WebhookControllerTest` (7), `AuthServiceTest` (6),
    `OfficeTemplateRendererTest` +3 (всего 9), `UsersCest` +
    `passwordChangeRevokesExistingSessions`; регрессия `DocumentTemplateCest`
    (27 OK), `AuthCest|UsersCest` (37 OK).
- **Фаза 1 аудита (REPORT #5–#10, #15)** — усиление Medium-находок:
  - **Rate limiting логина (#5)**: middleware `LoginRateLimitMiddleware` на
    роут `auth/token/create` — 5 неудач за 15 минут на пару email+IP → `429`
    с `Retry-After`; хранилище — таблица `login_attempts`
    (миграция `20261011.110000`); purge — консоль `login-attempts:purge`.
    Тест: `AuthCest` +`loginRateLimitedAfterTooManyFailures` (18 OK).
  - **Идемпотентность + владелец (#8)**: `idempotency_keys.user_id`
    (миграция `20261011.120000`, unique `(idempotency_key, user_id)`);
    `IdempotencyMiddleware` берёт `userId` из request-атрибута и передаёт в
    `begin`/`findByKey` — replay от чужого пользователя создаёт отдельный
    record (не отдаёт чужой ответ). Тест: `IdempotencyCest::keyIsBoundToUser`
    (10 OK).
  - **Гонки выплат/остатков (#9)**: `PayrollService::pay`,
    `ScheduledPaymentService::markPaid`, `InvoiceService::registerPayment` —
    DB-транзакция + `findByIdForUpdate` (SELECT ... FOR UPDATE);
    `StockService::create/update/delete` — транзакция + `lockPair`
    (`forUpdate` последнего движения пары «товар+склад»).
    Регрессия: `PayrollCest|PaymentScheduleCest|InvoiceCest|InventoryCest`
    (172 OK), Unit (320 OK).
  - **SSRF-защита URL (#6, #7)**: shared-хелпер
    `Shared/Domain/Network/UrlGuard` (`assertSafeExternalUrl`) — схема
    http/https + запрет приватных/резервных/CGNAT/link-local диапазонов IPv4
    и IPv6 (loopback, 10/8, 172.16/12, 192.168/16, 169.254/16, 100.64/10,
    ::1, fc00::/7, fe80::/10, TEST-NET, 240/4); применяется к webhook-
    получателям правил уведомлений (create/update → 422), вторично — в
    `WebhookChannel::send`, и к `TYPE_URL`-полям банковских учётных данных
    (`BankConnectionService::assertCredentials` → 422).
    Тесты: `UrlGuardTest` (14 OK), `NotificationCest` +2 (33 OK).
  - **Фронтенд (#15)**: `next` 16.4.0 (критический GHSA-vcvr-r3jv-pc5j),
    `sharp` 0.35.x, `serialize-javascript` overrides ^6.0.2; FrankenPHP
    закреплён по digest. `make test-frontend` 34 OK; `make test-e2e` —
    8 passed / 3 failed (предсуществующий дрейф UI после nav-групп, не
    регрессия Фазы 1).
- **Фаза 2 аудита (REPORT #10, #11, #12, #13, #14)** — усиление авторизации и безопасность:
  - **Роль из ApprovalRule (#10)**: `approval_requests.rule_id` (FK → `approval_rules`,
    миграция `20261011.130000`); `ApprovalService::approve/reject` проверяет
    роль согласующего через `RbacServiceInterface::userHasAnyRole` — если правило
    требует роль `X`, а у согласующего её нет → `403`
    (`ApprovalWrongApproverRoleException`). Webhook-путь (`ExternalApprovalController`)
    не проверяет роль (внешний согласующий вне RBAC). Тест:
    `ApprovalCest::approveRespectsRuleRole` (36 OK).
  - **Объектная изоляция документов по проектам (#11)**: `AccessControlMiddleware`
    вычисляет `allowedProjectIds` для маршрутов `invoice/`, `contract/`,
    `scheduled-payment/`; контроллеры `InvoiceController`, `ContractController`,
    `ScheduledPaymentController` фильтруют `index` по `allowedProjectIds`
    (счёт/договор/платёж без проекта виден всем) и возвращают `403` на
    `view/update/delete` чужого объекта. Тест:
    `InvoiceCest::projectObjectScopeRestrictsInvoiceAccess` (32 OK).
  - **Security-заголовки (#12)**: `frontend/next.config.ts` — секция `headers()`
    (X-Content-Type-Options, X-Frame-Options, Referrer-Policy, HSTS, CSP;
    `script-src 'unsafe-inline'` не добавлялся); `docker/Caddyfile` — дубль
    критичных заголовков на бэкенде (swagger, PDF, `/approval/{token}`);
    `resources/templates/approval/view.php` — inline-скрипт вынесен в
    `public/assets/approval.js`, добавлен мета-CSP
    `default-src 'none'; script-src 'self'; style-src 'unsafe-inline'; form-action 'self'`.
  - **CSV formula injection (#13)**: `ExportService::escapeCsv()` — нейтрализация
    префиксов `=`, `+`, `-`, `@`, tab, CR апострофом (`'=1+1`); условие кавычек
    расширено на `\r`. Тест: `ExportCest::exportNeutralizesCsvFormulaInjection` (5 OK).
  - **DoS-лимиты (#14)**: `OneCController::readDocument()` — проверка
    `Content-Length` до чтения потока; `AttachmentService::upload()` — проверка
    `$_SERVER['CONTENT_LENGTH']` до `$file->getStream()`; `OfficeTemplateRenderer::fillPlaceholders()` —
    лимит распакованного объёма (100 МБ) и числа записей (10 000) в ZIP.
    Тесты: `DocumentTemplateCest` (27 OK), `AttachmentCest` (22 OK), `OneCCest` (OK).
- **Фаза 3 аудита (REPORT #16–#18, #20–#22)** — гигиена и информационные:
  - **Демо-учётки в проде (#16)**: `UserSeedCommand`/`SeedCommand` — guard
    `Environment::isProd()` → FAILURE; README — «демо-доступы только dev/test».
  - **Swagger в проде (#17)**: `docker/Caddyfile` — `@if !env(SWAGGER_PUBLIC)`
    `{ respond /swagger* 404 }`; README — переменная `SWAGGER_PUBLIC`.
  - **Безымянные роуты (#18)**: `AccessControlMiddleware` — `routeName === null`
    → 500 (раньше молча пропускался); unit-тест `RoutesAreNamedTest` (смоук:
    все роуты именованы, 284 = 284).
  - **Тестовый мастер-ключ (#20)**: убран хардкод `'kZLc9u...'` из
    `modules.php`; `Makefile` `TEST_ENV` передаёт `BANK_CREDENTIALS_MASTER_KEY`;
    `.env.test.example` в репо, `.env.test` в `.gitignore`.
    Тест: `BankCest` (37 OK).
  - **OneC CDATA (#21)**: `OneCExportService::text()` — экранирование `]]>`
    (`]]]]><![CDATA[>`); unit-тест `OneCExportCdataTest` (3 OK).
  - **ignoreBuildErrors (#22)**: `next.config.ts` — удалён
    `typescript: { ignoreBuildErrors: true }`; `bun run typecheck` 0 ошибок,
    `bun run build` OK.
- **Задача 3.4: токен в httpOnly-cookie + CSRF (REPORT #19)** — завершает
  устранение находок аудита:
  - **Cookie-аутентификация**: login (`POST /auth/tokens`) ставит httpOnly-cookie
    `finik_auth_token` (SameSite=Strict, Secure в prod, Max-Age по
    `API_TOKEN_TTL_DAYS`, при ttl=0 — session cookie); logout чистит её.
    `AuthenticationMiddleware` читает cookie как fallback после Bearer —
    Bearer остаётся приоритетным для API-клиентов (Postman/тесты).
  - **CSRF**: `CsrfProtectionMiddleware` на POST/PUT/PATCH/DELETE —
    `Sec-Fetch-Site: cross-site` → 403; сверка Origin-хоста с
    `X-Forwarded-Host` (прокси Next.js) затем `Host`; без Origin — пропуск
    (curl/Postman/вебхуки). Порядок middleware: CSRF → Authentication →
    AccessControl.
  - **Фронтенд**: JS-код больше не хранит токен — только флаг сессии
    (`sessionActive`) в localStorage; `Authorization` не формируется
    (`credentials: 'same-origin'` на всех fetch); вход = login → `/auth/me`
    → флаг; legacy-ключ `finik.auth.token` удаляется при загрузке.
  - **Попутный фикс TTL**: `(int)(getenv('API_TOKEN_TTL_DAYS') ?: 30)`
    превращал «0» в 30 — заменён на `AuthService::tokenTtlDays()`.
  - **Ограничение**: режим `NEXT_PUBLIC_API_URL` (cross-origin) с cookie-auth
    требует `credentials: 'include'` — задокументировано в README.
  - Тесты: `AuthCest` +10 (27 OK: cookie-аутентификация, CSRF 403/пропуск,
    logout-очистка, X-Forwarded-Host); Auth-хелпер чистит Guzzle-джар после
    логина. Регрессия: `AuthCest|AuditCest|AnomalyCest|ExternalApprovalCest`
    (61 OK). Фронт: typecheck 0, lint 0 errors (33 RHF-warnings), vitest 34 OK,
    build OK.

### Добавлено
- **Методы учёта cash/accrual (Этап N6)** — query-параметр `method`
  (`cash`|`accrual`, иначе 422) в семи отчётах: `income-statement`,
  `cash-flow`, `balance-sheet`, `receivables`, `payables`, `aging`, `vat`;
  все семь возвращают эхо `data.method` (для `/reports/vat` по умолчанию
  `accrual`, для остальных — `cash`). Кассовый метод — операции по датам, как
  раньше; метод начисления: P&L суммирует операции **без привязки к счетам** с
  выставленными счетами периода (`invoices.issued_at`, статусы кроме
  `draft`/`cancelled`; `receivable` → доход, `payable` → расход, строка «Без
  категории»), балансовый отчёт добавляет дебиторку в активы
  (`receivables`, в `assetsByCurrency` — в валюте счёта) и кредиторку в
  обязательства (`payables`; `liabilities = payables`,
  `equity = assets − liabilities`; `exchangeDifference` считается по
  кошелькам и ОС без ДЗ). Cash Flow и AR/AP-отчёты `method` принимают, но на
  расчёт не влияют (задокументировано). Книга НДС: `accrual` — по
  `vat_invoices.issued_at` (статусы `issued`/`paid`), `cash` — по операциям с
  НДС по датам операций (без контрагента → группа `counterpartyId = 0`),
  `byTransactions` присутствует в обоих режимах. SQL-агрегаты: расширены
  `aggregatePeriodTotals` (флаг `unlinkedOnly` → `NOT EXISTS invoice_payments`),
  `aggregatePeriodVat` (GROUP BY + `vat_rate`/`counterparty_id`), новый
  `InvoiceRepositoryInterface::aggregateIssuedByPeriod`. Новый unit-тест
  `AccrualIncomeStatementTest` (4) и API `ReportCest` +4 (метод начисления
  P&L, баланс с ДЗ/КЗ против AR/AP-отчётов, валидация `method`, книга НДС).
  Документация: API.md «Методы учёта» + `method` во всех семи эндпоинтах;
  Postman — выключенный параметр `method` в 7 отчётных запросах. Фронтенд:
  переключатель «Метод учёта» на странице отчётов (селект рядом с проектом,
  `data-qa="report-method-select"`, zustand `persist` localStorage
  `finik.report.method`) — выбор применяется к P&L/ДДС/балансу/ДЗ/КЗ и
  входит в query-key; в балансе при `accrual` показываются строки «в т. ч.
  дебиторка/кредиторка».
- **Ассистент-навигатор (Этап N5.5)** — `POST /assistant/ask` `{question}`
  (3..1000 символов): разговорный вход к отчётам **без LLM** —
  `AssistantIntentParser` (регекспы/ключевые слова) распознаёт шесть
  интентов (`spend_by_category`, `receivables`, `forecast`,
  `top_counterparties`, `anomalies`, `balances`), `AssistantService` считает
  данные через существующие отчёты с учётом объектных ограничений роли и
  собирает ответ `{intent, answer, data, sourceEndpoint}` (`answer` — фраза
  на русском, суммы `MoneyFormatter`; `sourceEndpoint` — эндпоинт-источник).
  Период по умолчанию — последние 30 дней, из вопроса понимаются «за 30
  дней», «за октябрь», «за 2026 год», «с … по …», «вчера»; предмет («на
  аренду») сопоставляется с категориями (вхождение/стемминг «аренду» ≈
  «Аренда»), без предмета `spend_by_category` → 422. Нераспознанный вопрос →
  422 со списком интентов в `error_message`. RBAC: префикс `assistant` у
  admin/accountant/manager, `admin:sync`. Тесты: `AssistantIntentParserTest`
  (unit, 14) + `AssistantCest` (Api, 13: все интенты, 422/401, права
  manager/accountant).
- **Ретро-разбор НДС (Этап N5.4)** — `POST /vat/retro-analyze` (обязательный
  dry-run) и `POST /vat/retro-apply` (`{transactionIds}`, до 500 id):
  пакетное предложение ставки НДС для проведённых операций по
  детерминированным правилам настройки `vat.retro_rules` (JSON,
  `SettingKey::VatRetroRules`) — приоритет источников
  `counterparty → category → description → amount` (порядок настраивается),
  явные правила по контрагенту (id/ИНН) и категории, regex-правила описания
  плюс встроенные «НДС N%»/«без НДС», кратность суммы `100 + ставка`;
  переводы не участвуют. Ответ dry-run — `{suggestions[], summary{total,
  suggested, unchanged, noRule, truncated}}`, каждое предложение содержит
  `currentRate`/`suggestedRate`/`suggestedIncluded`, детерминированный
  `confidence` (0.95/0.85/0.9/0.5 по источнику) и объяснение `reason` на
  русском; лимит 1000 строк (обрезка — `truncated`), период по умолчанию
  последний год (max 1825 дней, иначе 422). `apply` пересчитывает правила на
  сервере (клиент шлёт только id), ошибки отдельных операций не прерывают
  батч (`applied`/`skipped`/`errors`). Консоль `vat:retro-analyze
  [--from=][--to=]` — dry-run для cron. RBAC: `vat/retro-analyze|apply` —
  admin и accountant (явные роуты), manager — 403. Тесты: unit
  `VatRetroAnalyzerTest` + API `VatRetroCest`.
- **Детектор аномалий расходов (Этап N5.3)** — `GET /reports/anomalies`
  (`from`/`to`/`k`/`categoryId`/`counterpartyId`/`legalEntityId`): для каждой
  категории и контрагента — среднее/σ расходов за 90 дней до окна (baseline,
  SQL-агрегаты этапа K); операция аномальна при `|amount − mean| > k·σ`
  (k=3 по умолчанию, 1..10), всплеск частоты — `count > mean_count +
  k·σ_count` (и `count >= 2`). Ответ объясняет каждую аномалию: `mean`,
  `stddev`, `deviation` (σ-единицы; `null` при σ=0), `sampleSize`, `reason`
  (`amount_deviation`/`frequency_burst`), `scope` (`category`/`counterparty`);
  одна операция — максимум один item (категория приоритетнее контрагента).
  Суммы сравниваются в исходной валюте операции (группировка «группа +
  валюта») — без конвертации и `warnings`; группы с `sampleSize < 5`
  пропускаются, окно > 365 дней или `from > to` → 422, окно по умолчанию —
  30 дней. Консоль `anomaly:scan [--from=][--to=][--k=][--category=]`
  (по умолчанию вчерашний день) эмитит
  `BusinessEvent(anomaly.detected, dedupe "anomaly:amount:{id}:{scope}" /
  "anomaly:frequency:{scope}:{groupId}:{дата}")` → новое событие
  `NotificationEvent::ANOMALY_DETECTED` + тексты «Аномалия расходов…» /
  «Всплеск операций…» в `NotificationMessageFactory` (требует
  `requiresScan()`); ежедневно по cron рядом с `notification:scan` и
  `forecast:scan`. RBAC: роут `report/anomalies` — admin/accountant
  (`report/*`) и manager (явно), `admin:sync`.
  Тесты: `AnomalyDetectorTest` (unit, 10) + `AnomalyCest` (Api, 10, изоляция
  по собственной категории через `?categoryId=`).
- **Прогноз кассовых разрывов (Этап N5.2)** — `GET /reports/cash-flow-forecast`
  (`from`/`to`/`walletId`/`horizon`/`baseCurrency`/`legalEntityId`): на
  горизонт 1..90 дней (по умолчанию 30) перекатывается остаток по дням — день 0
  берёт факт, дальше среднее по ISO-дню недели за 90 дней; плановые события
  (плановые платежи, approved-заявки без оплаты, будущие вхождения повторяющихся
  операций, счета с `dueAt` — последние только в суммарном прогнозе, без
  задвоения через связки `invoiceId`/`scheduledPaymentId`). Все суммы
  приводятся к базовой валюте (`baseCurrency` или `currency.default`) по курсу
  на дату операции/события (`ReportRateResolver`, прямой/обратный/кросс); нет
  курса — сумма 0 + `warnings[]` (`currency_rate_unavailable`), как в прочих
  отчётах. Ответ `{days, firstNegativeDate, minBalance, culprits, baseCurrency,
  warnings}`; `riskLevel` ok/warning (< 7 средних дневных расходов)/critical
  (< 0), `culprits` — знаковые события дня разрыва в базовой валюте.
  Консоль `forecast:scan [--from=][--horizon=][--wallet=]` эмитит
  `BusinessEvent(balance.forecast_risk, dedupe "forecast:{wallet}:{дата}")` →
  новое событие `NotificationEvent::BALANCE_FORECAST_RISK` + текст в
  `NotificationMessageFactory` (требует `requiresScan()`); ежедневно по cron
  рядом с `notification:scan`. RBAC: роут `report/cash-flow-forecast` —
  admin/accountant (`report/*`) и manager (явно), `admin:sync`.
  Тесты: `CashFlowForecastCalculatorTest` (unit, 6) + `ForecastCest` (Api, 14).
- **JS-safe диапазон сумм задокументирован**: OpenAPI-схема `MoneyMinor`
  (integer/int64, `-2^53+1..2^53-1`) в `IndexAction`, применена через `allOf`
  к 33 денежным полям request-body (amount/limit/planAmount/creditLimit/
  initialCost/residualValue/salary/budgetAmount/netAmount/grossAmount —
  ручной обход, ставки `rate`/`vatRate` и счётчики не тронуты); 29 операций
  со ссылкой на схему, Swagger 200. API.md — подраздел «Суммы и точность»;
  AGENTS.md — абзац про JS-safe в «Ключевых правилах». `Money` VO получил
  опциональную валюту (`?string $currency`) и фабрики `of()`/`zero()`;
  `add`/`subtract` при разных известных валютах бросают
  `MoneyCurrencyMismatchException` (422) — валюта подставляется из кошелька
  (TransactionService) и планового платежа (ScheduledPaymentService).
  Тесты: `MoneyTest` +6, `MoneyRangeCest`.
- **Авторазнесение (Этап N5.1)** — расширение модуля Categorization:
  многоусловные правила `conditions[]` (ИЛИ, максимум 20; `description`/`purpose`/
  `counterpartyInn`, операторы contains/equals/startsWith/regex) с метками
  совпавших условий и `confidence` (доля совпавших, legacy-правило всегда 1.0),
  фильтры-ограничения `minAmount`/`maxAmount`/`transactionType`/`walletId`/
  `legalEntityId`/`projectId`, метаданные `name`/`description`; неизвестный ключ
  условия → 422. `POST /categorization/dry-run` — батч-предпросмотр подбора
  категорий (`suggestions[]` с `categoryId`/`projectId`/`confidence`/
  `matchedRules` + `summary`); `POST /categorization/apply` — батч-применение
  к операциям без категории (`applied`/`skipped`/`errors`, идемпотентно).
  `PATCH` правил — семантика «изменения» (`null` очищает nullable-поле).
  Миграция `20261009.110000_0_0_default_change_categorization_rules_add_conditions_and_meta`.
  RBAC: `categorization/*` — admin и manager (оба префикса `categorization-rule`
  и `categorization`). Тесты: unit `AutoCategorizationServiceTest` (18),
  API `CategorizationDryRunCest` (13) + 6 CRUD-кейсов новых полей в
  `CategorizationCest` — всего 29 тестов / 205 assertions OK.
- **Группа компаний (Этап N4)** — модуль `src/Module/LegalEntity/`:
  справочник юрлиц (название, ИНН/КПП/ОГРН, налоговый режим `TaxRegime`
  из Tax, ставка, регион, валюта, `isActive`), таблицы `legal_entities` и
  `user_legal_entity_access`, nullable FK `legal_entity_id` в кошельки,
  контрагентов, договоры, счета и ОС. API:
  `legal-entity/index|create|view|update|delete|consolidated|consolidated-report|access-list|access-create|access-delete`.
  **Консолидированный отчёт** `GET /legal-entities/consolidated-report?from=&to=&legalEntityId=&baseCurrency=`:
  P&L / cash flow / баланс по каждому юрлицу, разбивка по налоговым режимам
  и итоги; отсутствие курса → `warnings` (`currency_rate_unavailable`),
  не 422.
- **Доступ по юрлицам**: объектные ограничения `getAllowedResourceIds(userId, 'legal-entity')`
  в `AccessControlMiddleware`; пользователь с ограниченными `legalEntityIds`
  видит только эти юрлица и их данные; `GET/POST/DELETE /legal-entities/{id}/access`.
- **Фильтр `legalEntityId`** во всех отчётах (§6), платёжном календаре и
  `GET /tax/calculation` (вне доступа → 403). Списковые эндпоинты не
  фильтруются query-параметром — выборка ограничивается сервером по доступу
  пользователя. `legalEntityId` (по умолчанию — юрлицо контрагента) — в
  создании/правке кошелька, контрагента, договора, счёта.
- **RBAC**: accountant — `legal-entity/index|view|consolidated-report|consolidated`,
  manager — `index|view`; CRUD и access — только admin.
- **Фронтенд**: раздел `#/legal-entities` (создание/правка/удаление юрлица,
  модалка «Доступ пользователей» — управление только у admin), глобальный
  селектор «Юрлицо» в навбаре («одно окно», передаётся в отчёты),
  консолидированный виджет на дашборде (только для admin/accountant, с
  учётом фильтра), колонка «Юрлицо» в таблицах кошельков, контрагентов,
  договоров и счетов.
- Тесты: `tests/Api/LegalEntityCest.php`, `tests/Api/TaxLegalEntityCest.php`, unit `ConsolidatedReportCalculator` (покрыт в цестах).
- **Внешнее согласование заявок (Этап N3)** — одноразовые ссылки-токены
  (`approval_tokens`, TTL 24 часа) для решения заявки вне системы:
  публичная HTML-страница `GET /approval/{token}` и JSON
  `POST /approval/{token}/approve|reject` (404/409/410/403), входящие
  webhook'и `POST /webhooks/telegram` (`finik;approve|<token>`) и
  `POST /webhooks/max` («Согласовать <token>») с проверкой секретов
  `TELEGRAM_WEBHOOK_SECRET`/`MAX_BOT_TOKEN`. Токены выдаются при `submit`
  и через новый `POST /payment-requests/{id}/resend-approval` — прежние
  отзываются, согласующим уходят новые `in_app` + `email`-уведомления
  события `payment_request.pending`. Решение пишется в аудит с
  IP/User-Agent (`decidedVia = email|telegram|max|web`), в карточке
  заявки согласующему показывается его ссылка-токен.
- **Заявки на оплату (Этап N2)** — модуль `src/Module/PaymentRequest/`:
  заявки `PaymentRequest` (таблица `payment_requests`; стадии
  `draft|pending|approved|paid|rejected|cancelled`, сумма, валюта, `dueDate`,
  привязка к проекту/бюджету/контрагенту/кошельку/категории, описание),
  шаги согласования `payment_request_approvals` и маршруты `ApprovalRoute`
  (таблица `approval_routes`: условие срабатывания — диапазон суммы
  `amount.from/to`, `projectId`, `categoryId` — и последовательность шагов
  `{order, mode: all|any, role|userId}`). API:
  `payment-request/index|create|view|update|delete|submit|approve|reject|pay|
  traffic-light|traffic-light-preview` и `approval-route/index|create|view|
  update|delete`.
- **Бюджетный светофор** `BudgetTrafficLight` (green/yellow/red): расчёт
  остатка бюджета на `dueDate` **с учётом committed** (согласованные, но не
  оплаченные заявки) — запас > 30 %, ≤ 30 %, или лимит превышен. Заявка без
  бюджета → `trafficLight: null`; превью для формы создания —
  `GET /payment-requests/traffic-light-preview?amount=&budgetId=&dueDate=`.
- **Согласование**: `submit` строит шаги по активному подходящему маршруту
  (без маршрута — авто-согласование); `approve`/`reject` по текущему шагу,
  `mode: all` требует согласия всех согласующих шага, `any` — одного;
  повторное решение по решённой заявке → `409`; `pay` создаёт расходную
  операцию (`immediate`) либо плановый платёж в календаре (`schedule`).
- **RBAC**: подача/правка/удаление заявок и маршруты — менеджер; решение и
  оплата — бухгалтер (и менеджер). В `admin:sync` включены новые префиксы.
- **Фронтенд**: разделы `#/payment-requests` (список со светофором, форма
  создания с живым превью, карточка с историей согласования, модалки
  «Согласовать»/«Отклонить»/«Оплатить») и `#/approval-routes` (редактор
  маршрутов: условие по сумме/проекту/категории, шаги, toggle/delete). В
  карточке проекта добавлена вкладка «Заявки» с таблицей и светофорами.
- Тесты: `tests/Api/PaymentRequestCest.php` + unit `tests/Unit/PaymentRequest/`
  (`BudgetTrafficLightTest`, `ApprovalRouteResolverTest`).
- **Проекты (Этап N1)** — модуль `src/Module/Project/`: карточки проектов
  (название, код, статус active/paused/completed/archived, период, бюджет
  проекта с валютой, заказчик-контрагент, ответственный, описание),
  команда участников (роли manager/member/viewer), мягкое удаление +
  `POST /projects/{id}/restore`. API: `project/index|create|view|update|delete|
  restore|plan-vs-fact|members|member-create|member-delete`. При создании автор
  автоматически становится участником с ролью `manager`.
- Опциональное поле `projectId` добавлено в **Transaction** (create/update/
  transfer), **Budget** (create/update + фильтр `GET /budgets?projectId=`),
  **Contract** (create/update), **Invoice** (create/update), **ScheduledPayment**
  (create/update). Презентеры этих эндпоинтов возвращают `projectId`.
- **План-факт проекта** `GET /projects/{id}/plan-vs-fact?from=&to=`: доходы/
  расходы/маржа проекта за период, variance против бюджета, разбивка по
  категориям и операции вне плана (превышение лимитов привязанных бюджетов).
- **RBAC**: менеджер получает весь префикс `project/*`, но доступ к объекту
  ограничен членством в команде (`ProjectAccessServiceInterface.memberProjectIds`
  ∪ `allowedProjectIds` в `AccessControlMiddleware`): чужой проект → `403`;
  бухгалтер — просмотр (`project/index|view|plan-vs-fact`). `GET /transactions`
  и `GET /budgets` фильтруются по разрешённым проектам.
- **Фронтенд**: раздел «Проекты» (`#/projects` — список с карточками,
  `#/projects/{id}` — детальная с вкладками «План-факт», «Операции»,
  «Бюджеты», «Команда», edit/delete в шапке). Селектор «Проект» — в формах
  операции (create/edit), перевода, бюджета, договора, счёта и планового
  платежа; колонка «Проект» — в таблицах транзакций, договоров и счетов,
  карточках бюджетов и реестре плановых платежей.
- Тесты: `tests/Api/ProjectCest.php` (17) + unit `tests/Unit/Project/ProjectPlanVsFactCalculatorTest.php`; регрессия Gap A/B:
  `updateProjectPeriodAndTransactionProject`, `budgetsAreFilteredByProject`.

### Изменено
- **Баланс кошелька — замеры вместо оптимизации (пункт 6 дефект-ревью)**:
  баланс уже считается одним SQL-агрегатом через Cycle DBAL
  (`sumSignedByWallet(InPeriod)`), снапшоты НЕ вводятся. Замер на 60k
  операций (`db:seed-perf`): `GET /wallets/{id}/balance` на кошельке с
  20 197 операциями — 35–43 мс (сам SQL ~15 мс), `EXPLAIN ANALYZE` —
  Bitmap/Index Scan по `transactions_index_wallet_id...` и
  `transactions_index_wallet_date`, Seq Scan отсутствует; периодный
  баланс — 13.6 мс. Список кошельков 44 мс, income-statement за год
  ~1.3–1.5 с, balance-sheet ~1.8 с. Вывод: <50 мс на 60k — оптимизация
  и снапшоты не требуются, зафиксировано в AGENTS.md («Ключевые правила»).
- Таймаут-пробема отчётов (Task 1): все отчёты переведены на SQL-агрегацию —
  репозитории больше не гидратируют десятки тысяч сущностей Transaction/Invoice/
  VatInvoice/PayrollPayment, а возвращают готовые DTO/VO со сгруппированными суммами
  (Transaction: `aggregatePeriodTotals`, `aggregatePeriodVat`, `sumSignedByWallet(s)UpTo`,
  `sumSignedByWalletInPeriod`, `aggregateSignedByWalletDateUpTo`, `sumExpensesTotal`,
  `sumByTypeInPeriod`; Invoice: `aggregateOutstandingByCounterparty`; Vat:
  `aggregateBookTotals`; Payroll: `aggregateOverlapping`). Внутри репозиториев
  используются Cycle DBAL QueryBuilder/`$database->query()` с плейсхолдерами —
  raw-SQL-конкатенации значений нет. Округление конвертации пары валют сохранено,
  warnings (`currency_rate_unavailable`, группировка по паре+дате, MAX_ENTRIES=50)
  и их `itemsCount` пересчитаны по операциям, как раньше. Отчёты на ~60k
  операций: `income-statement`/`payment-calendar`/`vat` больше не падают с HTTP 500
  (memory exhausted) — тайминги до/после: income-statement 500/≈2.1s → ~1.0s на год,
  vat 500/≈3.2s → ~0.06s, payment-calendar 500/≈3.6s → ~0.04s, balance-sheet
  500/≈5.9s → ~0.7s. Используется тот же `db:seed-perf` (новый консольный сидер
  `db:seed-perf --count=60000 --days=365 [--clear]`). Пересчёт курсов отчётов
  децентрализован в `ReportRateResolver` (два запроса к `currency_rates` на отчёт,
  та же in-memory семантика (direct/inverse/cross как в `CurrencyService::getRate`): таймаут-диагноз прежних 1–5 запросов
  на каждые дата×пару валюта в `getRate()` ушёл. API-контракт не менялся; все
  прежние цесты прошли без правок ожиданий (ReportCest, MultiCurrencyCest,
  PaymentScheduleCest, PayrollCest, InventoryCest, VatCest, VatInvoiceCest, BudgetCest,
  TaxCest — 189 тестов, 943 assertions, ОК). `WalletService::getBalance*`,
  `TaxService::calculate`, `BudgetService::usage`/`planVsFact` и платёжный
  календарь (`openingBalance`) также переведены на SQL-агрегаты.

### Исправлено
- **Сиды: демо-курсы для валютной транзакции + изоляция валютных тестов**:
  `db:seed` теперь создаёт курс USD→RUB на дату валютного поступления сидов
  (10-е число месяца за 5 месяцев назад, `SeedCommand::seedCurrencyRatesForHistory`) —
  без него свежая БД (и `tests/prepare-db.sh`) оставляла транзакцию без курса,
  и отчёты давали `warnings: currency_rate_unavailable` там, где курс
  подразумевался. Тестовая изоляция: `CurrencyCest`/`MultiCurrencyCest` чистят
  таблицу курсов целиком (`currency:rates:clear`), что вперемешку с порядком
  тестов (`shuffle: true`) ломало чужие сценарии — после чистки база
  восстанавливается хелпером `tests/Support/Helper/DemoRateBaseline.php`
  (тот же набор, что у сидов; логин админа внутри — тесты аутентификации
  оставляют чужой токен). Сценарий «предупреждений о курсе» переведён на
  период 2020-01 (раньше любой демобазы), `ForecastCest` ставит тестовый курс
  на сегодня (upsert перекрывает сид), фикстура `AssistantCest` переименована
  (`OfficeCost-<suffix>` — прежнее «Аренда-<suffix>» совпадало подстрочным
  правилом авторазнесения с сидовой категорией «Аренда»). Фильтр
  `AssistantCest|MultiCurrencyCest|LegalEntityCest|TaxLegalEntityCest|
  ForecastCest|CurrencyCest|ReportCest` — 84 tests, 821 assertions OK.
- **Денежные дефекты код-ревью (серия, коммиты `6ac4e8c`/`313e321`/`cb417f7`)**:
  (1) `Money::fromRubles(float|int)` удалён — вся денежная арифметика на
  целых копейках; `NotificationService::thresholdsPass` сравнивает пороги
  целочисленно. (2) Округления унифицированы в `src/Shared/Domain/Money/
  Rounding.php` (`halfUp`/`percentOf`/`assertPercent`) — 13 файлов переведены
  на общие хелперы; три
  не-денежных `round()` (retry-delay банка, float-курс ЦБ, confidence
  авторазнесения) оставлены с комментариями. (3) CHECK-констрейнты БД:
  миграция `20261010.100000_default_add_check_constraints` (15 проверок знака
  и неотрицательности) — существующие данные проверены до применения (0
  нарушений), негативные API-тесты `TransactionSignCest` (422 на ноль/минус).
- Удаление владельца документа (transaction/invoice/contract/counterparty/
  vat-invoice) через `DELETE` больше не оставляет сирот: записи в `attachments`
  и файлы на диске удаляются каскадно. Tid0359. Реализовано через доменное
  событие `BusinessEvent`: сервисы-владельцы публикуют `*Event::DELETED`
  (`Invoice`/`Contract`/`Counterparty`/`VatInvoice` получили новые
  константы DELETED; Transaction их уже имел), подписчик
  `AttachmentCleanupListener` вызывает `AttachmentService::deleteByEntity()`
  (не рекурсивно — только прямой владелец). Удалён DI-цикла через
  прямое инжектирование: Attachment требует резолвера владельцев, владельцы
  требовали бы самого Attachment. Soft-delete: вложения удаляются при
  `DELETE` безвозвратно, `restore` их не возвращает (зафиксировано в API.md
  §19 и AGENTS.md). Отсутствие файла на диске логируется (`Psr\Log`),
  строка вложений всё равно удаляется. Тесты: 5 новых сценариев в
  `AttachmentCest` (22 tests, 94 assertions) + регрессия по
  VatCest/VatInvoiceCest/InvoiceCest/ContractCest/CounterpartyCest/
  TransactionCest — 106 тестов, 593 assertions OK.

### Изменено
- Отметка прочтения уведомлений — per-user: новая таблица `notification_reads`
  (миграция `…default_create_notification_reads`, unique `(notification_id,
  user_id)`, FK → `notifications.id` ON DELETE CASCADE). Раньше
  `notifications.read_at` был общий на запись, поэтому у broadcast-записей
  (`userId: null`) прочтение одним пользователем «съедало» уведомление у
  остальных. Колонка `notifications.read_at` удалена (миграция же).
- `GET /notifications?unread=1`, `GET /notifications/unread-count`,
  `POST /notifications/read-all` и `POST /notifications/{id}/read` теперь ведут
  per-user состояние; `NotificationPresenter` отдаёт `read`/`readAt` через
  карту `readAtMapForUser(userId, ids)` из
  `NotificationService::readAtMapForUser` (один IN-запрос на страницу).
- `POST /notifications/{id}/retry` не трогает состояние прочтения; каждое
  решение о прочитанном принимает сам пользователь при его отметке. Идемпотентная
  семантика `markRead`: повторный вызов не перезаписывает `read_at`
  (`NotificationReadRepositoryInterface::markRead`).
- Новый цест `NotificationCest::broadcastReadStateIsPerUser`: broadcast виден
  admin и manager с `read=false`, после `read` админом у manager остаётся
  непрочитанной, `GET /notifications/{id}` отдаёт `read=false` до прочтения
  конкретного пользователя. NotificationCest: **31 (+1) test, 217 assertions OK**.

### Добавлено
- `make coverage` (alias `test-coverage`) — измерение покрытия кода (Xdebug):
  по умолчанию Unit-сьют, HTML-отчёт `tests/_output/coverage/index.html` +
  текстовая сводка `tests/_output/coverage.txt`, аргументы как у `make test`
  (`make coverage -- Unit --filter Vat`). Xdebug собирается в dev-образ из
  исходников GitHub (`docker/Dockerfile`, dev-стадия, `ARG XDEBUG_VERSION=3.5.3`)
  — `install-php-extensions xdebug` падает, т.к. PECL-зеркало `pecl.php.net`
  недоступно из этой среды (нестабильный DNS/TCP). В образе `xdebug.mode=off`,
  `XDEBUG_MODE=coverage` прокидывается только в контейнер прогона — обычные
  прогоны не замедляются (замер: NotificationCest 52.7 c с xdebug против 57 c
  без; prod-стадия собирается из `base` — без xdebug). Baseline Unit-покрытия
  (06.10.2026): **6.69% строк** (1311/19594), 5.64% классов, 9.66% методов —
  `OK (159 tests, 619 assertions)`. HTTP/c3-покрытие Api-сьюта по-прежнему не
  настроено (`codecoverage.serialized` не создаётся — сервер под тестом отдельный
  процесс); описано в README («Покрытие кода») и AGENTS.md (этап 16).
- Группировка пунктов сайдбара в сворачиваемые группы (Gravity UI Navigation):
  плоский список из 19 пунктов разбит на 6 групп — Финансы, Планирование,
  Документы, Склад, Персонал, Аналитика (плюс «Дашборд» вне групп). Конфиг
  вынесен в `frontend/src/finik/app/nav-config.ts` (`NAV_GROUPS`, `NAV_ITEMS`,
  `visibleNavGroups`, `visibleNavItems`, `navGroupForRoute`, `isNavItemCurrent`),
  состояние свёрнутых групп — в `nav-groups-store.ts` (zustand + persist, ключ
  `finik.nav.collapsedGroups`). Развёрнутый сайдбар показывает inline-блоки
  групп, компактный рельс и мобильный drawer — строку на группу с попапом;
  переход или deep link внутрь свёрнутой группы её раскрывает. Группы без
  единого видимого пункта отбрасываются по правам роли, недоступные разделы не
  показываются.
- Модуль `DocumentTemplate` — Office-шаблоны (`.docx`/`.xlsx`) печатных форм:
  счёт на оплату, акт, договор, счёт-фактура НДС. Загрузка `POST /document-templates`
  (multipart `file`/`name`/`documentType`/`isActive`, тип файла определяется **по
  содержимому** — сигнатура ZIP + структура OOXML, лимит 10 МБ → `413`), замена файла
  отдельным эндпоинтом `POST /document-templates/{id}/file` (multipart в `PATCH` PHP
  не разбирает), метаданные — `PATCH /document-templates/{id}` (без полей → `422`).
  Активный шаблон на вид документа один: активация гасит прежний, смена `documentType`
  снимает активность. Ключи плейсхолдеров вида `{{document.number}}` сверяются со
  справочником — ответ загрузки содержит `unknownPlaceholders` и `withoutPlaceholders`;
  справочник — `GET /document-templates/placeholders` (по видам документов).
  Скачивание — `GET /document-templates/{id}/download` (сырой файл, MIME шаблона,
  `Content-Disposition` с ASCII-именем и `filename*=UTF-8''`). Список
  `GET /document-templates` постраничный с фильтрами `documentType`/`isActive`.
  Права: admin и manager — CRUD, accountant — только чтение (`index`, `placeholders`,
  `view`, `download`): бухгалтер выбирает шаблон при печати, но не заводит его.
  Активный шаблон вида применяется при печати **всех** форм (счёт, акт, договор,
  счёт-фактура НДС): интеграция внутри `DompdfPdfGenerator` (значения собирает
  `PlaceholderValuesBuilder`, ключи ведёт `DocumentPlaceholderCatalog`, попутно
  добавлен `MoneyInWords` для `amount.total_in_words`); активного шаблона нет —
  встроенная форма, а вот **ошибка рендера не проглатывается**: `400` с названием
  шаблона вместо молчаливой выдачи в чужом бланке. В multipart `isActive` — строка
  `"1"`/`"0"` (как у `BooleanValue`), `"true"` даёт `422`. Миграция
  `0_default_create_document_templates`. Тесты:
  `tests/Unit/DocumentTemplate/` и `tests/Unit/Pdf/DocumentPlaceholderCatalogTest.php`
  (47 тестов — инспектор, замена плейсхолдеров, рендеринг, сервис) и
  `tests/Api/DocumentTemplateCest.php` (27, включая применение активного шаблона к PDF
  счёта и акта и разграничение прав ролей). Фронтенд: вкладка «Шаблоны документов»
  в настройках, список с загрузкой/заменой файла; **справочник плейсхолдеров
  вынесен из модалки на страницу** — карточка «Доступные плейсхолдеры» под
  таблицей со своим выбором вида документа (при «Все виды» — свёрнутые секции),
  один запрос `GET /document-templates/placeholders` без вида отдаёт все виды;
  список видов документов вынесен в общий `features/document-template/document-types.ts`
  (фильтр таблицы, форма и каталог используют его).
- Модуль `OneC` — двусторонний обмен с 1С в формате CommerceML 3.1 (этап L3).
  Импорт справочников `POST /1c/import`: контрагенты и номенклатура
  сопоставляются по `<Ид>` (в `counterparties.external_id`) и артикулу (`sku`),
  повторный импорт обновляет запись; ошибка элемента не прерывает импорт, а
  попадает в `errors`. Выгрузка `GET /1c/export?from=&to=` — сырой XML с
  платёжными документами (операциями) и счетами-фактурами (счетами на оплату)
  за период. `POST /1c/sync?from=&to=` — импорт плюс сводка по выгрузке.
  Права `onec/*` — admin и accountant. Парсер CommerceML — строковый разбор
  обёрток (не XPath: кириллические префиксы commerce-ML не переносятся между
  вызовами `DOMXPath`), значения в выгрузке обёрнуты в CDATA. Тесты:
  `tests/Api/OneCCest.php` (19) и `tests/Unit/OneC/CommerceMlParserTest.php` (8).
- Модуль `Tax` — налоговые режимы и расчёт налога. Профиль компании
  (`tax_profiles`: режим `usn_income|usn_income_expense|patent|osno`, ставка,
  регион, активность) один активный: `POST /tax/profile` удаляет прежний активный
  и создаёт новый. API: `POST /tax/profile`, `GET /tax/profile`,
  `GET /tax/calculation?from=&to=`, `GET /tax/calendar?year=`; расчёт берёт
  фактические операции периода, база начисления зависит от режима (доходы либо
  доходы минус расходы), округление half-up. Права `tax/*` — admin и accountant.
  Миграция `0_default_create_tax_profiles`.
- Модуль `Approval` — пороговое согласование. Правила (`approval_rules`: тип
  сущности, порог суммы в копейках, роль согласующего, активность) и заявки
  (`approval_requests`: тип, id объекта, инициатор, статус
  `pending|approved|rejected`, согласовавший, комментарий, дата решения).
  API: `GET/POST /approvals`, `POST /approvals/{id}/approve`,
  `POST /approvals/{id}/reject`, `GET /approval-rules`, `POST /approval-rules`,
  `DELETE /approval-rules/{id}`. Заявка создаётся автоматически при появлении
  транзакции или счёта, сумма которых не меньше порога активного правила:
  добавлен `ApprovalRequestListener` на события `TransactionEvent::CREATED` и
  `InvoiceEvent::CREATED` (`config/common/events/approval.php`). Права: создание
  заявок и правил — admin и manager, решение по заявке — admin и accountant.
  Миграции `0_default_create_approval_rules`,
  `0_default_create_approval_requests`.
- Тесты `tests/Api/TaxCest.php` (10) и `tests/Api/ApprovalCest.php` (23,
  включая автосоздание заявок по транзакции и счёту, повторное решение `409`,
  `entityType` вне списка `422` и проверку прав).
- Модуль `Inventory` — товары, склады и складские движения (этап K3). Номенклатура
  (`products`: SKU уникален глобально, наименование, единица измерения, себестоимость
  и цена продажи в копейках, ставка НДС, активность) и склады (`warehouses`:
  наименование уникально, адрес). Движения (`stock_movements`: тип
  `in|out|adjustment`, количество, входная цена, дата, связь с операцией); остаток не
  хранится и считается из движений. Приход без входной цены берёт себестоимость
  товара (при нулевой — `422`); расход и отрицательная инвентаризация сверяются с
  остатком на дату операции, а правка и удаление движения проверяются по всем датам,
  чтобы остаток нигде не ушёл в минус. Оценка запасов — скользящая средняя отдельно
  по паре «товар + склад» (`GET /reports/inventory-valuation`, параметры `asOf` и
  `warehouseId`). API: `GET/POST /products`, `GET/PATCH/DELETE /products/{id}`,
  `GET/POST /warehouses`, `GET/PATCH/DELETE /warehouses/{id}`,
  `GET/POST /stock-movements`, `GET/PATCH/DELETE /stock-movements/{id}`,
  `GET /stock/balances`. Консоль: `inventory:clear` (тестовая очистка). Миграция
  `0_default_create_inventory`. Права: `product/*`, `warehouse/*`, `stock/*` —
  admin и manager.
- Тесты `tests/Unit/Inventory/InventoryValuationCalculatorTest.php` (11) и
  `tests/Api/InventoryCest.php` (55): CRUD товаров и складов, дубли SKU и наименований,
  нормализация пробелов, приём/расход/инвентаризация, нехватка остатка (в т.ч. при
  списании задним числом), правка и удаление движения с проверкой остатка по всем
  датам, оценка скользящей средней, пагинация и фильтры, RBAC.
- Модуль `Payroll` — сотрудники и ФОТ (этап K2). Сущности `Employee`
  (`employees`: ФИО, должность, дата приёма, дата увольнения, оклад в копейках,
  валюта, день выплаты, статус `active|on_leave|terminated`) и `PayrollPayment`
  (`payroll_payments`: период начисления, `gross_amount`/`ndfl`/`contributions`/
  `net_amount` в копейках, валюта, статус `calculated|paid|cancelled`, `paid_at`,
  FK на кошельк/операцию, уникальность `(employee_id, period_start, period_end)`).
  Расчёт: период начисления должен лежать в пределах одного календарного месяца,
  месяцы считаются по периоду работы (частичные месяцы не применяются), НДФЛ 13 % и
  взносы работодателя 30 % округляются half-up, `net = gross − ndfl`. Выплата
  (`POST /payroll/{id}/pay`) создаёт расходную операцию на `net_amount` (валюта
  кошелька должна совпадать с валютой начисления) и переводит начисление в `paid`.
  Массовый расчёт `POST /payroll/calculate` идемпотентен. API: `GET/POST /employees`,
  `GET/PATCH/DELETE /employees/{id}`, `POST /employees/{id}/terminate`,
  `GET/POST /payroll`, `GET/PATCH/DELETE /payroll/{id}`,
  `POST /payroll/{id}/pay`, `POST /payroll/{id}/cancel`, `POST /payroll/calculate`,
  отчёт `GET /reports/payroll` (пересечение периодов, `cancelled` исключены,
  пересчёт в базовую валюту по курсу на `period_end`, `warnings` при отсутствии
  курса). Консоль: `payroll:clear` (тестовая очистка). Миграции
  `0_default_create_employees`, `0_default_create_payroll_payments`.
  Права: `employee/*` и `payroll/*` — admin и accountant.
- Тесты `tests/Unit/Payroll/PayrollCalculatorTest.php` (6) и
  `tests/Api/PayrollCest.php` (33): CRUD сотрудников, увольнение, расчёт налогов,
  дубли периодов, массовый расчёт и его идемпотентность, выплата с созданием
  операции, валютные ограничения, аннулирование, ограничения удаления, отчёт по ФОТ,
  RBAC (manager — 403, accountant — 200).
- Модуль `FixedAsset` — основные средства и амортизация (этап K1). Карточки ОС
  (`fixed_assets`: наименование, инвентарный номер, дата постановки, первоначальная
  и остаточная стоимость в копейках, срок полезного использования, метод
  `linear|reducing_balance`, статус `active|disposed`, привязка к кошельку и
  категории) и проводки амортизации помесячно (`asset_depreciation_entries`,
  уникальность `(asset_id, period_start)` — защита от повторного начисления).
  Начисление по календарным месяцам от месяца постановки, сумма месяца
  ограничена остаточной стоимостью; операция идемпотентна. API:
  `GET/POST /fixed-assets`, `GET/PATCH/DELETE /fixed-assets/{id}`,
  `POST /fixed-assets/{id}/restore`, `POST /fixed-assets/{id}/dispose`,
  `POST /fixed-assets/{id}/depreciate`, `POST /fixed-assets/depreciate`,
  `GET /fixed-assets/{id}/depreciation`. Консоль: `asset:depreciate [--as-of=]`
  (cron), `asset:clear` (тестовая очистка). ОС включены в активы балансового отчёта
  по балансовой стоимости на дату отчёта + блок `fixedAssets` в ответе.
  Миграция `0_default_create_fixed_assets`. Права: `fixed-asset/*` — admin,
  accountant и manager.
- Тесты `tests/Api/FixedAssetCest.php` (27): CRUD, пагинация и фильтры, списание,
  оба метода амортизации, ограничение остаточной стоимостью, идемпотентность,
  консольная команда, ОС в балансовом отчёте, RBAC (401 без токена).
- Модуль `Categorization` — правила автокатегоризации импортируемых банковских
  операций. Условия по полям `description` (синоним `purpose`) и `counterpartyInn`
  с операторами `contains`, `equals`, `startsWith`, `regex`; сравнение
  регистронезависимое, UTF-8. Правила сортируются по `priority`/`id`, тип
  категории должен совпадать с типом операции. API: `GET/POST /categorization-rules`,
  `GET/PATCH/DELETE /categorization-rules/{id}`, dry-run `POST /categorization-rules/test`
  (без сохранения). Категория подставляется в `BankStatementSyncService` при импорте
  выписки. Миграция `0_default_create_categorization_rules`.
  Права: `categorization-rule/*` — admin и manager.
- Модуль `Job` — собственная фоновая очередь задач на Cycle ORM (таблица `jobs`,
  без внешних зависимостей: `yiisoft/queue` отклонён из-за отсутствия стабильного
  API). Типы задач: `bank:statement:sync`, `recurring:run`, `notification:process`,
  `pdf:generate`, `currency:import-cbr`, `invoice:overdue-detection`. Статусы
  `pending`/`running`/`done`/`failed`, атомарное резервирование через
  `SELECT ... FOR UPDATE` в транзакции, повторы с экспоненциальной задержкой
  (1, 2, 4, 8 … минут, максимум час) до `maxAttempts` (по умолчанию 3).
  API (только admin): `GET /jobs`, `GET /jobs/{id}` с фильтрами `type`/`status`
  (список через запятую). Консоль: `queue:listen` (`--limit`, `--type`, `--sleep`,
  `--watch`), `queue:run <id>`, `queue:purge [--older-than=30]`.
  Миграция `0_default_create_jobs`.
- Асинхронный режим синхронизации выписки: `POST /bank/statements/sync` с
  опциональным `"async": true` ставит задачу `bank:statement:sync` и отвечает `202`
  с описанием задачи; по умолчанию поведение не изменилось (синхронно).
- Модуль `Idempotency` — защита повторных POST-запросов по заголовку
  `Idempotency-Key`. Поддержан на `POST /transactions`,
  `POST /transactions/transfer`, `POST /invoices`, `POST /invoices/{id}/payments`,
  `POST /bank/statements/sync` (в т.ч. `"async": true` — повтор возвращает ту же
  задачу, а не ставит вторую) и `POST /recurring-rules/{id}/run-now`. Повтор с тем
  же ключом и телом возвращает сохранённый ответ с заголовком
  `Idempotency-Replayed: true` и не выполняет операцию второй раз; тот же ключ с
  другим телом — `409`; параллельный повтор — `409`; ответы с кодом ≥ 400 и
  внутренние ошибки освобождают ключ. Срок жизни ключа — 24 часа, очистка —
  `idempotency:purge`. Миграция `0_default_create_idempotency_keys`.
- Файлы open-source-ready: `SECURITY.md`, `CHANGELOG.md`.
- Тест `ReportCest` больше не зависит от порядка запуска: добавлен `_before` с
  очисткой справочника контрагентов. Раньше при одиночном прогоне сьюта (порядок
  тестов случаен из-за `shuffle: true`) первый тест видел сидовые счета и
  проверки с жёстко зашитыми суммами падали.
- Тесты бюджета больше не зависят от id категорий из сидов: категории
  создаются и подчищаются через API (`tests/Api/BudgetCest.php`).
- Функциональный тест главной страницы актуализирован под имя приложения
  "Finance API" (`tests/Functional/HomePageCest.php`).
- Модуль `SberStatement`: импорт выписок SberAPI в транзакции Finik
  (дедупликация по внешнему id операции, постраничная пагинация, лимит 5 лет,
  логи синхронизации) с API `POST /sber/sync`, CRUD аккаунтов
  `GET|POST /sber/accounts`, `DELETE /sber/accounts/{id}` и консольными
  командами `sber:sync`, `sber:correspondents:sync`, `sber:correspondents:clear`.
- Модуль `SberCorrespondent`: справочник контрагентов SberAPI (`GET /sber/correspondents`,
  `GET /sber/correspondents/{id}`, `POST /sber/correspondents/sync`, dry-run),
  подстановка контрагента на основе ИНН/имени при импорте выписок.
- Общий клиент SberAPI (`src/Shared/Infrastructure/Http/SberApiClient`):
  PSR-18 cURL + mTLS, OAuth refresh, rate-limit backoff.
- Колонка `transaction.sber_correspondent_id` (nullable).
- Sber-заглушка и конфиги для функциональных тестов (`runtime/sber-stub.json`,
  подмена DI в `APP_ENV=test`).
- Модуль `Bank` (заменил Sber-модуль): подключения к банкам
  (`GET|POST /bank/connections`, `PATCH|DELETE /bank/connections/{id}`),
  проверка подключения `POST /bank/connections/{id}/test`, синхронизация
  выписок `POST /bank/statements/sync` и контрагентов
  `POST /bank/correspondents/sync` (с dry-run), справочник провайдеров
  `GET /bank/providers`. Учётные данные провайдеров хранятся зашифрованными
  (sodium secretbox, master key из `BANK_CREDENTIALS_MASTER_KEY`).
- Расширение справочника контрагентов (`Counterparty`): флаги
  `isCustomer`/`isSupplier`, кредитный лимит, срок оплаты, примечания;
  `POST/PATCH /counterparties` принимают новые поля, `GET /counterparties?role=`
  фильтрует по флагам.
- Модуль `Contract`: реестр договоров — CRUD
  (`GET|POST /contracts`, `GET|PATCH|DELETE /contracts/{id}`), статусы
  draft/active/expired/terminated, активация/расторжение
  (`POST /contracts/{id}/activate|terminate`), список счетов по договору
  (`GET /contracts/{id}/invoices`), договоры контрагента
  (`GET /counterparties/{id}/contracts`), фильтры `counterpartyId`/`status`/`expiringDays`.
- Модуль `Invoice`: счета на оплату — CRUD
  (`GET|POST /invoices`, `GET|PATCH|DELETE /invoices/{id}`), kind
  receivable/payable, статусы draft/sent/partially_paid/paid/overdue/cancelled,
  отправка/отмена (`POST /invoices/{id}/send|cancel`), оплата частями
  (`POST /invoices/{id}/payments` — создаёт Transaction и связку
  `invoice_payments`), список платежей и остаток (`GET /invoices/{id}/payments|outstanding`),
  счета контрагента и договора (`GET /counterparties/{id}/invoices`,
  `GET /contracts/{id}/invoices`), фильтры `kind`/`status`/`counterpartyId`/`contractId`/`overdue`/`from`/`to`.
- Отчёты AR/AP: `GET /reports/receivables?asOf=`,
  `GET /reports/payables?asOf=`, `GET /reports/aging?asOf=&kind=receivable|payable`
  — итоговая задолженность по контрагентам с бакетами просрочки
  (d0_30/d31_60/d61_90/d90plus).
- Фронтенд: разделы `#/contracts`, `#/invoices`, вкладки
  «Дебиторка»/«Кредиторка» в отчётах (`#/reports/receivables|payables`),
  вкладки «Договоры»/«Счета»/«Задолженность» в карточке контрагента,
  модалки `contract-form-modal`/`invoice-form-modal`/`invoice-payment-modal`,
  виджет «Дебиторка/кредиторка» на дашборде.
- Модуль платёжного календаря: плановые платежи
  (`GET|POST /scheduled-payments`, `GET|PATCH|DELETE /scheduled-payments/{id}`,
  `POST /scheduled-payments/{id}/mark-paid`) с прогнозом
  `GET /reports/payment-calendar?from=&to=&walletId=`; план-факт бюджетов
  (`GET /budgets/{id}/plan|plan-vs-fact`, `POST /budgets/{id}/plan`).
- Постраничные ответы: контракт `PaginatedResult<T>`
  (`src/Shared/Api/Pagination/`) и `ResponseFactory::paginated()`; конверт
  `{items, total, page, perPage, pages}` для `GET /wallets`, `/categories`,
  `/transactions`, `/budgets`, `/counterparties`, `/contracts`, `/invoices`,
  `/audit` с query-параметрами `?page=1&perPage=50` (`perPage` 1..200, дефолт 50,
  неверные значения — 422). Фронтенд: `DataPagination` (Gravity `Pagination` +
  «Найдено: N»), хук `usePageState`, обёртки `withPagination`/`fetchAllPages`;
  страницы кошельков, контрагентов, операций, договоров, счетов, бюджетов,
  аудита и детализации контрагента — с пагинацией и сбросом на 1-ю страницу
  при смене фильтров; дерево категорий и агрегации дашборда грузят все страницы.
- Миграция индексов производительности:
  `0_default_add_performance_indexes` — `transactions (date, type)`,
  `(wallet_id, date)`, `(category_id, date)`, `(counterparty_id, date)`,
  `(transfer_group_id)`; `invoices (status, due_at)`, `(counterparty_id, status)`;
  `scheduled_payments (due_date, status)`. Индексы `audit_logs` и
  `recurring_rules` уже созданы предыдущими миграциями — не дублируются.
  `EXPLAIN ANALYZE` на наборе 60k транзакций / 10k счетов / 10k плановых /
  50k audit: index/bitmap scan, seq scan на больших таблицах нет.
- Healthcheck-эндпоинты: `GET /health` (liveness: статус процесса,
  БД, timestamp) и `GET /ready` (readiness: БД + применённые миграции,
  `applied`/`total`/`latest`), оба публичные; `503`, если БД недоступна или
  есть неприменённые миграции. Модуль `src/Module/Health/`.
- Модуль повторяющихся операций: правило повторов —
  `GET|POST /recurring-rules`, `GET|PATCH|DELETE /recurring-rules/{id}`,
  ручной запуск `POST /recurring-rules/{id}/run-now` (создаёт транзакцию),
  вкл/выкл `POST /recurring-rules/{id}/toggle`; автосоздание по расписанию —
  консольная команда `recurring:run` (daily/weekly/monthly/quarterly/yearly
  с интервалом, днём недели/месяца, периодом действия);
  фронтенд `#/recurring` (список, фильтры, форма правила, запуск/вкл-выкл/удаление).
- Модуль `Currency`: сущность `CurrencyRate` (таблица
  `currency_rates`: `currency`/`baseCurrency`/`rate`/`rateDate`/`source`,
  unique по паре и дате, курс — в минорных единицах), сервис
  `CurrencyServiceInterface` (`getRate`, `convert`, `importCbrRates`,
  `listRates`), импорт курсов ЦБ РФ через PSR-18; API
  `GET /currency/rates?from=&to=&date=&source=` (постраничный, при заданных
  `from`/`to` отдаёт расчётный `conversion`), `GET /currency/rates/{id}`,
  `POST /currency/rates`, `PATCH|DELETE /currency/rates/{id}`,
  `POST /currency/rates/import`; консоль `currency:import-cbr`,
  `currency:rates:clear`; RBAC `currency/*` — admin + accountant.
- Мультивалютные переводы: колонки `transactions.to_amount`,
  `to_currency`, `rate`; `POST /transactions/transfer` принимает `toAmount`
  и `rate` (обязательны, когда валюты кошельков различаются; расхождение
  больше одной минорной единицы — 422, в одной валюте поля запрещены);
  объект операции отдаёт `currency`, `toAmount`, `toCurrency`, `rate`.
- Отчёты в базовой валюте: query-параметр `?baseCurrency=` у
  P&L, Cash Flow, балансового отчёта, дебиторки, кредиторки и aging
  (по умолчанию — настройка `currency.default`); курс берётся на дату
  операции/остатка, поддержан обратный (кросс-)курс; отсутствующий курс не
  ломает отчёт — сумма исключается из итогов и попадает в `warnings`
  (см. «Исправлено»). Балансовый отчёт возвращает `baseCurrency`, `assetsByCurrency`,
  `exchangeDifference`, а по каждому кошельку — `balanceBase`, `rate`,
  `historicalCost`.
- Фронтенд мультивалютности: вкладка «Валюты» в `#/settings`
  (курсы, кросс-курс, импорт с ЦБ), мультивалютные поля в форме перевода
  (сумма зачисления и курс, автоподстановка курса, кнопка «Пересчитать по
  курсу»), подпись суммы в базовой валюте под полем суммы в формах операции
  и перевода (`MoneyWithBase`), ключи `currencyRates`/`currencyConversion`.
- Расчёт НДС в операциях: колонки `transactions.vat_included`
  (bool, default true) и `transactions.vat_amount` (int, nullable), сервис
  `VatServiceInterface` (`extractVat(amount, rate, included) → {net, vat, gross}`,
  `calculateVat(net, rate)`, целочисленное округление half-up), VO `VatBreakdown`;
  `POST/PATCH /transactions` принимают `vatIncluded`, объект операции отдаёт
  `vatIncluded`, `vatAmount`, `netAmount`, `grossAmount`; НДС пересчитывается
  при изменении суммы, ставки или признака «включён/сверху».
- Счета-фактуры и книга НДС: сущность `VatInvoice` (таблица
  `vat_invoices`, soft delete), статусы draft/issued/paid/cancelled, суммы
  `netAmount`/`vatAmount`/`grossAmount` + `vatRate` (счёт хранится в рублях);
  API `GET/POST /vat-invoices` (фильтры `kind`/`status`/`counterpartyId`/`from`/`to`,
  постранично), `GET/PATCH/DELETE /vat-invoices/{id}`,
  `POST /vat-invoices/{id}/issue|cancel|pay|restore`, книга покупок/продаж
  `GET /reports/vat?from=&to=` (`sales`/`purchases` с разбивкой по ставкам и
  контрагентам, `payableVat`, блок `byTransactions` в RUB по курсу операции);
  RBAC `vat-invoice/*` и `report/vat` — admin + accountant.
- Вложения: модуль `src/Module/Attachment/` — сущность `Attachment`
  (таблица `attachments`: `entity_type`, `entity_id`, `file_name`, `mime_type`,
  `size`, `storage_path`, `uploaded_by`), хранилище за контрактом
  `StorageInterface` (`LocalStorage`, корень — `ATTACHMENT_STORAGE_PATH`,
  по умолчанию `/data/attachments`, в Docker — volume `attachment_data`),
  определение типа файла по содержимому (`finfo`, не по расширению), белый
  список MIME (pdf, изображения, csv/txt/xml, zip, doc/docx/xls/xlsx) и лимит
  10 МБ; API `GET /attachments` (фильтры `entityType`/`entityId`, постранично),
  `POST /attachments` (multipart), `GET /attachments/{id}` (скачивание файла),
  `DELETE /attachments/{id}`; типы владельцев: `transaction`, `invoice`,
  `vat-invoice`, `contract`, `counterparty`; загрузка/удаление — admin и
  manager, просмотр и скачивание — также accountant; аудит загрузок и
  удалений.
- Печатные формы: генерация PDF на сервере (`src/Module/Pdf/`,
  Dompdf + шаблоны `resources/templates/pdf/`) — счёт на оплату
  `GET /invoices/{id}/pdf`, акт выполненных работ `GET /invoices/{id}/act/pdf`,
  договор `GET /contracts/{id}/pdf`, счёт-фактура `GET /vat-invoices/{id}/pdf`;
  ответ — `application/pdf` с `Content-Disposition`, скачивание в браузере
  идёт через fetch с заголовком авторизации.
- Фронтенд вложений и PDF: вкладка «Вложения» в карточках счёта,
  договора, контрагента и счёта-фактуры (drag-and-drop зона, лимит 10 МБ,
  размер файла, скачивание, удаление), кнопки «PDF»/«Акт PDF» в карточках
  счёта и договора, `GET /auth/me` отдаёт `roles` для определения прав
  владения документами.
- Модуль `Notification`: сущности `Notification` (таблица
  `notifications`: `user_id` nullable = broadcast, `channel`, `event`, `subject`,
  `body`, `status` `pending|sent|failed`, `sent_at`, `error`, `payload` jsonb,
  `read_at`) и `NotificationRule` (таблица `notification_rules`: `name`, `event`,
  `channel`, `conditions` jsonb, `recipients` jsonb, `subject`, `is_active`),
  каналы доставки `in_app`/email (`symfony/mailer`)/Telegram/webhook, выборка
  правил по событию с точным сопоставлением контекста и служебными условиями
  `percentAtLeast`/`balanceBelow`/`daysLeftBelow`/`throttleHours`, шаблоны темы
  `{placeholder}`; API: `GET /notifications` (фильтры `status`/`channel`/`event`/
  `unread`, постранично), `GET /notifications/unread-count`,
  `GET /notifications/{id}`, `POST /notifications/{id}/read`,
  `POST /notifications/read-all`, `POST /notifications/{id}/retry`,
  `DELETE /notifications/{id}`, CRUD правил `GET/POST /notification-rules`,
  `GET/PATCH/DELETE /notification-rules/{id}`; консоль `notification:process`
  (доставка `pending`) и `notification:scan` (события `contract.expiring` и
  `balance.low`); RBAC: `notification/*` — все аутентифицированные,
  `notification-rule/*` — только admin; события `budget.threshold`,
  `invoice.overdue`, `scheduled.due` порождаются прикладным кодом.
- Фронтенд уведомлений: входящие `#/notifications` (фильтры по
  статусу/каналу/прочитанным, постранично, «прочитать», «прочитать все»,
  повтор доставки и удаление), админские правила `#/notification-rules`
  (CRUD, фильтры, переключатель активности, форма с выбором события, канала,
  порогов, адресатов и шаблона темы), колокольчик с бейджем непрочитанного в
  навбаре, пункт «Правила уведомлений» в меню шестерёнки (admin).

- `db:seed` дополнен демо-договорами и демо-счетами: три договора
  (`Д-2026-001`…`Д-2026-003`, из них два активных) и четыре счёта
  (`С-2026-001`…`С-2026-004`: три исходящих/входящих со статусом `sent`,
  один черновик, один заведомо просроченный и один без договора). Данные
  идемпотентны (существование проверяется по номеру и контрагенту), даты
  считаются относительно дня запуска, поэтому демо-стенд не «стареет».
  Сиды создаются через `ContractService`/`InvoiceService` — с валидацией и
  аудитом, как при работе через API.

### Изменено
- Согласование: согласовавшим (`approverId`) всегда считается пользователь из
  Bearer-токена, а не значение `approverId` из тела запроса — поле не принимается
  и игнорируется. Ранее можно было подставить чужого согласовавшего.
- Согласование: решение по уже решённой заявке возвращает `409`
  (`Approval request is already decided (status '…').`) — состояние проверяется в
  `ApprovalRequest::decide()` до записи. Тип объекта (`entityType`) ограничен
  `transaction` и `invoice`; другое значение — `422`.
- `POST /bank/statements/sync` с `"async": true`: существование подключения и
  корректность периода проверяются **до** постановки задачи в очередь
  (`404` / `422`) — ранее задача принималась и падала в воркере на каждой
  попытке. Для этого `BankStatementSyncServiceInterface` получил
  публичный `validatePeriod()`.
- Тесты модулей `Categorization` (`tests/Api/CategorizationCest.php`, 10) и
  очереди задач (`tests/Api/JobCest.php`, 11) — написаны; прогон отложен
  (общая БД, долгий прогон сьюта).
- Документация: `API.md` §21 «Categorization» приведён в соответствие с
  реализацией (одно условие `condition` объектом вместо массива `conditions`,
  поля `priority`/`categoryType`, `type` в dry-run опционален, промах — это
  `{"matched": false}` без прочих полей); Postman-коллекция — тела запросов
  Categorization (create/update/dry-run) приведены к реальному контракту.
- Тесты: добавлены `PaginationCest.php` (границы `page`/`perPage`, фильтры,
  вложенные списочные эндпоинты) и `HealthCest.php` (3) — написаны, не
  прогонялись; 7 существующих Cest приведены к новому контракту пагинации.
- Документация: `API.md` — раздел «Пагинация» в общих сведениях, отметки о
  постраничности у списочных эндпоинтов, раздел 16 «System — healthcheck»;
  Postman-коллекция — папка System пополнена запросами Health/Ready.
- Документация: `API.md` — раздел 19 «Attachment — вложения и печатные формы
  (PDF)», поле `roles` в контракте `GET /auth/me`, строки в таблице доступов
  по ролям; `.env.example` и `README.md` — переменная `ATTACHMENT_STORAGE_PATH`;
  Postman-коллекция — папка Attachment (загрузка, список, скачивание,
  удаление) и PDF-запросы.
- Сброс истории миграций, единая начальная миграция (проект до 1.0):
  `0_default_create_initial_schema` + `0_default_create_rbac_tables` вместо
  накопленных diff-миграций. Схема БД не изменилась.
- Таймаут старта `composer serve` в `tests/Api.suite.yml` увеличен
  (3с → 10с): исключена гонка, когда тесты стартуют раньше, чем dev-сервер
  успевает забиндить порт 8080 (падал весь Api-сьют на медленных машинах/CI).
- Права RBAC: роль `accountant` получила доступ к Sber-контрагентам
  (`sber/correspondents`, `sber/correspondents/view`).
- Права RBAC: роли `manager` добавлены префиксы `contract/*`,
  `invoice/*`; роль `accountant` — точечный доступ к просмотру договоров,
  счетов, контрагентов и их договоров/счетов; `counterparty/create` — только
  admin. После рефакторинга маршрутов выполнен `admin:sync`.
- Тесты: полный Api-сьют доведён до **201 tests, 1114 assertions OK**
  (добавлены `ContractCest` 16, `InvoiceCest` 31, расширены `ReportCest` 11,
  `CounterpartyCest` 11; BankCest — 37 tests / 232 assertions).  Добавлен `RecurringCest` (23 tests / 101 assertions, прогнан через
  `--filter Recurring`); полный Api-сьют не прогонялся.
- Права RBAC: роли `manager` добавлен префикс `recurring-rule`;
  accountant — без доступа к повторам. После добавления маршрутов выполнен
  `admin:sync` («21 items created/updated»).
- Тесты: добавлены `CurrencyCest.php` (23) и `MultiCurrencyCest.php` (7:
  обе ноги мультивалютного перевода и каскадное удаление, обязательность
  `toAmount`/`rate`, проверка курса, запрет полей в одной валюте, отчёты в
  базовой валюте, курсовая разница, 422 при отсутствии курса) — написаны,
  не прогонялись.
- События: `budget.threshold` порождается в `BudgetService` при
  превышении порога, `invoice.overdue` — в `InvoiceService::overdueDetection`
  (детектируется при `GET /invoices?overdue=true`), `scheduled.due` — в
  `ScheduledPaymentService::overdueDetection` (при чтении списка платежей, то
  есть при наступлении просрочки, несмотря на название события);
  `contract.expiring` и `balance.low` порождает `notification:scan`.
- Права RBAC : после добавления маршрутов `notification/*` и
  `notification-rule/*` выполнен `admin:sync` (24 items).
- Права RBAC: роль `accountant` получила префикс `currency`; после
  добавления маршрутов `currency/*` выполнен `admin:sync`.
- Тесты: добавлены `tests/Unit/Vat/VatServiceTest.php` (18),
  `tests/Api/VatCest.php` (8) и `tests/Api/VatInvoiceCest.php` (34) —
  написаны, не прогонялись (по директиве).
- Права RBAC: роль `accountant` получила префикс `vat-invoice`
  (плюс `report/vat` через `report/*`); после добавления маршрутов выполнен
  `admin:sync` («30 items created/updated»).
- Документация: `TZ.md` — блок статуса с отклонениями (`pay`,
  soft delete из любого статуса, книга НДС только в RUB, без фронтенда);
  `API.md` — раздел 18 «VAT — НДС и счета-фактуры», поля НДС в контракте
  транзакции; Postman-коллекция — папка VAT, поле `vatIncluded` в теле
  операции.
- Документация: `TZ.md` — блок статуса и отметка об отклонении по
  курсовым разницам (считаются, не хранятся); `API.md` — параметр
  `baseCurrency` у отчётов, поля `toAmount`/`toCurrency`/`rate` в переводе,
  раздел 17 «Currency — курсы валют»; Postman-коллекция — папка Currency и
  параметр `baseCurrency` в отчётах.

### Исправлено
- Клик по кнопке «…» в строке таблицы открывал карточку/модалку поверх меню:
  `Table` из `@gravity-ui/uikit` вешает `onRowClick` на `<tr>`, поэтому клик по
  `DropdownMenu` всплывал до строки — на страницах основных средств и складских
  остатков меню перекрывал `Sheet`, на счетах и договорах — уводил на карточку
  документа. Добавлен общий хелпер `frontend/src/finik/shared/lib/table.ts`
  (`isInteractiveRowClick`): клик, начавшийся на интерактивном элементе
  (кнопка, ссылка, `input`/`select`/`textarea`, интерактивные ARIA-роли,
  `contenteditable`), не обрабатывается как клик по строке.
- Формы правки открывались пустыми (не заполнялись значениями сущности):
  `react-hook-form` читает `defaultValues` только при первом монтировании, а
  модалки правки в списках смонтированы постоянно (переключается только
  `open`) — значения вычислялись один раз при загрузке страницы, когда сущность
  ещё была `null`. Исправлено для модалок основных средств, товаров, складов,
  складских движений, сотрудников и начислений ФОТ: дефолты вынесены в функции
  `fromAsset`/`fromProduct`/`fromWarehouse`/`fromMovement`/`fromEmployee`/
  `fromPayment`, а `useEffect` перечитывает их при каждом открытии и при смене
  карточки. Форма выплаты ФОТ сбрасывает кошелёк и дату между открытиями.
- `PATCH /users/{id}` и `PATCH /auth/me` **стирали профильные поля, которых не было в
  теле запроса**: контроллеры передавали сервису `null` и для отсутствующего поля, и для
  явной пустой строки, а сервис вызывал `User::changeProfile()` безусловно — достаточно
  было отправить только `role` или `phone`, чтобы обнулить ФИО. Теперь контроллеры
  собирают карту переданных полей (`profileChanges()` по `array_key_exists`), а
  `UserManagementService::updateUser()` / `AuthService::updateProfile()` применяют только
  их: отсутствующий ключ сохраняет текущее значение, `null` в значении очищает поле.
  Контракты сервисов приняли `array $profileChanges` вместо четырёх nullable-параметров.
  Покрыто тестами `UsersCest::updateUserKeepsFieldsMissingFromBody` и
  `AuthCest::updateProfileKeepsFieldsMissingFromBody`.
- `BudgetService::usage()` собирал `BudgetUsage` с перепутанными позиционными
  аргументами, из-за чего в ответе `/budgets/{id}/usage` менялись местами
  процент и порог оповещения — ошибка ломала и API-тесты бюджетов, и пороги
  уведомлений.
- Падение гидратации Cycle `Can't hydrate an entity because property and value
  types are incompatible` в `TaxProfile` и `ApprovalRequest`: перечисления
  хранились через `#[Column(type: 'enum')]`, тогда как в БД и во всех остальных
  сущностях проекта это обычные `varchar`. Перечисления переведены на
  string-backed свойства с конверсией в геттерах.
- `CycleTaxProfileRepository::findAllActive()` фильтровал по колонке `is_active`
  вместо имени свойства `isActive` — выборка активных профилей не работала.
- Поле `region` профиля налога было в ответе API, но не принималось при создании;
  добавлена валидация (`StringValue` + `Length(max: 20)`).
- Удалён дублирующийся `catch` в `PayrollController::get()` и мёртвые `catch` в
  `StockController` — недостижимые ветки, которые Psalm считал неиспользуемым
  кодом.
- Юнит-сьют Codeception не запускался вовсе (фатальная ошибка при загрузке
  `tests/Unit/Bank/BankStatementMappingServiceTest.php`): стаб
  `FakeCounterpartyRepository` не реализовывал методы, появившиеся после
  введения мягкого удаления контрагентов (`findWithDeleted`, `delete`,
  `restore`), и всё ещё объявлял старый `search()` вместо `searchPage()`.
  Добавлена реализация, теперь `make test -- Unit` проходит
  (`68 tests, 126 assertions`), включая новый `ReportWarningCollectorTest`.
- Отчёты падали с `422 currency_rate_unavailable`, если в базе нет курса валюты
  на дату операции: из-за одного кошелька в валюте без курса становились
  недоступны P&L, Cash Flow, балансовый отчёт, дебиторка/кредиторка/aging и
  книга НДС, а вместе с ними — дашборд. Теперь отчёт всегда строится по
  доступным курсам: непересчитанная сумма не входит в итоги, а пропуск
  перечисляется в новом поле `warnings[]` (`code`, `currency`, `baseCurrency`,
  `date`, `amount` в исходной валюте, `itemsCount`, `truncated`; группировка по
  паре валют и дате, максимум 50 записей). Курсовая разница балансового отчёта
  при непустых `warnings` возвращается как `null` — сравнивать неполные суммы
  бессмысленно; остатки непересчитанных кошельков видны в `assetsByCurrency`.
  Строгая ошибка `422` сохранена там, где сумму вводит пользователь:
  конвертация при переводе между кошельками и предпросмотр в
  `GET /currency/rates?from=&to=&date=`. Фронтенд показывает предупреждения
  списком на дашборде и в каждом разделе отчётов.
- Команда `php ./yii currency:seed [from] [to] [--step=7]` — массовый импорт
  курсов ЦБ РФ за диапазон дат (по умолчанию последние 6 месяцев с шагом неделя).
  Нужна, если в базе уже есть операции в валюте, отличной от базовой.
- Удаление операции, оплатившей счёт, больше не оставляет счёт «залипшим»
  оплаченным: платёж отвязывается, `paidAmount` и статус счёта
  пересчитываются (`paid` → `partially_paid`/`sent`), и счёт снова можно
  удалить. Связь идёт через событие `transaction.deleted`
  (`config/common/events/invoice.php`, слушатель
  `InvoicePaymentListener`) — прямой зависимости Transaction → Invoice нет,
  поэтому не возникает цикла сервисов (Invoice и так создаёт операции оплаты
  через контракт Transaction). Регрессия ловила 6 падений `InvoiceCest`
  (`409 Invoice cannot be cancelled in its current status.`), добавлен тест
  `deletingPaymentTransactionReleasesInvoice`.
  Обратного восстановления связи при `POST /transactions/{id}/restore` нет —
  платёж по счёту регистрируется заново (ограничение зафиксировано в TZ/API).
- `BudgetCest: planVariancePercentComputed` больше не зависит от чужих
  fixtures: сценарий нулевого факта переведён на пустой период 2019 года
  (общая тестовая БД содержит операции за текущий месяц).
- Ложные падения API-сьююта на нагруженном хосте: Docker Desktop — одна
  LinuxKit-VM на 4 vCPU / ~3 ГБ RAM, своп хоста выбирается до конца; при
  работающих `app` и `frontend` простые POST-запросы уходили за 30 с (реальное
  время — 0,13 с) и давали `cURL error 28`, а `RunProcess` не успевал поднять
  `yii serve` (`cURL error 7`). В `tests/Api.suite.yml` подняты таймауты REST
  (`timeout: 120`) и ожидание старта сервера (`sleep: 30 → 60`); прогонять
  backend-тесты стоит при остановленных `app`/`frontend` (тесты поднимают
  собственный `composer serve`).
- FrankenPHP-воркер держал устаревшие ORM-объекты между запросами: после
  обработки события сущность уведомления могла прийти в уже удалённом/изменённом
  состоянии. В местах, где это проявлялось, добавлен точечный `refreshHeap()`.
- Уведомления и правила принимали одиночные значения в фильтрах `status`,
  `channel`, `event`, хотя OpenAPI описывал перечисление: перечисление через
  запятую (`?status=sent,failed`, `?event=budget.threshold,invoice.overdue`)
  теперь работает и там, где раньше возвращалось `422`/пустой список;
  неизвестное значение по-прежнему даёт `422` с указанием индекса
  (например, `status.0`).
- Тема уведомления не могла быть пустой: nullable-колонка `subject` и очистка
  темы в `PATCH /notification-rules/{id}` (`subject: null` возвращает тему по
  умолчанию).
- Отчёты могли показать курс не той даты: `ReportService` кэшировал курсы в
  свойстве сервиса, а FrankenPHP-воркер держит сервисы между запросами —
  кэш жил дольше одного запроса. Теперь кэш локальный (передаётся по
  ссылке в `toBase`/`resolvedRate`/`walletHistoricalCostAsOf`/`buildArAp`),
  сервис не хранит состояние между вызовами. Заодно `resolvedRate()`
  поддерживает обратную пару курсов (например, USD→RUB через базу), тем же
  правилом дополнен `CurrencyService::convert`.
- `POST /rbac/roles/{name}/assign` назначал роль, не снимая прежних
  (пользователь копил роли). Теперь assign ставит роль **единственной**:
  `RbacService::assignRole` снимает все прочие назначения перед присваиванием;
  `UserManagementService::replaceRoles` упрощён до делегирования. Модель
  системы — «одна роль на пользователя».
- Правки по аудиту модуля Bank: транзакционная обёртка импорта выписки,
  токен доступа передаётся в fetch-методы провайдера, пустой шифрованный
  payload декриптится в пустой массив, учётные данные при PATCH не затираются
  пустыми значениями и валидируются с учётом уже сохранённых, граница периода
  синхронизации — 5 лет (не календарный год), повтор 5xx/429 в HTTP-клиенте,
  изоляция сбоев по подключениям в `syncAllActive`, `WalletNotFoundException`
  при создании подключения → 404, проверка подключения через live-запрос.
- `make test` / `make codecept` падали с `unknown shorthand flag: 'e'`:
  флаги `-e APP_ENV/APP_DEBUG/APP_C3` передавались в `docker compose`, а не в
  `docker compose run` (см. «Изменено» — фикс гонки RunProcess).
- Вложения удалённого документа оставались в базе и на диске: в таблице
  `attachments` владелец хранится строками (`entity_type`/`entity_id`), внешнего
  ключа нет, поэтому удаление контрагента/счёта/договора через API не уносит
  их файлы. Каскадное удаление - сейчас сироты
  чистятся через `DELETE /attachments/{id}` (в `_after` тестов добавлена
  уборка вложений).
- Закрытая диалоговая форма запрашивала справочник кошельков даже без
  открытия: модалки оплаты счёта, операции, перевода, планового платежа,
  банковского подключения, повторяющейся операции и роли выполняли
  `GET /wallets` безусловно. У пользователя без права `wallet/*` (например,
  у бухгалтера на странице счёта) запрос возвращал `403`, и приложение
  уводило его со страницы на экран «Доступ запрещён». Теперь справочник
  запрашивается только при открытой модалке (`useWalletsQuery(..., { enabled:
  open })`).
- Перевод между кошельками: курс и сумма зачисления подставляются
  **автоматически** (без нажатия «Пересчитать по курсу») при выборе кошельков
  с разными валютами, при изменении суммы и даты — раньше автозаполнение
  срабатывало только по кнопке. Ручное редактирование уважается через
  `formState.dirtyFields`: если пользователь изменил `rate` или `toAmount`,
  автоподстановка для этого поля отключается, пока он не нажмёт
  «Пересчитать по курсу» или не очистит поле (очистка немедленно возвращает
  авто-режим). Одинаковые валюты — поля скрыты; нет курса на дату —
  предупреждение как в `MoneyWithBase`, ввод не блокируется
  (`transfer-form-modal.tsx`: `applyAutoValue`/`setManualValue` поверх
  `setValue` + `resetDefaultValues` RHF; `defaultValuesRef` держит актуальные
  дефолты — `form.formState.defaultValues` в пределах одного тика устаревает).
  Проверено headless Chrome + CDP (13 сценариев): автозаливка 84,93 /
  84 930,00 без кнопки; ручной 90,00 пережил смену суммы (180 000,00) и смену
  даты на 03.10 при новом биржевом 83,48 (остался 95,00 / 190 000,00);
  кнопка вернула биржевой курс; одинаковые валюты скрыли поля и вернули
  авто-заливку; смена даты без ручного ввода обновила курс (83,48 → 84,93).
- **Фронтенд-тесты (Task 6)** — юнит и E2E:
  - **Vitest + Testing Library** (`vitest.config.mts`, jsdom): 31 тест —
    shared-утилиты (download, table, money), entity-мапперы (transaction,
    budget), `MoneyWithBase`, `TransferFormModal` (валидация, мультивалютная
    секция). Обязательные настройки: `css: { postcss: {} }` (проектный
    PostCSS/Tailwind ломается в Vite) и `test.server.deps.inline:
    [/@gravity-ui/]` (иначе «Unknown file extension ".css"»); полифиллы
    (matchMedia/ResizeObserver/scrollIntoView/pointer) в `src/test/setup.ts`,
    обёртка ThemeProvider + QueryClientProvider — `src/test/render.tsx`.
  - **Playwright** (модуль Playwright@1.62, `e2e/`): 11 тестов — логин/403,
    RBAC (три роли, скрытие пунктов меню), форма операции (income/expense,
    категории по типу), перевод с автоподстановкой курса (84,93/84 930,00),
    таблицы (инвойсы/товары), навигация. Весь `/finik-api/*` мокается
    ролезависимо (`e2e/support/api-mock.ts`): 403 для недоступных разделов,
    `/auth/me` — роли, списки — конверт `{items,total,...}`, отчёты —
    объектные формы; бэкенд для E2E не нужен. Хелперы UI (логин, Gravity
    Select) — `e2e/support/ui.ts`.
  - **Запуск:** `make test-frontend` (Vitest в сервисе `frontend-test`, образ
    `node:22-slim`) и `make test-e2e` — docker-сервис `e2e` на
    `mcr.microsoft.com/playwright:v1.62.0-noble` (`ipc: host`, `shm_size: 1gb`,
    общий volume `frontend_node_modules`, ждёт готовности `http://frontend:3000`);
    на хосте — `E2E_BASE_URL=<url> bun run test:e2e` (против собранного фронта).
    Скрипты `test`/`test:watch`/`test:coverage`/`test:e2e` в `frontend/package.json`.
    Нюансы среды: jsdom под Bun в контейнере падает («addEventListener ... not a
    valid instance of EventTarget») — юнит-тесты гоняются под Node
    (`frontend-test`); в e2e гравитация Gravity `Select` перерисовывает пункты на
    hover, из-за чего `option.click()` в контейнере ловил «element was detached»
    — хелпер `selectGravityOption` кликает с `force: true` и retry-циклом.

## [0.1.0] — 2026-09-21

### Первый публичный набросок
- REST API (Yii3 + Cycle ORM + PostgreSQL): кошельки, категории, транзакции
  (включая переводы), бюджеты, отчёты (P&L, Cash Flow, Balance Sheet),
  экспорт для 1С (CSV/JSON), настройки, RBAC, auth по Bearer-токенам.
- SPA-фронтенд (Next.js 16, React 19, Gravity UI, TanStack Query, Zustand).
- Swagger UI на входном порту, Postman-коллекции в `postman/`.
- Docker Compose (FrankenPHP + PostgreSQL + Next.js), Makefile-обёртки.

[Unreleased]: https://gitverse.ru/zloizaya/finik/compare/0.1.0...HEAD
[0.1.0]: https://gitverse.ru/zloizaya/finik/releases/tag/0.1.0