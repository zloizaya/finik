# Finik

**Система управленческого финансового учёта для малого бизнеса: REST API + SPA.**

[![License: AGPL v3](https://img.shields.io/badge/License-AGPL_v3-blue.svg)](https://www.gnu.org/licenses/agpl-3.0)
[![PHP Version](https://img.shields.io/badge/PHP-8.4%2B-777BB4.svg)](https://www.php.net/)
[![Next.js](https://img.shields.io/badge/Next.js-16-000000.svg)](https://nextjs.org/)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-16%2B-4169E1.svg)](https://www.postgresql.org/)

Finik — это open-source платформа для контроля денежных потоков, бюджетирования
и формирования управленческой отчётности. Спроектирована для ИП и ООО, которые
ведут бухгалтерский учёт в 1С, но нуждаются в отдельном инструменте для
оперативного управления финансами.

Система состоит из двух частей:

- **Бэкенд** (`src/`) — REST API на PHP 8.4 / Yii3 / Cycle ORM / PostgreSQL.
- **Фронтенд** (`frontend/`) — SPA на Next.js 16 / React 19 / Gravity UI / TanStack Query.

## Возможности

- **Кошельки** — учёт денежных средств с автоматическим расчётом баланса на основе транзакций.
- **Транзакции** — доходы, расходы и переводы между кошельками. Суммы хранятся в копейках (целые числа) для точности расчётов.
- **Категории** — иерархическая структура для классификации доходов и расходов.
- **Бюджеты** — лимиты по категориям с порогами оповещения.
- **Отчёты** — Income Statement (P&L), Cash Flow, Balance Sheet (управленческий), а также **Дебиторка/кредиторка** (AR/AP) с разбивкой по срокам просрочки (Aging), **прогноз кассовых разрывов** на 90 дней (дни риска, «виновники» разрыва, уведомления) и **рентабельность по клиентам** с когортным анализом (Retention/LTV по месяцам первой оплаты).
- **Контрагенты** — справочник с реквизитами, ролями «покупатель/поставщик», кредитным лимитом и сроком оплаты.
- **Договоры** — реестр договоров со статусами (draft/active/expired/terminated), активация/расторжение, привязка к контрагентам и счетам (`#/contracts`).
- **Счета на оплату** — выписка счетов (`receivable`/`payable`), оплата частями с созданием транзакций, статусы, остаток к оплате и просрочка (`#/invoices`).
- **НДС** — расчёт налога в операциях (`vatRate` + `vatIncluded`, суммы с НДС/без НДС), счета-фактуры (`/vat-invoices`, статусы draft/issued/paid/cancelled) и книга покупок/продаж `GET /reports/vat`. **Ретро-разбор** (`POST /vat/retro-analyze` → `POST /vat/retro-apply`): пакетное предложение ставок НДС для проведённых операций по правилам «контрагент → категория → описание → кратность суммы» с dry-run и объяснением каждого предложения.
- **Ассистент-навигатор** — вопросы на естественном языке без LLM (`POST /assistant/ask`): «сколько потратили на аренду», «кто нам должен», «прогноз на месяц», «топ контрагентов», «покажи аномалии», «остатки на кошельках».
- **Экспорт для 1С** — выгрузка данных в CSV/JSON для последующей загрузки в бухгалтерскую систему.
- **Импорт операций** — мастер загрузки CSV/XLSX и банковских выписок (1С «Клиент-Банк» .txt, Statement .xlsx — `#/imports`): предпросмотр с автоопределением кодировки/разделителя, сопоставление колонок с эвристикой, построчные ошибки не прерывают импорт (`POST /imports/preview` → `/imports/commit`).
- **Обмен с 1С** — двусторонний импорт/экспорт в формате CommerceML 3.1 (`POST /1c/import`, `GET /1c/export`, `POST /1c/sync`): приём справочников «Контрагенты» и «Номенклатура» с сопоставлением по идентификатору 1С, выгрузка платёжных документов и счетов за период.
- **Настройки** — управление ставкой НДС, валютой и форматами экспорта; вкладка «Банки» — подключения к банковским счетам.
- **Банки** — подключения к банкам (провайдеры: Sber + тестовый stub), шифрование учётных данных, синхронизация выписок в транзакции и контрагентов в справочник (`bank/*`).
- **Пользователи** — управление учётными записями и профилями (`#/users`, только admin).
- **Вложения** — загрузка документов (PDF, изображения, CSV, XLSX, DOCX и др. до 10 МБ) к операциям, счетам, счетам-фактурам, договорам и контрагентам (`#/attachments` на карточках сущностей).
- **Шаблоны документов** — Office-шаблоны (`.docx`/`.xlsx`) для печатных форм: счёт, акт, договор, счёт-фактура НДС. Загрузка с проверкой типа файла по содержимому и лимитом 10 МБ, один активный шаблон на вид документа, справочник плейсхолдеров `{{…}}` (карточка «Доступные плейсхолдеры» под таблицей настроек, по видам документов) и предупреждения о неизвестных ключах при загрузке, замена файла отдельным эндпоинтом. Вкладка «Шаблоны документов» в настройках (`#/settings`, только admin; менеджер — права API, бухгалтер — только чтение).
- **PDF-документы** — печатные формы счёта на оплату, акта выполненных работ, счёта-фактуры (УФД/УФД-Д) и договора генерируются на сервере (Dompdf), доступны администратору, менеджеру и бухгалтеру.
- **Уведомления** — входящие с бейджем непрочитанного в навбаре (`#/notifications`), правила подписки на события превышения бюджета, просрочки счёта/платежа, низкого остатка и истечения договора с каналами `in_app`/email/Telegram/webhook и порогами срабатывания (`#/notification-rules`, только admin).
- **Основные средства** — карточки ОС (линейная/убывающая амортизация, остаточная стоимость, срок полезного использования), начисление амортизации помесячно с идемпотентной защитой от повторов, списание и учёт балансовой стоимости в балансовом отчёте (`#/fixed-assets`).
- **Сотрудники и ФОТ** — справочник сотрудников (оклад, день выплаты, статусы, увольнение) и начисления ФОТ с расчётом НДФЛ и страховых взносов, массовый расчёт за период, выплата с созданием расходной операции и отчёт по ФОТ (`#/employees`, `#/payroll`).
- **Складской учёт** — товары и склады, движения (приход/расход/инвентаризация) с контролем неотрицательного остатка на всех датах, остатки по парам «товар + склад» и оценка запасов по средневзвешенной стоимости (`#/products`, `#/warehouses`, `#/stock`).
- **Налоговые режимы** — профиль компании (УСН доходы, УСН доходы−расходы, патент, ОСНО) со ставкой и регионом, расчёт налога по фактическим операциям периода с округлением half-up (`GET /tax/calculation`), календарь сроков (`/tax/*`).
- **Согласование** — правила порогового согласования для операций и счетов: при создании суммы не меньше порога автоматически заявка на согласование, решение по заявке бухгалтером (`/approvals`, `/approval-rules`). Согласовавшим всегда считается пользователь токена (поле `approverId` в теле игнорируется), повторное решение по решённой заявке — `409`, тип объекта ограничен `transaction`/`invoice`.
- **RBAC** — контроль доступа с ролями по умолчанию (`admin`, `manager`, `accountant`) и CRUD-ролями через API.
- **Проекты** — сквозная аналитическая разметка финансовых документов: проект можно привязать к операциям (в т.ч. переводам), бюджетам, договорам, счетам и плановым платежам; по проекту считается план-факт (доходы/расходы/маржа против бюджета проекта, отклонение, операции вне плана) и ведётся команда участников. У менеджера доступ ограничен проектами, где он участник команды (`#/projects`, `#/projects/{id}`).
- **Группа компаний** — учёт по нескольким юридическим лицам: справочник юрлиц (налоговый режим, ставка, реквизиты), привязка кошельков/контрагентов/договоров/счетов к юрлицу, консолидированный отчёт (P&L / cash flow / баланс по каждому юрлицу и суммарно, с разбивкой по налоговым режимам), глобальный селектор «Юрлицо» в навбаре («одно окно» для отчётов) и ограничение доступа пользователя к юрлицам (`#/legal-entities`, только admin; бухгалтер/менеджер — просмотр и консолидация).
- **Заявки на оплату** — согласование платежей с бюджетным «светофором»: зелёный/жёлтый/красный уровень по остатку бюджета на дату оплаты **с учётом уже согласованных, но не оплаченных заявок** (committed), маршруты согласования (условие срабатывания по сумме/проекту/категории и шаги «все/любой из роли или пользователя»), подача заявки, согласование, отклонение и оплата (сразу или запланировать); внешнее согласование — одноразовые ссылки-токены в письме/email-уведомлении, публичная страница решения `/approval/{token}` без входа в систему, webhook'и Telegram/MAX и повторная отправка ссылок из карточки (`#/payment-requests`, `#/approval-routes`).
- **OpenAPI/Swagger** — интерактивная документация по всем эндпоинтам.
- **SPA** — единый интерфейс на Gravity UI: дашборд, таблицы, формы, экспорт, RBAC, пользователи.

## Стек

| Компонент | Технология |
|-----------|------------|
| Бэкенд: язык | PHP 8.4+ (строгая типизация) |
| Бэкенд: фреймворк | Yii3 (`yiisoft/app-api`) |
| Бэкенд: ORM | Cycle ORM |
| Бэкенд: БД | PostgreSQL 16 |
| Бэкенд: runtime | FrankenPHP (worker mode) |
| Бэкенд: аутентификация | API-токены (Bearer + httpOnly-cookie для SPA) |
| Бэкенд: RBAC | yiisoft/rbac + yiisoft/rbac-cycle-db |
| Бэкенд: миграции | cycle/migrations |
| Бэкенд: тесты | Codeception (functional API) |
| Бэкенд: стат. анализ | Psalm (level 1), PHPStan (level 6) |
| Фронтенд: фреймворк | Next.js 16 (App Router), React 19, TypeScript (strict) |
| Фронтенд: UI | Gravity UI (`@gravity-ui/uikit/navigation/charts/…`) |
| Фронтенд: данные | TanStack Query 5, Zustand, React Hook Form + Zod |
| Фронтенд: runtime | Bun 1 (`oven/bun`), standalone-сервер Next.js |
| Документация | OpenAPI/Swagger |

## Быстрый старт

### Требования

- Docker и Docker Compose
- PHP 8.4+ (для локальной разработки без Docker)
- Bun 1 (для локального запуска фронтенда)

### Запуск через Docker

```bash
git clone git@gitverse.ru:zloizaya/finik.git
cd finik
cp .env.example .env
make up
```

После запуска:

- приложение (SPA): **http://localhost** (порт 80), Swagger — **http://localhost/swagger**;
- API: **http://localhost:8080**;
- PostgreSQL: localhost:5432 (логин/пароль из `.env`).

Контейнер `app` (FrankenPHP) поднимает бэкенд; `frontend` (Bun) ставит зависимости,
собирает production-сборку Next.js (`next build` + standalone) и запускает её.
Запросы `/finik-api/*`, `/swagger` и `/assets/*` проксируются с порта 80 на бэкенд
(см. `frontend/next.config.ts`).

### Первичная настройка бэкенда

1. Примените миграции (создаёт схему БД и таблицы RBAC/Auth):
   ```bash
   make yii migrate:up --no-interaction
   ```

2. Засейте демо-данные (категории, контрагенты, договоры и счета):
   ```bash
   make yii db:seed
   ```
   Команда идемпотентна: повторный запуск ничего не дублирует. Она создаёт
   стандартные категории и 5 контрагентов, а также 3 договора и 4 счёта
   (включая просроченный) — чтобы отчёты, реестры и AR/AP были не пустыми
   сразу после установки.

3. Создайте демо-пользователей и роли:
   ```bash
   make yii user:seed
   ```
   (эквивалент — вручную: `make yii user:create admin@finik.local secret123 admin` и т.д.)

4. Синхронизируйте права из маршрутов:
   ```bash
   make yii admin:sync
   ```

5. Загрузите курсы валют (нужно, если в базе есть операции в валюте, отличной
   от базовой — иначе такие суммы не попадут в отчёты по базовой валюте и будут
   перечислены в `warnings`):
   ```bash
   make yii currency:seed            # последние 6 месяцев с ЦБ, шаг — неделя
   make yii currency:seed 2026-01-01 2026-12-31
   ```

6. Откройте **http://localhost** и залогиньтесь (например, `admin@finik.local` / `secret123`).

> **Демо-доступы** (`admin@finik.local`/`secret123`, `manager@finik.local`/`mng123`,
> `accountant@finik.local`/`acc123`) — только для локальной разработки. В проде
> команды `db:seed` и `user:seed` отключены; пользователей создавать через
> `make yii user:create <email> <password> [role]`.

### Локальный запуск фронтенда (без Docker)

```bash
cd frontend
bun install
bun run dev          # http://localhost:3000 (требуется бэкенд на :8080)
```

### Переменные окружения

| Переменная | Назначение |
|------------|------------|
| `APP_ENV`, `APP_DEBUG` | режим бэкенда |
| `DB_HOST`, `POSTGRES_DB/USER/PASSWORD`, `POSTGRES_PORT` | подключение к PostgreSQL |
| `APP_PORT` | порт бэкенда на хосте (по умолчанию `8080`) |
| `FRONTEND_PORT` | порт SPA на хосте (по умолчанию `80`) |
| `FINIK_API_URL` | адрес бэкенда для серверного прокси фронтенда (в Docker — `http://app:80`) |
| `NEXT_PUBLIC_API_URL` | прямой адрес API из браузера; если задан, прокси не используется. **Внимание:** с cookie-аутентификацией SPA этот режим требует `credentials: 'include'` и CORS с `Access-Control-Allow-Credentials` — в таком режиме токен придётся передавать вручную через `Authorization` |
| `API_TOKEN_TTL_DAYS` | срок жизни API-токена в днях (по умолчанию 30; `0` — бессрочные токены и session-cookie) |
| `BANK_CREDENTIALS_MASTER_KEY` | master-ключ (32 байта, base64) для шифрования учётных данных банков; генерация — `yii bank:credentials:generate-key` |
| `ATTACHMENT_STORAGE_PATH` | каталог хранения загруженных вложений (по умолчанию `/data/attachments`; в Docker — именованный volume `attachment_data`) |
| `DOCUMENT_TEMPLATE_STORAGE_PATH` | каталог хранения Office-шаблонов печатных форм (по умолчанию `/data/document-templates`; в Docker — именованный volume `document_template_data`) |
| `MAILER_DSN` | DSN Symfony Mailer для email-канала уведомлений (пусто/`null://null` — отправка не выполняется) |
| `MAILER_FROM_ADDRESS` | адрес отправителя писем с уведомлениями |
| `TELEGRAM_BOT_TOKEN` | токен Telegram-бота для канала `telegram` (пусто — канал отключён) |
| `NOTIFICATION_WEBHOOK_URL` | URL по умолчанию для канала `webhook`, если получатель не задан в правиле |
| `SWAGGER_PUBLIC` | если `1` — Swagger UI доступен без аутентификации (в проде по умолчанию `/swagger*` возвращает 404) |

### Команды

| Команда | Назначение |
|---------|------------|
| `make up` / `make down` / `make clear` | Поднять / остановить / очистить окружение |
| `make yii <command>` | Любая консольная команда приложения |
| `make yii db:seed` | Засеять демо-данные: категории, контрагенты, договоры, счета (идемпотентно) |
| `make yii currency:seed [from] [to] [--step=7]` | Импортировать курсы ЦБ РФ за диапазон (по умолчанию — 6 месяцев с шагом неделя) |
| `make yii currency:rates:clear` | Удалить все курсы валют |
| `make psalm` | Статический анализ |
| `make test` | Функциональные тесты Codeception |
| `make coverage` | Покрытие кода (Xdebug, Unit-сьют) → HTML-отчёт `tests/_output/coverage/` |
| `make test-frontend` | Фронтенд: юнит-тесты Vitest + Testing Library (сервис `frontend-test`, node) |
| `make test-e2e` | Фронтенд: E2E-тесты Playwright (сервис `e2e`; API мокается, требуется запущенный `frontend`) |
| `make shell` | Оболочка внутри контейнера `app` |
| `make yii bank:credentials:generate-key` | Сгенерировать мастер-ключ шифрования учётных данных банков (вставить в `BANK_CREDENTIALS_MASTER_KEY`) |
| `make yii bank:connections:list` | Список банковских подключений |
| `make yii bank:statement:sync <connectionId> <from> <to>` | Синхронизация выписки подключения за период |
| `make yii bank:correspondent:sync <connectionId>` | Синхронизация контрагентов подключения |
| `make yii notification:process [--limit=100]` | Доставить накопившиеся уведомления (статус `pending`) по каналам |
| `make yii notification:scan [--as-of=YYYY-MM-DD] [--contract-days=30] [--skip-balances]` | Породить события «договор скоро истекает» и «остаток кошелька ниже порога» (запускать по cron ежедневно) |
| `make yii queue:listen [--limit=50] [--type=<типы через запятую>] [--sleep=5] [--watch]` | Обработать задачи фоновой очереди (см. [Job Queue](API.md#22-job-queue--фоновая-очередь-задач)) |
| `make yii queue:run <id>` | Выполнить конкретную задачу очереди |
| `make yii queue:purge [--older-than=30]` | Удалить завершённые задачи очереди старше N дней |
| `make yii asset:depreciate [--as-of=YYYY-MM-DD]` | Начислить амортизацию по всем активным ОС, идемпотентно (запускать по cron ежемесячно, см. [FixedAsset](API.md#24-fixedasset--основные-средства-и-амортизация)) |
| `make yii asset:clear` | Удалить все карточки ОС и проводки амортизации (техническая очистка тестовой БД) |
| `make yii payroll:clear` | Удалить все начисления ФОТ и карточки сотрудников (техническая очистка тестовой БД, см. [Payroll](API.md#25-payroll--сотрудники-и-фот)) |
| `make yii inventory:clear` | Удалить все складские движения, товары и склады (техническая очистка тестовой БД, см. [Inventory](API.md#26-inventory--товары-склады-и-движения)) |
| `make yii recurring:run [--as-of=YYYY-MM-DD]` | Создать операции по правилам повторения, накопившиеся к дате (идемпотентно; запускать по cron) |
| `make yii recurring:list` | Список правил повторения с ближайшим запуском |
| `make yii counterparty:clear` | Удалить всех контрагентов (техническая очистка тестовой БД; после неё — `make yii db:seed`) |
| `make yii idempotency:purge` | Удалить истёкшие ключи идемпотентности (см. [Idempotency](API.md#23-idempotency--защита-от-повторных-запросов)) |

Воркер очереди в продакшене запускается постоянно (systemd/supervisor):

```
make yii queue:listen --watch --sleep 5
```

Очередь хранится в собственной таблице `jobs` (модуль `src/Module/Job`, без внешних
зависимостей): типы задач — `bank:statement:sync`, `recurring:run`,
`notification:process`, `pdf:generate`, `currency:import-cbr`,
`invoice:overdue-detection`. Синхронизация выписки может быть поставлена в очередь
через API: `POST /bank/statements/sync` с `"async": true`.

Повторные POST-запросы защищены заголовком `Idempotency-Key` (модуль
`src/Module/Idempotency`): повтор с тем же ключом и телом возвращает сохранённый
ответ с `Idempotency-Replayed: true` и не выполняет операцию второй раз; тот же
ключ с другим телом — `409`. Ключ живёт 24 часа, очистка — `idempotency:purge`.

## Структура проекта

```
src/                        # бэкенд (PHP)
├── Module/
│   ├── Auth/               # Аутентификация, Users (профиль, токены, управление учётками)
│   ├── Wallet/             # Кошельки
│   ├── Transaction/        # Транзакции
│   ├── Category/           # Категории
│   ├── Budget/             # Бюджеты
│   ├── Report/             # Отчёты
│   ├── Export/             # Экспорт для 1С
│   ├── Counterparty/       # Справочник контрагентов (банковские + ручные карточки)
│   ├── Contract/           # Договоры (статусы, сроки, привязка к контрагенту)
│   ├── Invoice/            # Счета на оплату (выписка/оплата, задолженность)
│   ├── PaymentSchedule/    # Платёжный календарь и плановые платежи
│   ├── Recurring/          # Повторяющиеся операции по расписанию
│   ├── Currency/           # Курсы валют (ЦБ РФ, ручные, конвертация)
│   ├── Settings/           # Настройки (НДС, валюта, формат экспорта)
│   ├── Bank/               # Банковские подключения, шифрование, синхронизация выписок
│   ├── Vat/                # Расчёт НДС, счета-фактуры, книга покупок/продаж
│   ├── Attachment/         # Вложения к операциям, счетам, договорам, контрагентам
│   ├── Pdf/                # Генерация печатных форм (Dompdf)
│   ├── Job/                # Фоновая очередь задач (таблица jobs, воркер queue:listen)
│   ├── Categorization/     # Правила автокатегоризации: многоусловный подбор, dry-run/apply
│   ├── Idempotency/        # Идемпотентность POST-запросов (заголовок Idempotency-Key)
│   ├── Notification/       # Уведомления и правила подписки на события
│   ├── FixedAsset/         # Основные средства и амортизация (linear/reducing balance)
│   ├── Payroll/            # Сотрудники и ФОТ: начисления, НДФЛ, взносы, выплата
│   ├── Inventory/          # Товары, склады, движения, остатки и оценка запасов
│   ├── Tax/                # Налоговые режимы, расчёт налога, календарь сроков
│   ├── Approval/           # Правила порогового согласования и заявки
│   ├── OneC/               # Двусторонний обмен с 1С (CommerceML 3.1)
│   ├── DocumentTemplate/   # Office-шаблоны печатных форм (DOCX/XLSX с плейсхолдерами)
│   ├── Project/            # Проекты: карточки, команда, план-факт, привязка к документам
│   ├── PaymentRequest/     # Заявки на оплату: бюджетный светофор, маршруты согласования
│   ├── LegalEntity/        # Группа компаний: юрлица, доступ, консолидированный отчёт
│   ├── Import/             # Импорт операций из CSV/XLSX/банковских выписок (мастер: preview → commit)
│   ├── Assistant/          # Ассистент-навигатор: разбор вопроса → отчёты (без LLM)
│   ├── Health/             # Healthcheck (/health, /ready)
│   └── Rbac/               # Роли и права
├── Api/                    # Общие презентеры, фабрика ответов
├── Console/                # Консольные команды
└── Shared/                 # Общие контракты, Value Objects (Money)

resources/templates/pdf/        # HTML-шаблоны печатных форм (счёт, акт, счёт-фактура, договор)

frontend/                   # фронтенд (Next.js, в том же git-репозитории)
└── src/
    ├── app/                # entry Next.js: layout, page, globals
    ├── finik/
    │   ├── app/            # провайдеры, hash-роутер, AsideHeader-шелл, гварды
    │   ├── pages/          # по каталогу на раздел: login, dashboard, wallets, categories,
    │   │                   # transactions, budgets, contracts, invoices, counterparties, reports,
    │   │                   # export, settings, rbac, users, profile, notifications,
    │   │                   # payment-calendar, recurring, fixed-assets, payroll (employees+ФОТ),
    │   │                   # inventory (products/warehouses/stock), projects, payment-requests,
    │   │                   # approval-routes, audit,
    │   │                   # errors (403/404)
    │   ├── features/       # по каталогу на модуль: auth, wallets, transactions, categories,
    │   │                   # budgets, contracts, invoices, counterparties, reports, export,
    │   │                   # settings, rbac, users, notifications, recurring, payment-calendar,
    │   │                   # currency, bank, attachments, pdf, fixed-asset, payroll, inventory,
    │   │                   # audit, document-template, projects, payment-requests, approval-routes,
    │   │                   # customer-analytics
    │   ├── entities/       # доменные типы: Wallet, Category, Transaction, Budget, User, …
    │   └── shared/         # api-клиент, Деньги/Даты, RBAC, UI-композиция
    └── styles/             # бренд-токены (Gravity UI)
```

## Документация

- **Описание API для фронтенд-разработчиков:** см. [API.md](API.md).
- **OpenAPI/Swagger UI:** `http://localhost/swagger` (проксируется с порта 80; также доступен напрямую на `http://localhost:8080/swagger`).
- **JSON-спецификация OpenAPI:** `http://localhost/swagger/json-url`.
- **Postman-коллекции:** каталог `postman/` (коллекция + локальное окружение), описание — [postman/README.md](postman/README.md).
- **Инструкции для агентов/разработчиков:** см. [AGENTS.md](AGENTS.md).
- **План работ и статус этапов:** [TZ.md](TZ.md); журнал фронтенд-задач — [frontend/worklog.md](frontend/worklog.md).
- **Отчёт о предрелизном прогоне:** [RELEASE-CHECK.md](RELEASE-CHECK.md) (снимок на 2026-09-21).

## Тестирование

```bash
# Функциональные тесты API
make test -- Api

# Статический анализ
make psalm

# Фронтенд: линтер и проверка типов
cd frontend && bun run lint && bunx tsc --noEmit
```

### Фронтенд: Vitest и Playwright

```bash
cd frontend
bun run test            # юнит-тесты Vitest + Testing Library
bun run test:coverage   # покрытие юнит-тестов (html → coverage/, текст → stdout)
bun run test:e2e        # E2E-тесты Playwright (мок API; нужен запущенный фронт на E2E_BASE_URL)
bunx playwright test    # то же через локальный бинарь Playwright
```

- **Юнит-тесты** (`src/**/*.test.ts(x)`): jsdom-окружение через `vitest.config.mts`
  (обязательные флаги: `css: { postcss: {} }` — проектный Tailwind-l4 PostCSS
  ломается в Vite; `test.server.deps.inline: [/@gravity-ui/]` — иначе «Unknown file
  extension ".css"»). Рендер: обёртка `src/test/render.tsx`
  (ThemeProvider + QueryClientProvider с выключенными ретраями), полифиллы
  `src/test/setup.ts` (matchMedia, ResizeObserver, scrollIntoView, pointer-методы).
  В контейнере: `make test-frontend` (алиас `make frontend-test`) — сервис
  `frontend-test` на образе `node:22-slim` (общий volume `frontend_node_modules`);
  отдельный node-образ потому, что jsdom под Bun в контейнере падает
  («addEventListener ... not a valid instance of EventTarget»), а Node — штатная
  среда vitest. На хосте — `cd frontend && bun run test`.
- **E2E-тесты** (`e2e/*.spec.ts`, модуль `Playwright`@1.62): браузерный прогон
  против **живого фронта**, весь `/finik-api/*` перехватывается и мокается
  (`e2e/support/api-mock.ts`) — бэкенд не нужен. Мок ролезависимый (admin /
  manager / accountant): недоступные разделы отдают 403, `/auth/me` — роли,
  списки — page-конверт `{items,total,...}`, отчёты — объектные формы.
  Хелперы (`e2e/support/ui.ts`): логин, выбор в Gravity `Select`, ассерты.
  11 тестов: логин/403, RBAC (админ-роли/403/скрытые пункты), форма операции,
  перевод с автоподстановкой курса, таблицы, навигация.
- Локальный прогон на хосте — указать `E2E_BASE_URL` перед командой:
  `E2E_BASE_URL=http://127.0.0.1:3112 bun run test:e2e` (порт произвольный, главное —
  чтобы фронт был собран с актуальным кодом). В docker: `make test-e2e` — сервис
  `e2e` на образе `mcr.microsoft.com/playwright:v1.62.0-noble` (`ipc: host`,
  `shm_size: 1gb`, общий volume `frontend_node_modules`), ждёт готовности
  `http://frontend:3000` и гоняет `npx playwright test`.

### Покрытие кода

```bash
make coverage                    # Unit-сьют → tests/_output/coverage/index.html
make coverage -- Unit --filter Vat   # то же с фильтром (аргументы как у make test)
```

- Покрытие измеряет **Xdebug** (в dev-образе; сборка из исходников на GitHub —
  PECL-зеркало `pecl.php.net` из этой среды недоступно). В образе
  `xdebug.mode=off`, режим `coverage` включается только на время прогона через
  `XDEBUG_MODE=coverage` в цели Makefile — **обычные прогоны не замедляются**.
- По умолчанию гоняется Unit-сьют (~2 мин, in-process): HTML-отчёт —
  `tests/_output/coverage/index.html`, текстовая сводка — `tests/_output/coverage.txt`
  (каталог `_output` не коммитится).
- Baseline (06.10.2026, Unit-сьют): **6.69% строк** (1311/19594), 5.64% классов,
  9.66% методов.
- **Ограничение:** HTTP-покрытие Api-сьюта не настроено — c3 (Codeception
  coverage через HTTP) не работает: сервер под тестом живёт отдельным процессом
  (`composer serve`), отчёт `c3tmp/codecoverage.serialized` не создаётся.
  Api-сьют гоняется без покрытия.

## Российская специфика

- Валюта по умолчанию — **RUB**.
- Ставка НДС задаётся в настройках (по умолчанию 22%). В операциях ставка указывается
  явно (`vatRate`), НДС рассчитывается сервером; отдельно ведутся счета-фактуры и книга
  покупок/продаж (`/vat-invoices`, `GET /reports/vat`).
- Экспорт данных ориентирован на загрузку в **1С**.
- Отчёты являются **управленческими** и не заменяют формы РСБУ.
- Интерфейс локализован на русский (`ru-RU`); даты — `dd.MM.yyyy`.

## Лицензия

Проект распространяется под лицензией **GNU Affero General Public License v3.0 (AGPL-3.0)**.

Полный текст лицензии: [LICENSE](LICENSE)