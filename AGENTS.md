# AGENTS.md

## Purpose
Backend (REST API, Yii3 + Cycle ORM) + frontend (Next.js 16 + React 19 + Gravity UI) for management accounting (one company). Not double-entry Russian accounting (РСБУ); exports to 1С.

## Repo boundaries
- `src/` backend (PHP 8.4+, `declare(strict_types=1)`), `frontend/` SPA, `config/`, `tests/`, `migrations/`, `docs/`, `postman/`
- DDD modules independent via interfaces; domain has no infrastructure deps. See `docs/architecture.md`, `docs/conventions.md`, `docs/gotchas.md`, `docs/testing.md`, `docs/frontend.md`, `docs/ops.md`.

## Stack
- PHP 8.4+, Yii3 (`yiisoft/app-api`), Cycle ORM (`yiisoft/yii-cycle`, `cycle/annotated`, `cycle/schema-builder`), PostgreSQL 16, FrankenPHP worker mode, Docker Compose
- Migrations: `cycle/migrations` (schema only via migrations; auto-sync disabled). Tests: Codeception (API functional + Unit). Static: Psalm L1, PHPStan L6 (level 6). API docs: OpenAPI/Swagger (`/swagger`).
- Frontend: Next.js 16 (App Router), React 19, Gravity UI, TanStack Query 5, Zustand, RHF+Zod, Bun. Tests: Vitest + Playwright.

## Hard rules (do not miss)
- **Raw SQL forbidden.** Use Cycle ORM. Exception: report aggregates via Cycle DBAL `$database->query()` with `:named` placeholders (see `docs/architecture.md`).
- **Money = integer kopecks.** No `float`. Rounding via `src/Shared/Domain/Money/Rounding.php`. Signs: `transactions.amount` income>0, expense>0, transfer out<0/in>0 (enforced by CHECK constraints). See `docs/conventions.md`.
- **Stable ordering.** All lists use `findAll([], ['id' => 'ASC'])`. Postgres reorders without explicit `ORDER BY` after updates.
- **Routes must be named.** `RoutesAreNamedTest` enforces this; unnamed routes → 500. Register literal routes BEFORE `{id}` routes. See `docs/gotchas.md`.
- **Auth:** Bearer token OR httpOnly cookie `finik_auth_token` (Bearer takes priority). CSRF middleware runs before auth.
- **Idempotency:** POST operations that must not duplicate use `Idempotency-Key` (pointed middleware). See `docs/conventions.md#idempotency`.
- **Enums:** never `#[Column(type:'enum')]` — use string column + backed enum (`Enum::from()->value`). Entities must not be `final` (proxies). `id = 0` is not allowed (use `null`).
- **After adding routes:** run `make yii admin:sync` (syncs RBAC/permissions from routes).

## Run commands (exact)
```bash
make up / make down / make stop            # dev stack
make clear                                 # down --volumes
make build                                 # after docker/Dockerfile or docker/Caddyfile changes
make yii <command>                         # run Yii console inside app
make test -- Api <Cest>                   # BEFORE: docker compose stop app frontend  (prevents curl timeouts)
make codecept -- run Unit                  # or: make test -- Unit
make coverage                              # Unit coverage (Xdebug) → tests/_output/coverage/
make test-frontend / make test-e2e        # Vitest / Playwright
```

**Backend test gotchas:**
- `make test` rebuilds test DB every run via `tests/prepare-db.sh` (migrations + seeds + `admin:sync` + `user:seed`) on `finance_test`. Shared dev DB breaks report aggregates.
- **Must stop `app` and `frontend` before running backend API tests** (`docker compose stop app frontend`) — tests start their own `composer serve` on 8080; otherwise cURL 28/7 false failures.
- Multiple filters: use quoted form `make test -- Api "--filter" 'A\|B'` (shell pipe eats unquoted `A|B`).
- After test runs restore seeds: `make yii db:seed`.
- Restore demo data baseline if needed: `make yii db:seed` (idempotent) or `db:seed-perf --clear` after perf runs.

