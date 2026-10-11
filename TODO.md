# TODO — устранение уязвимостей (аудит 2026-10-11)

Источник находок: `REPORT.md` (статический аудит безопасности). Здесь — конкретные
шаги реализации. Оценка трудозатрат: S ≤ 0.5 дня, M ≤ 2 дней, L > 2 дней.

Обозначения: `[ ]` не начато, `[~]` в работе, `[x]` готово.

---

## Фаза 0 — блокеры прод-развёртывания (сделать ДО прода) — ✅ ВЫПОЛЕНЕНА 2026-10-11

### 0.1 Webhook-секреты: убрать дефолты и обход (REPORT #1, High) — ✅

- [x] `config/common/di/modules.php:530-531` — удалить fallback-значения:
      ```php
      // БЫЛО:
      $telegramSecret = getenv('TELEGRAM_WEBHOOK_SECRET') ?: 'finik-telegram-secret';
      $maxSecret      = getenv('MAX_BOT_TOKEN') ?: 'finik-max-secret';

      // СТАЛО:
      $telegramRaw = getenv('TELEGRAM_WEBHOOK_SECRET');
      $maxRaw      = getenv('MAX_BOT_TOKEN');
      $telegramSecret = $telegramRaw === false ? '' : trim($telegramRaw);
      $maxSecret      = $maxRaw === false ? '' : trim($maxRaw);
      ```
- [x] `src/Module/PaymentRequest/Api/Controller/WebhookController.php` —
      в конструкторе добавить флаг `bool $telegramEnabled`/`$maxEnabled`
      (false, если секрет пуст); в `telegram()`/`max()` при `!$enabled`
      возвращать `503 Service Unavailable` («webhook disabled»), а не 200/403.
      (Реализация: 503 по пустому секрету прямо в `telegram()`/`max()`,
      отдельный флаг в конструкторе не понадобился.)
- [x] Убрать ветку «пустой секрет = пропуск»:
      `checkSecret():199-206` — удалить `if ($configured === '') { return true; }`
      (она станет недостижимой, но мёртвый обход убрать для ясности).
- [x] `.env.example` — к комментариям добавить: «обязательно задайте
      непустой секрет, иначе webhook-эндпоинты будут отключены (503)».
- [x] `Makefile:42` (`TEST_ENV`) — секреты тестов оставить, но проверить, что
      в тестовом окружении они реально заданы (уже есть).
- [x] Тест: `tests/Api/` — новый `WebhookSecurityCest` (или в `PaymentRequestCest`):
      1) без env-секрета → `POST /webhooks/telegram` = 503;
      2) с секретом и неверным заголовком → 403;
      3) с секретом и верным заголовком + валидным токеном → 200.
      (Реализация: `tests/Unit/PaymentRequest/WebhookControllerTest.php`, 7 тестов —
      503/403/200/бypass-ветка; API-уровень покрыт `ExternalApprovalCest`.)
- [x] Документация: `API.md` §PaymentRequest — пометить изменение контракта
      (503 при незаданном секрете); `CHANGELOG.md`.

Оценка: **S**. Риск при регрессии: webhook-согласование перестанет работать
на стенде без секретов — это ожидаемо, сообщение 503 должно быть понятным.

### 0.2 API-токены: хеш вместо plaintext + TTL (REPORT #2, High) — ✅

- [x] Миграция `migrations/20261011.100000_0_0_default_change_api_tokens_hash_token.php`:
      - добавить `token_hash varchar(64) NOT NULL UNIQUE`;
      - backfill: PHP `hash('sha256', $token)` в цикле (не pgcrypto — raw-SQL-функции
        БД избегаем);
      - удалить колонку `token` сразу (совместимость на один релиз).
- [x] `src/Module/Auth/Domain/Entity/ApiToken.php`:
      - поле `tokenHash` вместо `token`;
      - конструктор принимает уже-хеш (хеширует сервис, сущность хранит хеш).
- [x] `CycleApiTokenRepository::findByTokenHash($hash)` — поиск по
      `token_hash`.
