# Contributing to Finik

Спасибо за интерес к проекту! Мы приветствуем любой вклад — от сообщений об ошибках до pull request'ов с новой функциональностью.

## Содержание

- [Кодекс поведения](#кодекс-поведения)
- [Как я могу помочь?](#как-я-могу-помочь)
- [Настройка окружения](#настройка-окружения)
- [Процесс разработки](#процесс-разработки)
- [Миграции и схема БД](#миграции-и-схема-бд)
- [Стандарты кода](#стандарты-кода)
- [Тестирование](#тестирование)
- [CI](#ci)
- [Процесс pull request](#процесс-pull-request)
- [Лицензирование вклада](#лицензирование-вклада)
- [Безопасность](#безопасность)
- [Связь](#связь)

## Кодекс поведения

Участвуя в проекте, вы соглашаетесь соблюдать [Кодекс поведения](CODE_OF_CONDUCT.md). Пожалуйста, будьте уважительны к другим участникам.

## Как я могу помочь?

### Сообщение об ошибках

Перед созданием issue проверьте, не была ли ошибка уже описана. При создании issue укажите:

- **Версию Finik** (или commit hash).
- **Версии** PHP, Docker, PostgreSQL и Bun (если проблема во фронтенде).
- **Шаги воспроизведения**.
- **Ожидаемое поведение**.
- **Фактическое поведение**.
- **Логи** (если есть).

### Предложение новой функциональности

Создайте issue с меткой `enhancement`. Опишите:

- **Проблему**, которую решает функция.
- **Предлагаемое решение**.
- **Альтернативы**, которые вы рассматривали.

### Участие в разработке

- Исправление ошибок.
- Написание тестов.
- Улучшение документации.
- Рефакторинг кода.

## Настройка окружения

### Требования

- Docker и Docker Compose.
- PHP 8.4+ (для локальной разработки без Docker).
- Composer 2.x (в Docker-образе уже установлен).
- Bun 1 (для локального запуска и проверок фронтенда).

### Форк и клонирование

1. Форкните репозиторий на GitHub.
2. Клонируйте свой форк:
   ```bash
   git clone https://github.com/your-username/finik.git
   cd finik
   ```
3. Добавьте upstream-репозиторий:
   ```bash
   git remote add upstream https://github.com/zloizaya/finik.git
   ```

### Запуск через Docker

```bash
cp .env.example .env
make up
```

После запуска доступны:

- SPA: **http://localhost** (порт 80);
- API: **http://localhost:8080**;
- Swagger/OpenAPI: **http://localhost/swagger**;
- PostgreSQL: `localhost:5432` (логин/пароль из `.env`).

Контейнер `app` (FrankenPHP) поднимает бэкенд, `frontend` (Bun) собирает production-сборку Next.js и запускает standalone-сервер. Запросы `/finik-api/*`, `/swagger` и `/assets/*` проксируются с порта 80 на бэкенд (см. `frontend/next.config.ts`).

### Первичная настройка бэкенда

```bash
# Применить миграции (схема БД и таблицы RBAC/Auth).
# Важно: Make съедает --no-interaction, поэтому флаг передаётся через CLI_ARGS.
make yii CLI_ARGS="migrate:up --no-interaction"

# Демо-данные (идемпотентно): категории, контрагенты, договоры, счета
make yii db:seed

# Демо-пользователи: admin@finik.local / manager@finik.local / accountant@finik.local
make yii user:seed

# Сгенерировать права RBAC из маршрутов (обязательно после добавления маршрутов)
make yii admin:sync

# Опционально: курсы валют за последние 6 месяцев с ЦБ
make yii currency:seed
```

Откройте **http://localhost** и войдите под демо-пользователем, например `admin@finik.local` / `secret123`.

> **Демо-доступы** (`admin@finik.local`/`secret123`, `manager@finik.local`/`mng123`, `accountant@finik.local`/`acc123`) предназначены только для локальной разработки. В production команды `db:seed` и `user:seed` отключены; пользователей создавайте через `make yii user:create <email> <password> [role]`.

### Локальный запуск фронтенда (без Docker)

```bash
cd frontend
bun install
bun run dev          # http://localhost:3000 (требуется бэкенд на :8080)
```

В Docker фронтенд запускается как production-сборка Next.js; для локальной разработки используйте `bun run dev`.

### Полезные команды

```bash
make help                 # список целей Makefile
make up / make down / make stop
make clear                # остановить и удалить контейнеры и volume'ы
make shell                # shell в контейнере app
make yii <command>        # выполнить Yii-консольную команду
make composer <args>      # выполнить Composer в контейнере
make build                # пересобрать images после изменения docker/Dockerfile или docker/Caddyfile
```

Подробности по эксплуатации, переменным окружения и production-сборке — в [README.md](README.md) и [docs/ops.md](docs/ops.md).

## Процесс разработки

### Ветвление

Мы работаем по упрощённой модели с обязательным PR-процессом:

- `main` — стабильная ветка. Изменения попадают сюда **только** через ручной pull request `dev -> main` и его merge. Прямой push в `main` запрещён.
- `dev` — ветка для разработки. Сюда сливаются PR из feature/fix-веток.
- `feature/название` — новая функциональность.
- `fix/название` — исправление ошибок.
- `docs/название` — изменения документации.

Для каждой задачи создавайте отдельную ветку от актуальной `dev`:

```bash
git checkout dev
git pull origin dev
git checkout -b feature/my-new-feature
```

PR из ветки задачи открывается в `dev`. После успешных проверок и ревью ветка вливается в `dev`. PR `dev -> main` создаётся и вливается только вручную мейнтейнером. Публикация production-образов и запуск соответствующего pipeline допускаются только после ручного merge в `main`.

### Коммиты

Мы следуем [Conventional Commits](https://www.conventionalcommits.org/):

```
<тип>(<область>): <описание>

[необязательное тело]

[необязательные сноски]
```

**Типы:**

- `feat` — новая функциональность.
- `fix` — исправление ошибки.
- `docs` — изменения в документации.
- `style` — форматирование.
- `refactor` — рефакторинг кода.
- `test` — добавление или изменение тестов.
- `chore` — обновление зависимостей, конфигураций и т.д.

**Примеры:**

```
feat(wallet): add balance calculation from transactions
fix(transaction): prevent negative amounts for income
docs(readme): update installation instructions
```

### Синхронизация с dev

Периодически синхронизируйте свою ветку с `dev`:

```bash
git checkout dev
git pull origin dev
git checkout feature/my-new-feature
git rebase dev
```

## Миграции и схема БД

Схема БД управляется **только миграциями** (`cycle/migrations`); автоматическая синхронизация схемы (SyncTables) отключена. Миграции модулей лежат в `src/Module/<Module>/Migration/` и `modules/backend/<Module>/migrations/`; корневая `migrations/` используется как staging для `migrate:generate`.

После изменения сущности или добавления миграции:

```bash
# 1. Сгенерировать миграцию (корневая migrations/), затем перенести в каталог модуля,
#    поправить namespace/имя класса и проверить шум генератора (CURRENT_TIMESTAMP, varchar→255).
make yii migrate:generate

# 2. Явно добавить onDelete/onUpdate => 'CASCADE' для FK — генератор их не добавляет.

# 3. Применить миграцию
make yii CLI_ARGS="migrate:up --no-interaction"

# 4. Проверить соответствие сущностей и схемы
make yii cycle:schema
```

- Уникальность при `addColumn` генератор может не превратить в индекс — добавляйте `addIndex(..., unique: true)` явно.
- После изменения `config/configuration.php` или добавления каталога `Migration` выполните `make yii config:rebuild`. Если `config:rebuild` затронул несвязанные файлы (например, алиасы), откатите лишние изменения.
- Проверка готовности приложения — `/ready` (сравнивает применённые и доступные миграции).
- Не редактируйте уже применённые миграции в shared-ветках; для исправления создавайте новую.

Подробнее см. [docs/architecture.md](docs/architecture.md), [docs/conventions.md](docs/conventions.md) и [docs/gotchas.md](docs/gotchas.md).

## Стандарты кода

### Общие принципы backend

- **PHP 8.4+**, строгая типизация (`declare(strict_types=1)`).
- **Yii3** (`yiisoft/app-api`), **Cycle ORM**, **PostgreSQL 16**, **FrankenPHP** (worker mode).
- **DDD**: модули независимы и взаимодействуют через интерфейсы; домен не зависит от инфраструктуры.
- **Raw-SQL запрещён.** Только Cycle ORM. Исключение — агрегаты отчётов через Cycle DBAL `$database->query()` с `:named`-плейсхолдерами.
- **Работа с БД — только в репозиториях.** Контракты — в `Domain/Repository`, реализации — в `Infrastructure/Repository` (наследуют `AbstractCycleRepository`).
- **Деньги — только целые копейки (`int`), без `float`.** Округление — через `src/Shared/Domain/Money/Rounding.php`. Знаки: `transactions.amount` income > 0, expense > 0, transfer out < 0 / in > 0 (проверяется CHECK-ограничениями).
- **Сущности не `final`** (Cycle ORM создаёт proxy-классы). `id = 0` не допускается — используйте `null`.
- **Enum-колонки — только string + backed enum** (`Enum::from()->value`), никогда `#[Column(type: 'enum')]`.
- **Стабильная сортировка:** списки возвращайте с явным `ORDER BY` (`findAll([], ['id' => 'ASC'])`), иначе PostgreSQL может менять порядок после обновлений.
- **Маршруты должны быть именованными** (`RoutesAreNamedTest`); литеральные маршруты регистрируются раньше `{id}`-маршрутов. После добавления маршрутов выполняйте `make yii admin:sync`.
- **Аутентификация:** Bearer-токен или httpOnly-cookie `finik_auth_token` (Bearer имеет приоритет); CSRF-middleware выполняется до аутентификации. Для повторяющихся POST-операций используйте `Idempotency-Key`.
- **FrankenPHP worker** сохраняет DI между запросами: любые request-scoped кэши должны быть локальными переменными метода, а не свойствами сервиса.

### Структура модуля

Модули находятся в `src/Module/<Name>/`:

```
src/Module/Wallet/
├── Api/                 # Controller, Presenter, Middleware
├── Application/         # Сервисы приложения, Listener'ы
├── Domain/
│   ├── Entity/          # Сущности Cycle ORM
│   ├── Enum/            # Backed enum'ы
│   ├── Exception/       # Доменные исключения
│   ├── Repository/      # Интерфейсы репозиториев
│   ├── Service/         # Доменные сервисы
│   └── ValueObject/     # Value Objects
├── Infrastructure/      # Реализации репозиториев (Cycle ORM), провайдеры, парсеры
├── Migration/           # Миграции модуля
└── Console/             # Консольные команды
```

Часть модулей поставляется build-time пакетами в `modules/backend/<Module>/{src,migrations,config}` (например, UIS, CRM, Imbox, Bizon365, Salebot); состав подключаемых модулей описан в `config/common/modules.php` и управляется `bin/finik-modules`. Общие классы — в `src/Shared/` и `src/Api/Shared/`.

### Примеры

Деньги представлены VO в копейках (`src/Shared/Domain/Money/Money.php`):

```php
final readonly class Money
{
    public function __construct(
        private int $kopecks,
        private ?string $currency = null,
    ) {}

    public static function fromKopecks(int $kopecks, ?string $currency = null): self
    {
        return new self($kopecks, $currency);
    }

    public function toKopecks(): int
    {
        return $this->kopecks;
    }
}
```

Интерфейс репозитория находится в домене, реализация — в инфраструктуре:

```php
// src/Module/Wallet/Domain/Repository/WalletRepositoryInterface.php
namespace App\Module\Wallet\Domain\Repository;

interface WalletRepositoryInterface
{
    public function findById(int $id): ?Wallet;

    /** @return list<Wallet> */
    public function findAll(bool $includeDeleted = false): array;

    public function save(Wallet $wallet): void;
    public function delete(Wallet $wallet): void;
}

// src/Module/Wallet/Infrastructure/Repository/CycleWalletRepository.php
namespace App\Module\Wallet\Infrastructure\Repository;

class CycleWalletRepository extends AbstractCycleRepository implements WalletRepositoryInterface
{
    // ...
}
```

Контроллеры используют `#[RouteArgument] int $id`, JSON через `getParsedBody()`, валидацию через `ValidatorInterface`, явное отображение доменных исключений в HTTP-коды и `ResponseFactory`/presenters (`CollectionPresenter(new ItemPresenter())`).

### Frontend

- **Next.js 16** (App Router), **React 19**, **TypeScript** (strict), **Gravity UI** (`@gravity-ui/uikit`, navigation, charts, date-components, table), **TanStack Query 5**, **Zustand**, **React Hook Form + Zod**, **Bun**.
- Код приложения — в `frontend/src/finik/`:
  - `app/` — маршруты Next.js;
  - `pages/<name>/` — страницы;
  - `features/<name>/{api,ui,model}/` — фичи;
  - `entities/<name>.ts` — типы и мапперы `*FromApi`;
  - `shared/{api,lib,ui}/` — общие API-клиент, утилиты и UI-компоненты;
  - `frontend/packages/<name>` — Bun workspaces модулей (`@finik/feature-*`).
- HTTP-запросы к API — через общий `shared/api/http-client` и query/mutation-хуки TanStack Query; не дублируйте `fetch` в компонентах.
- CSP с nonce настраивается в `frontend/src/proxy.ts` (не в `next.config.ts`); корневой layout должен оставаться `dynamic = 'force-dynamic'`.
- UI-компоненты и таблицы — на Gravity UI; перед использованием нестандартных CSS-решений проверяйте `bun run lint` (включает `scripts/check-gravity-usage.mjs`).

### Форматирование и статический анализ

Backend (PHP CS Fixer, Psalm, PHPStan):

```bash
make cs-fix                         # PHP CS Fixer (конфиг .php-cs-fixer.php)
make psalm                          # Psalm, errorLevel=1 (psalm.xml)
make phpstan                        # PHPStan, level 6 (phpstan.neon)
make composer-dependency-analyser   # проверка зависимостей Composer
```

Frontend:

```bash
cd frontend
bun run typecheck
bun run lint                        # ESLint + Gravity guardrail
```

## Тестирование

### Backend

- **Unit-тесты** (`tests/Unit/`) — Value Objects, калькуляторы, доменные сервисы.
- **Api-тесты** (`tests/Api/`) — функциональные HTTP-тесты API (Codeception + REST-модуль):
  сьют сам поднимает `composer serve` на :8080, ходит с Bearer-токеном admin
  (хелпер `tests/Support/Helper/Auth.php`), **делит общую тестовую БД** с другими
  тестами — тесты обязаны подчищать за собой данные, создавать уникальные сущности
  и не рассчитывать на id сидов.
- **Console-тесты** (`tests/Console/`) — консольные команды.
- **Functional-тесты** (`tests/Functional/`) — базовая функциональность приложения.

`make test` каждый раз пересобирает отдельную тестовую БД `finance_test` через `tests/prepare-db.sh` (миграции + сиды + `admin:sync` + `user:seed`).

```bash
# Весь набор (Docker, APP_ENV=test, БД finance_test готовится автоматически)
make test

# Отдельные сьюты / один файл / фильтр по цесту
make test -- Unit
make test -- Api
make test -- Api --filter TaxCest
make test -- Api FixedAssetCest

# Несколько цестов: пайп экранируется, иначе Makefile передаст его в шелл контейнера
make test -- Api "--filter" 'UsersCest\|AuthCest'

# Только прогон codecept без подготовки БД
make codecept -- run Unit
```

> **Важно:** перед запуском backend API-тестов остановите dev-контейнеры `app` и `frontend`: `docker compose stop app frontend`. Тесты поднимают собственный сервер на :8080; иначе возможны ложные `cURL error 28/7`.
>
> После тестового прогона при необходимости восстановите демо-данные: `make yii db:seed`.

`composer test` (= `codecept run`) тоже работает, но требует уже поднятой БД и настроенного окружения. Подробности и правила изоляции тестов — в [docs/testing.md](docs/testing.md).

### Покрытие

```bash
make coverage                           # Unit-сьют с Xdebug → tests/_output/coverage/ и coverage.txt
make coverage -- Unit --filter Vat      # отдельный фильтр
```

HTTP/Api-покрытие в проекте не настроено; для API-тестов ориентируйтесь на полноту сценариев, а не на процент покрытия.

### Frontend

```bash
# Vitest + Testing Library в контейнере (Node, не Bun — jsdom под Bun в контейнере падает)
make test-frontend

# Отдельный файл/фильтр
make test-frontend -- src/finik/pages/payroll/payroll-page.test.tsx

# На хосте
cd frontend
bun run test
```

E2E-тесты Playwright (`frontend/e2e/*.spec.ts`) мокируют `/finik-api/*` роль-зависимо через `e2e/support/api-mock.ts`, поэтому backend для них не обязателен, но должен быть запущен frontend-сервис:

```bash
make test-e2e
```

## CI

GitHub Actions workflow `modules-ci` (`.github/workflows/modules-ci.yml`) запускается только из `main`: на push в `main` (после ручного merge `dev -> main`) и вручную через `workflow_dispatch` из `main`. В `dev`, ветках задач и pull request workflow не запускаются — проверки перед PR выполняются локально. Он проверяет:

- **backend:** `composer validate --strict`, `composer install`, `php bin/finik-modules check`, `composer yii-config-rebuild`, `php -l` по исходникам, `composer-dependency-analyser`, PHPStan (level 6), наборы модулей `core`/`core+uis`/`core+all`;
- **frontend:** `bun install --frozen-lockfile`, `bun run typecheck`, `bun run lint`, `bun run test` (Vitest), production-сборку `bun run build`.

Обратите внимание: CI не запускает PHP-Codeception (Unit/Api), Psalm, PHP-CS-Fixer и Playwright E2E — их нужно прогонять локально перед PR. Workflow `publish-images` также запускается только для `main`: на push в `main` после ручного merge `dev -> main` либо вручную из `main`, и собирает/публикует production-образы в GHCR.

## Процесс pull request

### Перед созданием PR

1. Убедитесь, что ваша ветка синхронизирована с актуальной `dev`.
2. Запустите релевантные тесты:
   - backend: `make codecept -- run Unit` и `make test -- Api <Cest> --filter <name>` (после `docker compose stop app frontend`);
   - frontend: `make test-frontend` (и `make test-e2e` при изменениях UI/навигации).
3. Запустите статический анализ и форматирование: `make psalm`, `make phpstan`, `make cs-fix`, а для фронтенда — `bun run typecheck` и `bun run lint`.
4. Если менялись маршруты — выполните `make yii admin:sync`.
5. Если менялись сущности/схема — примените миграцию и проверьте `make yii cycle:schema`.
6. Обновите документацию (`API.md`, `CHANGELOG.md`, `docs/*.md`), если изменилось поведение или API.

### Создание PR

1. Откройте PR из ветки задачи в `dev` (не в `main`).
2. Укажите связанные issue: `Closes #123`.
3. Опишите изменения и результаты локальных проверок.
4. Добавьте скриншоты (если применимо).

### Ревью и слияние

- PR должен пройти ревью мейнтейнера; все замечания должны быть разрешены.
- Для PR в `dev` и ручного PR `dev -> main` проверки выполняются локально (CI на PR не запускается). `modules-ci` запускается только на push в `main` после ручного merge (либо вручную из `main`).
- PR из feature/fix-веток вливаются в `dev` после локальных проверок и ревью. PR `dev -> main` создаётся и вливается **только вручную** после проверки; прямой push в `main` запрещён.

## Лицензирование вклада

Проект распространяется под лицензией **AGPL-3.0-or-later** (см. [LICENSE](LICENSE)). Файлы исходного кода содержат SPDX-заголовок `AGPL-3.0-or-later`.

Отправляя pull request, вы соглашаетесь с тем, что:

1. Ваш вклад лицензируется под **AGPL-3.0-or-later**.
2. Вы являетесь автором вклада или имеете право его предоставить.
3. Ваш вклад не нарушает права третьих лиц.

### Подпись коммитов

Мы рекомендуем (но не требуем) подписывать коммиты с помощью GPG:

```bash
git commit -S -m "feat(wallet): add balance calculation from transactions"
```

Отдельного CLA или обязательного DCO-трайлера проект сейчас не требует.

## Безопасность

Не сообщайте об уязвимостях в открытых issues и discussions. Используйте приватный канал GitHub Security Advisories: [github.com/zloizaya/finik/security/advisories/new](https://github.com/zloizaya/finik/security/advisories/new). Подробнее — в [SECURITY.md](SECURITY.md).

## Связь

- **GitHub Issues:** [github.com/zloizaya/finik/issues](https://github.com/zloizaya/finik/issues) — для сообщений об ошибках и предложений.
- **GitHub Discussions:** [github.com/zloizaya/finik/discussions](https://github.com/zloizaya/finik/discussions) — для общих вопросов.

## Спасибо!

Ваш вклад делает Finik лучше. Спасибо за участие!
