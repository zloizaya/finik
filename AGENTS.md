# AGENTS.md — Finik (управленческий финансовый учёт)

## Что это
Backend (REST API) + frontend (SPA) для управленческого учёта малого бизнеса
(одна компания, ООО). **НЕ бухгалтерский учёт (РСБУ)** — бухгалтерия ведётся
в 1С, система лишь поставляет данные для экспорта в 1С.

## Репозиторий
Один git-репозиторий на весь проект: бэкенд (`src/`), фронтенд (`frontend/`),
документация (`README.md`, `API.md`, `AGENTS.md`, `CHANGELOG.md`, `TZ.md`,
`docs/`), Postman-коллекции (`postman/`).

## Стек
| Слой | Технология |
|---|---|
| Язык | PHP 8.4+, `declare(strict_types=1)` |
| Фреймворк | Yii3 (`yiisoft/app-api`) |
| ORM | Cycle ORM (`yiisoft/yii-cycle`, `cycle/annotated`, `cycle/schema-builder`) |
| БД | PostgreSQL 16 |
| Запуск | FrankenPHP (worker mode), Docker Compose |
| Миграции | `cycle/migrations` |
| Тесты | Codeception (functional API + Unit) |
| Стат. анализ | Psalm L1, PHPStan L6 |
| Документация | OpenAPI/Swagger, API.md |
| Frontend | Next.js 16, React 19, Gravity UI, TanStack Query 5, Zustand, Bun |
| Frontend-тесты | Vitest + Playwright |

## Жёсткие правила
- **Raw SQL запрещён.** Вся работа с БД — через Cycle ORM. Исключение —
  агрегаты отчётов через Cycle DBAL QueryBuilder (`$database->query()` с
  `:named`-плейсхолдерами), см. `docs/architecture.md`.
- **DDD:** модули независимы, взаимодействуют только через контракты
  (интерфейсы); домен не зависит от инфраструктуры.
- **Деньги — целые копейки.** `float` в денежной арифметике запрещён,
  округления — через `src/Shared/Domain/Money/Rounding.php`.
- **Знаки `transactions.amount`:** income > 0, expense > 0 (положительный),
  transfer — исходящая нога отрицательная, входящая положительная.
  Конвенция закреплена CHECK-констрейнтами (см. `docs/conventions.md`).
- **Все списки — в стабильном порядке.** `findAll([], ['id' => 'ASC'])` —
  без `ORDER BY` Postgres меняет порядок после `UPDATE`.
- **Все роуты именованы** (см. `RoutesAreNamedTest`) — иначе 500.
- **Аутентификация API** — Bearer-токен ИЛИ httpOnly-cookie
  (`finik_auth_token`); Bearer приоритетнее.
- **Идемпотентность POST** — через `Idempotency-Key`, middleware навешан
  точечно на маршруты, где операция не должна дублироваться.
- **После добавления роутов** — прогнать `admin:sync`.

## Запуск
```bash
make up / make down / make clear         # контейнеры (clear = down --volumes)
make yii <command>                       # консоль внутри app
make build                                # после правки docker/Dockerfile|Caddyfile
make test -- Api <Cest>                  # ПЕРЕД: docker compose stop app frontend
make codecept -- run Unit
make coverage                             # Xdebug-покрытие Unit-сьюта
make test-frontend / make test-e2e       # Vitest / Playwright
```
- `make test` каждый раз пересобирает тестовую БД (`tests/prepare-db.sh`:
  миграции + сиды + `admin:sync` + `user:seed`) на `finance_test`.
- Несколько фильтров через shell-пайп съедаются — использовать
  `make test -- Api "--filter" 'A\|B'` (кавычки обязательны).

## Конфигурация и миграции
- Зависимости/контракты: DI-биндинги — `config/common/di/modules.php`;
  роуты — `config/common/routes.php`; подписки на события —
  `config/common/events/*.php`; порядок middleware — `config/common/di/router.php`.
- Схема БД управляется **только миграциями** (авто-sync таблиц отключён).
  Порядок: правка entity → `make yii migrate:generate` →
  `make yii migrate:up --no-interaction`; проверка — `make yii cycle:schema`.
- После правки `config/configuration.php` — `make yii config:rebuild`.
- `migrate:generate` дописывает шум (`CURRENT_TIMESTAMP`, `varchar→255`) —
  не применять вслепую; FK-`onDelete`/`onUpdate` не поддерживаются, нужны
  `delete`/`update => 'CASCADE'` (см. `docs/gotchas.md`).

## Локальная разработка
- Backend: `http://localhost:8080`, frontend: `http://localhost`,
  Swagger: `http://localhost/swagger`.
- Демо-доступы (`user:seed`): `admin@finik.local/secret123`,
  `manager@finik.local/mng123`, `accountant@finik.local/acc123`.
- После тестовых прогонов восстанавливать сиды: `make yii db:seed`.

## Где что лежит
- `docs/architecture.md` — DDD, модули, контракты, слои, интеграции.
- `docs/conventions.md` — деньги, знаки, даты, статусы, сортировка.
- `docs/gotchas.md` — сводная таблица граблей (читать при отладке).
- `docs/testing.md` — тесты, окружение, изоляция БД.
- `docs/frontend.md` — React/Next/Gravity UI паттерны и грабли.
- `docs/ops.md` — миграции, консоль, Docker, деплой, безопасность.
- `docs/*.md` — feature-специфика: `bots.md`, `crm-integration.md`,
  `owner-dashboard.md`.
- `API.md` — контракт API; `README.md` — установка; `CHANGELOG.md` —
  история; `TZ.md` — исходное ТЗ и зафиксированные отклонения;
  `REPORT.md` — отчёт аудита безопасности.

## Синхронизация документации
При изменении поведения — обновлять `API.md`, `CHANGELOG.md`, при
необходимости `README.md` и соответствующий `docs/*.md`. Postman-коллекция
должна соответствовать фактическому контракту.