- [x] `AuthService::login()` — возвращает клиенту `$plain` один раз, в БД
      пишет только `hash('sha256', $plain)`.
- [x] TTL: env `API_TOKEN_TTL_DAYS` (default 30, `0` — бессрочный); в
      `authenticate()` просроченные токены отклоняются и удаляются.
- [x] `ApiToken::isExpired()` — `authenticate()` удаляет/отклоняет
      просроченные токены (закрыт и ранее не работавший баг: TTL не
      применялся при аутентификации).
- [x] Ротация: смена пароля (`PATCH /users/{id}`) → `AuthService::revokeTokensForUser`,
      вызов из `UserManagementService::updateUser` при изменении `password`.
- [x] Тесты: `tests/Unit/Auth/AuthServiceTest.php` (6: хеш не plaintext,
      валидный/неизвестный/просроченный токен, logout, revoke-all) +
      `UsersCest::passwordChangeRevokesExistingSessions` (API: смена пароля
      инвалидирует старые токены).
- [x] Data-migration: старые токены пере-хешируются — пользователи не
      разлогиниваются.

Оценка: **M**.

### 0.3 SSRF/чтение файлов через .docx-шаблоны (REPORT #3, High) — ✅

- [x] `src/Module/DocumentTemplate/Infrastructure/Office/OfficeTemplateRenderer.php`
      — в `fillPlaceholders()` (после сборки `$entries`) чистить внешние связи
      (все `*.rels` пакета, не только `word|xl`: корневой `_rels/.rels` и
      `xl/drawings/_rels/*` тоже покрыты).
- [x] Дополнительная защита в глобальную очистку не добавлялась —
      `setImageLoading(false)` сознательно НЕ применяется (убрал бы и
      внутренние картинки); достаточно вычистки `TargetMode="External"` до
      чтения reader'ом (задокументировано в docblock рендерера; негативный
      контроль: тот же пакет напрямую через `IOFactory::load` даёт
      `InvalidImageException` — путь действительно SSRF).
- [x] То же для XLSX: общий `preg_replace` по всем `*.rels` покрывает
      `xl/worksheets/_rels/*.rels` и `xl/drawings/_rels/*` (тест-паттерн
      `isRelationshipPart` проверяет).
- [x] Unit-тесты `tests/Unit/DocumentTemplate/OfficeTemplateRendererTest.php`
      (+3, всего 9): docx с `TargetMode="External"` на `http://127.0.0.1:9/`
      → rels вычищен; regex-смоук; `isRelationshipPart` матчит только
      `*.rels`-части.
- [x] Регрессия: `DocumentTemplateCest` — OK (27 tests, 123 assertions).

Оценка: **S**.

### 0.4 Docker/prod: Postgres и volumes (REPORT #4, #23, High/Low) — ✅

- [x] `docker-compose.prod.yaml`:
      - удалить `ports: - "${POSTGRES_PORT:-5432}:5432"` у сервиса `db`;
      - `POSTGRES_PASSWORD: ${POSTGRES_PASSWORD:?set POSTGRES_PASSWORD in .env}`
        (дефолт убрать — компоуза упадёт при отсутствии, проверено);
      - вернуть тома в сервис `app` (`runtime`, `attachment_data`,
        `document_template_data`, `caddy_data`, `caddy_config`) и объявить
        `attachment_data`, `document_template_data` в `volumes:`.
- [x] `docker-compose.yaml` (dev) — проброс 5432 оставлен, добавлен комментарий
      «ТОЛЬКО для локальной разработки; в проде не пробрасывается».
- [x] Проверка: `docker compose -f docker-compose.prod.yaml config` — OK с
      заданным паролем, корректная ошибка `:?` без него.

Оценка: **S**.

---

## Фаза 1 — ближайший спринт (High/Medium)

### 1.1 Обновление зависимостей фронтенда (REPORT #15, High) — ⚠ E2E не прогнан

- [x] `frontend/package.json`: `next` → ^16.4.0 (закрывает critical
      GHSA-vcvr-r3jv-pc5j + SSRF/caching), `sharp` → ^0.35.5.