**Frontend gotchas:**
- Vitest: container service `frontend-test` runs on `node:22-slim` (jsdom crashes under Bun in container). Run via `make test-frontend`. Host can also use `bun run test`.
- E2E: Playwright 1.62 (service `e2e`, ipc:host, shm:1gb). Mocks `/finik-api/*` role-dependently. Gravity Select redraws on hover → prefer `{force:true}` + retry. Hash navigation via `page.evaluate location.hash`. Base URL via `E2E_BASE_URL` (defaults to `http://localhost:80` in container context).
- CSP: Next 16 uses `frontend/src/proxy.ts` (not `next.config.ts`) for CSP with nonce; `dynamic='force-dynamic'` required in root layout. Gravity fonts need Google Fonts in style-src/font-src.

## Config, DI, middleware
- DI bindings: `config/common/di/modules.php`. Routes: `config/common/routes.php` (310 named routes). Event subscriptions: `config/common/events/*.php`. Middleware order: `config/common/di/router.php` → `CsrfProtectionMiddleware` → `AuthenticationMiddleware` → `AccessControlMiddleware`.
- Schema only via migrations (auto-sync disabled). Edit entity → `make yii migrate:generate` → `make yii migrate:up --no-interaction`. Verify: `make yii cycle:schema`. After editing `config/configuration.php`: `make yii config:rebuild`.
- `migrate:generate` often adds noise (`CURRENT_TIMESTAMP`, `varchar→255`) — review before applying. FK `onDelete`/`onUpdate` not supported in generator → explicitly add `delete`/`update => 'CASCADE'` in migration (see `docs/gotchas.md`).
- **FrankenPHP worker:** retains DI between requests. Any request-scoped cached values (e.g. rate cache) must be stored as **local variables** inside the method, not as service properties. See `docs/ops.md`.

## Code patterns to follow
- Repositories: contracts in `Domain/Repository`, impl in `Infrastructure/Repository` (extends `AbstractCycleRepository`). `fetchAll/findAll` return iterable → `iterator_to_array(..., false)` with `@var list<T>`.
- Controllers: use `#[RouteArgument] int $id`; JSON via `getParsedBody()`; validation via ValidatorInterface; map Domain exceptions explicitly to HTTP codes; use `src/Api/Shared/ResponseFactory` + presenters (`CollectionPresenter(new ItemPresenter())`).
- Report SQL aggregates only via Cycle DBAL with `:named` placeholders; return VOs; rounding per grouped sum (±1 kopeck/group).
- Dynamic settings (not enum keys): `bot.provider.enabled.{provider}`, `bot.bot_token.{provider}`, `bot.webhook_secret.{provider}`, `bot.default_wallet_id`, `bot.default_direction`, `bot.allowed_chat_ids`, `crm.webhook_secret.{provider}`, `bank.webhook_secret.{provider}`, `payment.execution.default_channel`, `dividend.safe_ratio`. Static keys in `SettingKey` enum.

## Local dev
- Backend: `http://localhost:8080`, Frontend: `http://localhost`, Swagger: `http://localhost/swagger`
- Demo creds (`make yii user:seed`): `admin@finik.local/secret123`, `manager@finik.local/mng123`, `accountant@finik.local/acc123`

## Verification order (when making changes)
1. Backend: `make codecept -- run Unit` + targeted `make test -- Api <Cest> --filter <name>` (stop app/frontend first)
2. Static: `make psalm` / `make phpstan` (level 6)
3. Frontend: `make test-frontend` + `bun run typecheck` + `bun run lint` in `frontend/`
4. If routes changed: `make yii admin:sync` and ensure all routes named (no regression in `RoutesAreNamedTest`)
5. If migrations/entity/schema changed: `make yii migrate:up --no-interaction` + `make yii cycle:schema`
6. Update docs: `API.md`, `CHANGELOG.md`, relevant `docs/*.md` if behavior changed

## Where to look
- High-signal docs: `docs/architecture.md`, `docs/conventions.md`, `docs/gotchas.md`, `docs/testing.md`, `docs/frontend.md`, `docs/ops.md`
- Security notes: `SECURITY.md` (release/check: `RELEASE-CHECK.md` exists; `REPORT.md` is not present in repo root)
- Module entrypoints: `src/Module/*/{Api/Controller,Infrastructure/Repository,Domain/Service}`, DI in `config/common/di/modules.php`
- Routes: `config/common/routes.php`, middleware: `config/common/di/router.php`, events: `config/common/events/*.php`