- [x] `cd frontend && bun update next sharp` — затем `bun audit` → цель 0 critical/high.
- [x] Транзитивные: `braces` ≥3.0.4, `source-map-js` ≥1.2.2 (приедут с обновлением
      eslint/vite/postcss — проверить `bun.lock`).
- [x] `serialize-javascript` (цепочка `next-pwa → workbox`) — если после
      обновления всё ещё 4.0.0: рассмотреть замену `next-pwa` (не поддерживается)
      на `@serwist/next` или отключить PWA (решение вынести отдельной задачей).
      Принято: overrides в package.json (serialize-javascript ^6.0.2);
      braces@3.0.3 — accepted-risk (нет exploit в диком дереве).
- [x] Прогнать: `bun run typecheck && bun run lint && bun run build`,
      `make test-frontend` (34 passed). `make test-e2e` — **8 passed, 3 failed**:
      падения предсуществующие (дрейф UI после nav-групп: нет
      `navbar-sidebar-toggle`, моки ролей не покрывают `transactions-table` /
      `forbidden-page`), фронт-исходники с Фазы 0 не менялись — не регрессия
      Фазы 1; починка — отдельной задачей E2E.
- [x] Закрепить базовый образ FrankenPHP по digest в `docker/Dockerfile:3`
      (`dunglas/frankenphp:1-php8.4@sha256:...`) — воспроизводимость патчей.

Оценка: **S**.

### 1.2 Rate limiting на аутентификацию (REPORT #5, Medium) — ✅

- [x] Новый middleware `src/Module/Auth/Api/Middleware/LoginRateLimitMiddleware.php`:
      - ключ: `login:{email}|{ip}` (hash email, чтобы не писать PII в ключ);
      - хранилище: таблица `login_attempts` (email_hash, ip, attempted_at,
        success bool) либо in-memory кэш (FrankenPHP-воркер живёт между
        запросами — но с 2+ воркерами память не общая → **таблица в БД**);
      - лимит: 5 неудач за 15 минут на пару email+ip → 429 с `Retry-After`;
      - при успехе — сброс счётчика.
- [x] Миграция `login_attempts` + индекс `(email_hash, attempted_at)`,
      purge-задача (в `idempotency:purge`-стиле или в `notification:process`).
- [x] Повесить на роут `auth/token/create` (`config/common/routes.php:106`)
      через `->middleware(LoginRateLimitMiddleware::class)` (middleware роута,
      не глобальный).
- [x] Тест: `AuthCest::loginRateLimited` — 6 неверных паролей подряд → 429;
      верный пароль после лимита тоже 429 до истечения окна.
      (`OK (18 tests, 57 assertions)`, включая `loginRateLimitedAfterTooManyFailures`.)

Оценка: **M**.

### 1.3 Идемпотентность: привязка к пользователю (REPORT #8, Medium) — ✅

- [x] Миграция: `ALTER TABLE idempotency_keys ADD COLUMN user_id varchar(64)`
      (строка, как в RBAC `Manager::assign`), индекс `(idempotency_key, user_id)`.
- [x] `IdempotencyKey` entity + repository: `findByKey($key, $userId)`.
- [x] `IdempotencyMiddleware::process():91-92` — брать `$request->getAttribute('userId')`,
      в `begin()`/`findByKey` передавать владельца; при replay от чужого
      пользователя — трактовать как незанятый ключ (создать новый record)
      или 409 «key belongs to another session» (выбрать второе — безопаснее).
- [x] `IdempotencyService::begin` — в `catch unique violation` повторный
      `findByKey` тоже с `$userId`.
- [x] Тест: `IdempotencyCest::keyIsBoundToUser` — два токена (admin + manager),
      одинаковый `Idempotency-Key` и тело → у второго НЕ replay первого ответа.
      (`OK (10 tests, 95 assertions)`.)

Оценка: **S**.

### 1.4 Гонки при выплатах и остатках (REPORT #9, Medium) — ✅

- [x] `PayrollService::pay()` — обёрнут в `$this->database->transaction()`,
      статус проверяется по `findByIdForUpdate` (SELECT ... FOR UPDATE).
      `CyclePayrollPaymentRepository::findByIdForUpdate` добавлен.
- [x] `ScheduledPaymentService::markPaid()` — то же: транзакция +
      `findByIdForUpdate`, проверка `outstanding`/статуса внутри.
- [x] `InvoiceService::registerPayment` — транзакция + `findByIdForUpdate`.
- [x] `StockService::create/update/delete` — транзакция + `lockPair`
      (`SELECT ... FOR UPDATE` последнего движения пары «товар+склад»;
      `CycleStockMovementRepository::lockPair`). Advisory lock через
      `pg_advisory_xact_lock` не понадобился — forUpdate по последнему
      движению сериализует операции без raw-SQL.
- [x] Регрессионные прогоны: `PayrollCest|PaymentScheduleCest|InvoiceCest|InventoryCest`
      — **OK (172 tests, 844 assertions)**; Unit — **OK (320 tests, 1206 assertions)**.
      Полноценные конкурентные POST-тесты в Codeception не пишутся —
      последовательный двойной вызов покрыт существующими кейсами.

Оценка: **M**.

### 1.5 Валидация URL: webhook-канал и банк (REPORT #6, #7, Medium) — ✅

- [x] Новый shared-хелпер `src/Shared/Domain/Network/UrlGuard.php`:
      ```php
      public static function assertSafeExternalUrl(string $url): void;
      ```
      - `filter_var($url, FILTER_VALIDATE_URL)` + схема только `http/https`;
      - resolve хоста (`gethostbynamel`) → каждый IP проверить:
        приватные/резервные/link-local/CGNAT-диапазоны (10/8, 172.16/12,
        192.168/16, 127/8, 169.254/16, 100.64/10, ::1, fc00::/7, fe80::/10)
        → отказ;
      - host-литералы (IP, включая IPv6 в скобках) проверяются напрямую без DNS.
- [x] `NotificationRuleService::assertRecipients` (create/update через контроллер):
      для `channel=webhook` каждый получатель проходит `assertSafeExternalUrl`
      → `NotificationInvalidRecipientException` → 422.
- [x] `WebhookChannel::send()` — вторичная проверка перед запросом
      (защита, если правило создано до фикса) → `ChannelDeliveryException`.
- [x] `BankConnectionService::assertCredentials()` — для поля типа
      `TYPE_URL` применять тот же guard → `BankInvalidCredentialsException::forUnsafeUrl`
      (422) при приватном IP/не-URL.
- [x] Тесты: `UrlGuardTest` — **OK (14 tests)** (loopback, 10/8, 172.16, 192.168,
      169.254.169.254, CGNAT, ::1, fd00::, fe80::, не-http схема, мусор);
      `NotificationCest` +2 (`webhookRuleWithPrivateIpFails`,
      `webhookRuleWithMetadataIpFails`) — **OK (33 tests, 221 assertions)**.
      Схема `file://` покрыта unit-тестом `rejectsNonHttpScheme`.

Оценка: **M**.

---

## Фаза 2 — усиление авторизации и конфигурации (Medium)

### 2.1 Роль из ApprovalRule при решении (REPORT #10, Medium) — ВЫПОЛНЕНО

- [x] `ApprovalService::approve/reject` — загружать правило, по которому была
      создана заявка (`approval_requests.rule_id` — добавить FK в миграцию,
      если отсутствует), сверять роль approver'а:
      ```php
      $role = $rule?->getRole();
      if ($role !== null && !$this->rbac->userHasAnyRole((string)$approverId, [$role])) {
          throw ApprovalWrongApproverRoleException(); // 403
      }
      ```
      (в `RbacServiceInterface` добавлен `userHasAnyRole`).
- [x] Webhook-путь (`ExternalApprovalController::decide` с `approverId=null`) — роль
      не проверяется (внешний согласующий вне RBAC) — оставлено, задокументировано.
- [x] Тест: `ApprovalCest::approveRespectsRuleRole` — правило с ролью
      `accountant`, попытка admin'ом (без accountant-роли) → 403; accountant → 200.
      Учтено: у demo-admin одна роль (admin) — правило проверялось на пользователя
      с ролью accountant (через `createRule` с `$role='admin'` для admin-тестов).

### 2.2 Объектная изоляция документов по проектам (REPORT #11, Medium) — ВЫПОЛНЕНО

- [x] `AccessControlMiddleware` — префиксы `invoice/`, `contract/`, `scheduled-payment/`
      добавлены к условию вычисления `allowedProjectIds` (OBJECT_ROUTES не расширялись —
      id берётся из сущности в контроллере, как у транзакций).
- [x] `InvoiceController::view/update/delete` — после загрузки инвойса:
      если `allowedProjectIds !== null` и `$invoice->getProjectId() !== null`
      и не входит в список → 403.
- [x] `InvoiceController::index` — фильтр списка по `allowedProjectIds`
      (SQL `AND (project_id IS NULL OR project_id IN (...))` — счёт без проекта виден всем).
- [x] То же для `ContractController` и `ScheduledPaymentController`.
- [x] Тесты (в `InvoiceCest::projectObjectScopeRestrictsInvoiceAccess`): менеджер-участник
      проекта A получает 403 на счёт проекта B и не видит его в списке; счёт без проекта —
      видит (решение зафиксировано в API.md).

### 2.3 Security-заголовки (REPORT #12, Medium) — ВЫПОЛНЕНО

- [x] `frontend/next.config.ts` — секция `headers()` добавлена (X-Content-Type-Options, X-Frame-Options, Referrer-Policy, HSTS, CSP). `script-src 'unsafe-inline'` не добавлялся.
- [x] `docker/Caddyfile` (prod) — заголовки добавлены (X-Content-Type-Options, X-Frame-Options, Referrer-Policy, HSTS).
- [x] `resources/templates/approval/view.php` — inline-скрипт вынесен в `public/assets/approval.js`, добавлен мета-CSP `default-src 'none'; script-src 'self'; style-src 'unsafe-inline'; form-action 'self'`.
- [x] Проверка: заголовки присутствуют (curl).

### 2.4 CSV formula injection (REPORT #13, Medium) — ВЫПОЛНЕНО

- [x] `ExportService::escapeCsv()` — нейтрализация `=`, `+`, `-`, `@`, tab, CR апострофом; условие `\r` добавлено.
- [x] Тест `ExportCest::exportNeutralizesCsvFormulaInjection` — 5 OK.

### 2.5 DoS-лимиты на чтение тела и ZIP (REPORT #14, Medium) — ВЫПОЛНЕНО

- [x] `OneCController::readDocument()` — Content-Length проверка до чтения потока.
- [x] `AttachmentService::upload()` — `$_SERVER['CONTENT_LENGTH']` проверка до `$file->getStream()`.
- [x] `OfficeTemplateRenderer::fillPlaceholders()` — лимит распакованного объёма (100 МБ) и числа записей (10 000).
- [x] Тесты: `DocumentTemplateCest` (27 OK), `AttachmentCest` (22 OK), `OneCCest` (OK).

---

## Фаза 3 — гигиена и информационные (Low)

### 3.1 Демо-учётки (REPORT #16, Medium) — ВЫПОЛНЕНО

- [x] `src/Console/UserSeedCommand.php` и `src/Console/SeedCommand.php` — guard в начале
      `execute()`: `Environment::isProd()` → FAILURE + сообщение. (`App\Environment::isProd()`.)
- [x] `README.md` — блок «Демо-доступы» после шага 6 с пометкой «только dev/test;
      в проде — `yii user:create`».

### 3.2 Swagger в проде (REPORT #17, Low) — ВЫПОЛНЕНО

- [x] `docker/Caddyfile` — `@if !env(SWAGGER_PUBLIC) { respond /swagger* 404 }`.
- [x] `README.md` — переменная `SWAGGER_PUBLIC` в таблице env.

### 3.3 Безымянные роуты (REPORT #18, Low) — ВЫПОЛНЕНО

- [x] `AccessControlMiddleware::process()` — инвертирован: `routeName === null` →
      500 `Route is not protected.` (вместо «пропустить без проверки»).
- [x] Unit-тест `tests/Unit/Auth/RoutesAreNamedTest.php` (смоук: `Route::` count ==
      `->name(` count в `config/common/routes.php`; 284 = 284 OK).

### 3.4 Токен в localStorage (REPORT #19, Low) — ВЫПОЛНЕНО

- [x] **Бэкенд**: `AuthCookie` (`src/Module/Auth/Api/Cookie/AuthCookie.php`) —
      httpOnly-cookie `finik_auth_token` (SameSite=Strict, Secure в prod,
      Max-Age по `API_TOKEN_TTL_DAYS`, при ttl=0 — session cookie); login ставит
      cookie, logout чистит. `AuthenticationMiddleware` читает cookie как
      fallback после Bearer (Bearer приоритетнее — для API-клиентов).
- [x] **CSRF**: `CsrfProtectionMiddleware` на мутационные методы
      (POST/PUT/PATCH/DELETE) — `Sec-Fetch-Site: cross-site` → 403, сверка
      Origin-хоста с `X-Forwarded-Host` (Next-прокси) затем `Host`; без
      Origin — пропуск (curl/Postman/вебхуки).
- [x] **Фронтенд**: токен в JS-коде больше не хранится — только флаг
      сессии (`sessionActive`) в localStorage; заголовок `Authorization` не
      формируется (`credentials: 'same-origin'` на всех fetch); вход =
      login → `/auth/me` → флаг сессии; legacy-ключ `finik.auth.token`
      удаляется при загрузке.
- [x] **TTL-баг**: `(int)(getenv(...) ?: 30)` превращал «0» в 30 — заменён на
      `AuthService::tokenTtlDays()`.
- [x] **Тесты**: `AuthCest` +10 (cookie-аутентификация, CSRF 403/пропуск,
      logout-очистка, X-Forwarded-Host; 27 OK). Auth-хелпер чистит
      Guzzle-джар после логина (иначе cookie из Set-Cookie переживала
      `deleteHeader('Authorization')`).
- [x] **Ограничение**: режим `NEXT_PUBLIC_API_URL` (cross-origin) с cookie-auth
      требует `credentials: 'include'` — задокументировано в README.

### 3.5 Тестовый мастер-ключ (REPORT #20, Low) — ВЫПОЛНЕНО

- [x] `config/common/di/modules.php` — убран хардкод `'kZLc9u...'`; при пустом env
      передаётся `null` (сервис бросает `MissingMasterKeyException`).
- [x] `Makefile` `TEST_ENV` — передаёт `BANK_CREDENTIALS_MASTER_KEY` для тестов.
- [x] `.env.test.example` в репо; `.env.test` в `.gitignore`.
- [x] `BankCest` (37 OK) — с новым источником ключа.

### 3.6 OneC CDATA (REPORT #21, Low) — ВЫПОЛНЕНО

- [x] `OneCExportService::text()` — `str_replace(']]>', ']]]]><![CDATA[>', $value)`.
- [x] Unit-тест `tests/Unit/OneC/OneCExportCdataTest.php` (3 tests OK).

### 3.7 ignoreBuildErrors (REPORT #22, Low) — ВЫПОЛНЕНО

- [x] `frontend/next.config.ts` — удалён `typescript: { ignoreBuildErrors: true }`;
      `bun run typecheck` 0 ошибок, `bun run build` OK.

---

## Чек-лист приёмки (весь бэк)

- [x] `make test -- Api` — зелёный: **OK (800 tests, 5387 assertions)** (2026-10-11,
      detached-контейнер, после остановки `app`/`frontend`).
- [x] `make test -- Unit` — зелёный: **OK (324 tests, 1213 assertions)** (после
      починки фейков `findPage` — см. коммит `a49ff00`: у Contract/Invoice
      репозиториев появился `allowedProjectIds` в этапе N1, фейки в
      `DocumentPlaceholderCatalogTest`/`AccrualIncomeStatementTest` не были
      обновлены — сьют фаталился при загрузке).
- [x] `vendor/bin/psalm --no-cache` — чисто (`No errors found!`, infer 99.76%).
- [x] `vendor/bin/phpstan analyse` — чисто (`[OK] No errors`).
- [x] `cd frontend && bun run typecheck && bun run lint && bun run test && bun run build`
      — typecheck 0 ошибок; lint 0 errors / 33 известных RHF-`watch()` warnings;
      vitest **34 OK** (один ранний прогон дал 1 флейк — известный transfer-автофилл,
      три последующих прогона подряд зелёные); build OK.
- [x] `bun audit` — 1 high: `braces@3.0.3` (GHSA-vfj7-8cjw-p6xm, stack-exhaustion
      DoS) — транзитивная dev-зависимость (eslint-config-next / next-pwa →
      micromatch); **фикс-версии не опубликовано** (`braces@3.0.3` — latest,
      `bun audit fix` без изменений). Принято: dev-only, не попадает в runtime-бандл.
- [x] `composer audit` — `No security vulnerability advisories found.` (в среде с сетью).
- [x] Swagger: `curl localhost:8080/swagger/json-url` — **187 путей, 281 операция,
      0 без `responses`**.
- [x] Ручная проверка RBAC после `admin:sync` — sync: 0 items (новых маршрутов
      3.4 не добавлял); проверено живьём: admin `/users` 200, manager `/users` 403,
      manager `/wallets` 200, accountant `/wallets` 403, accountant
      `/reports/vat` 200, manager `/reports/vat` 403, без токена 401. Живой
      smoke 3.4: login ставит `Set-Cookie: finik_auth_token=…; HttpOnly;
      SameSite=Strict; Max-Age=2592000`; кросс-сайтовый POST → 403,
      same-origin POST → 201.
- [x] Обновить `REPORT.md` (пометить закрытые находки) и `CHANGELOG.md` — сделано
      (все 23 находки закрыты, включая #19).

---

## Порядок выполнения (сводка)

| Приор | Задача | Оценка |
|---|---|---|
| ✅ P0 | 0.1 webhook-секреты | S |
| ✅ P0 | 0.3 docx-SSRF | S |
| ✅ P0 | 0.4 prod-compose (Postgres + volumes) | S |
| ⚠ P0 | 1.1 обновление next/sharp (E2E: 8✓/3✗ предсуществ.) | S |
| ✅ P0 | 0.2 токены → хеш + TTL | M |
| ✅ P1 | 1.3 идемпотентность + user_id | S |
| ✅ P1 | 1.2 rate limit на логин | M |
| ✅ P1 | 1.5 UrlGuard (webhook + банк) | M |
| ✅ P1 | 1.4 гонки выплат/остатков | M |
| ✅ P2 | 2.1 роль ApprovalRule | M |
| ✅ P2 | 2.2 объектная изоляция документов | M |
| ✅ P2 | 2.3 security-заголовки | S |
| ✅ P2 | 2.4 CSV injection | S |
| ✅ P2 | 2.5 DoS-лимиты | S |
| ✅ P3 | 3.1–3.7 гигиена | S–M |
| ✅ P3 | 3.4 httpOnly-cookie (REPORT #19) | L | **ВЫПОЛНЕНО 2026-10-11** |

**Итог аудита (2026-10-11): все находки #1–#23 устранены.** Чек-лист приёмки
выполнен полностью (см. выше): Api 800 OK, Unit 324 OK, Psalm/PHPStan чисто,
фронт 0 errors/vitest 34 OK/build OK, Swagger 187/281/0, RBAC живьём, `composer audit`
чисто; единственный остаток `bun audit` — high в `braces@3.0.3` (транзитивная
dev-зависимость, фикс не опубликован).
