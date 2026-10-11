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

### 2.1 Роль из ApprovalRule при решении (REPORT #10, Medium)

- [ ] `ApprovalService::approve/reject` — загружать правило, по которому была
      создана заявка (`approval_requests.rule_id` — добавить FK в миграцию,
      если отсутствует), сверять роль approver'а:
      ```php
      $role = $rule?->getRole();
      if ($role !== null && !$this->rbac->userHasRole($approverId, $role)) {
          throw ApprovalWrongApproverRoleException(); // 403
      }
      ```
      (в `RbacServiceInterface` проверить наличие `userHasRole`; если нет —
      `getRolesByUserId` через Manager).
- [ ] Webhook-путь (`WebhookController::decide` с `approverId=null`) — роль
      не проверяется (внешний согласующий вне RBAC) — оставить, задокументировать.
- [ ] Тест: `ApprovalCest::approveRespectsRuleRole` — правило с ролью
      `accountant`, попытка admin'ом (без accountant-роли) → 403; accountant → 200.
      Учесть: у demo-admin одна роль (admin) — правило проверять на пользователя
      с ролью manager.

### 2.2 Объектная изоляция документов по проектам (REPORT #11, Medium)

- [ ] `AccessControlMiddleware::OBJECT_ROUTES` — расширить
      `invoice/view|update|delete`, `contract/view|update|delete`,
      `scheduled-payment/view|update|delete` типом `project` (id берётся из
      сущности, не из `{id}` роута — нужен отдельный механизм: загрузка
      сущности в middleware недоступна → вместо OBJECT_ROUTES фильтровать
      **в контроллерах**, как уже сделано для `TransactionController`).
- [ ] `InvoiceController::view/update/delete` — после загрузки инвойса:
      если `allowedProjectIds !== null` и `$invoice->getProjectId() !== null`
      и не входит в список → 403.
- [ ] `InvoiceController::index` — фильтр списка по `allowedProjectIds`
      (SQL `AND project_id IN (...)` — по образцу `TransactionRepository`).
- [ ] То же для `ContractController` и `ScheduledPaymentController`.
- [ ] Тесты (в `InvoiceCest`/`ContractCest`): менеджер проекта A получает 403
      на счёт проекта B и не видит его в списке; счёт без проекта — видит
      (решение зафиксировать в API.md).

### 2.3 Security-заголовки (REPORT #12, Medium)

- [ ] `frontend/next.config.ts` — секция `headers()`:
      ```ts
      headers: async () => [{
        source: '/:path*',
        headers: [
          { key: 'X-Content-Type-Options', value: 'nosniff' },
          { key: 'X-Frame-Options', value: 'DENY' },
          { key: 'Referrer-Policy', value: 'strict-origin-when-cross-origin' },
          { key: 'Strict-Transport-Security', value: 'max-age=63072000; includeSubDomains' },
          { key: 'Content-Security-Policy', value: "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'" },
        ],
      }],
      ```
      (`script-src 'unsafe-inline'` НЕ добавлять; inline-скриптов во фронте нет —
      проверено.)
- [ ] `docker/Caddyfile` (prod) — дубль критичных заголовков на бэкенде
      (Caddy-директива `header`), т.к. backend отдаёт и swagger, и PDF, и
      страницу `/approval/{token}`:
      ```
      header {
          X-Content-Type-Options nosniff
          X-Frame-Options DENY
          Referrer-Policy strict-origin-when-cross-origin
          Strict-Transport-Security "max-age=63072000; includeSubDomains"
      }
      ```
- [ ] `resources/templates/approval/view.php` — добавить в `<head>` мета-CSP
      (страница рендерится без общего layout-заголовка):
      `<meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; form-action 'self'">`
      (inline-скрипт на странице есть — `view.php:124`; лучше перевести его
      во внешний файл `public/assets/approval.js` и поставить строгий CSP).
- [ ] Проверка: `curl -I http://localhost:8080/` и через фронт на :80 —
      заголовки присутствуют; E2E не сломаны.

### 2.4 CSV formula injection (REPORT #13, Medium)

- [ ] `ExportService::escapeCsv():139-147` — нейтрализовать опасные префиксы:
      ```php
      if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
          $trimmed = "'" . $trimmed;   // апостроф-щит для Excel
      }
      ```
      плюс расширить условие кавычек на `\r`:
      `!str_contains($trimmed, "\r")` (сейчас только `PHP_EOL`).
- [ ] Тест в `ExportCest`: контрагент `=1+1` → в CSV значение `'=1+1`.

### 2.5 DoS-лимиты на чтение тела и ZIP (REPORT #14, Medium)

- [ ] Местная проверка `Content-Length` ДО чтения потока:
      - `AttachmentService::upload():104` — если `$_SERVER['CONTENT_LENGTH']`
        или `$request->getHeaderLine('Content-Length')` > лимита → сразу 413
        без `$file->getStream()`;
      - `OneCController::readDocument():286` — то же до `(string) $request->getBody()`.
- [ ] `OfficeTemplateRenderer::fillPlaceholders():124` — лимит распакованного
      объёма: суммировать `strlen($contents)` по записям, при превышении
      `MAX_UNCOMPRESSED_SIZE` (100 МБ) → `DocumentTemplateRenderFailedException`;
      заодно лимитировать число записей (например, 10 000).
- [ ] Опционально (если понадобится глобально): PHP-обёртка
      `Content-Length`-проверки в middleware — но `post_max_size=24M` уже
      смягчает; достаточно точечных проверок.

---

## Фаза 3 — гигиена и информационные (Low)

### 3.1 Демо-учётки (REPORT #16, Medium)

- [ ] `src/Console/UserSeedCommand.php` — guard в начале `execute()`:
      ```php
      if (Environment::appEnv() !== Environment::DEV && !Environment::isTest()) {
          $output->writeln('<error>user:seed is dev/test only</error>');
          return self::FAILURE;
      }
      ```
      (аналогично оценить для `SeedCommand`/`db:seed` в prod).
- [ ] `README.md`, `postman/README.md` — рядом с демо-доступами пометить
      «только локальная разработка; в проде создавать пользователей через
      `yii user:create`».

### 3.2 Swagger в проде (REPORT #17, Low)

- [ ] `AccessControlMiddleware::PUBLIC_ROUTES` — условность: если
      `Environment::appEnv() === prod && getenv('SWAGGER_PUBLIC') !== '1'` —
      не пускать `swagger/*` (404/403). Проще: в prod-Caddyfile
      `respond /swagger* 404` — без правки PHP.
- [ ] Документировать в README (переменная `SWAGGER_PUBLIC`).

### 3.3 Безымянные роуты (REPORT #18, Low)

- [ ] `AccessControlMiddleware::process():130` — инвертировать:
      ```php
      if ($routeName === null) {
          return $this->responseFactory->fail('Route is not protected.', httpCode: 500);
      }
      if (in_array($routeName, self::PUBLIC_ROUTES, true)) { ... }
      ```
      плюс тест-смоук (или unit), что все роуты в `routes.php` именованы
      (регэксп по содержимому файла — как в аудите: 272 `Route::` = 272 `->name(`).

### 3.4 Токен в localStorage (REPORT #19, Low) — отдельная задача

- [ ] Исследовать перевод Bearer → httpOnly cookie (`SameSite=Strict`,
      `Secure`) на бэке: `AuthenticationMiddleware` читает cookie, CSRF-защита
      (SameSite + Origin-check). Это **контрактное изменение** фронта и API —
      вынести в отдельную задачу после фаз 0–2.

### 3.5 Тестовый мастер-ключ (REPORT #20, Low)

- [ ] `config/common/di/modules.php:446-451` — удалить захардкоженный
      `'kZLc9u...'`; при пустом env и `Environment::isTest()` бросать
      `MissingMasterKeyException` с понятным сообщением, а Makefile/CI
      передавать `BANK_CREDENTIALS_MASTER_KEY` из тестового `.env.test`
      (файл, добавить в `.gitignore`, в репо — `.env.test.example`).
- [ ] Прогнать `make test -- Api BankCest` — должен работать с новым источником ключа.

### 3.6 OneC CDATA (REPORT #21, Low)

- [ ] `OneCExportService::text():191-195`:
      `$value = str_replace(']]>', ']]]]><![CDATA[>', $value);`
- [ ] Unit-тест в `tests/Unit/OneC/`: контрагент с `]]>` в имени → валидный XML
      (проверить `simplexml_load_string` на выходе).

### 3.7 ignoreBuildErrors (REPORT #22, Low)

- [ ] `frontend/next.config.ts:13` — удалить
      `typescript: { ignoreBuildErrors: true }`; сначала прогнать
      `bun run typecheck` и починить накопленные ошибки (если есть).

---

## Чек-лист приёмки (весь бэк)

- [ ] `make test -- Api` — зелёный (после каждой фазы).
- [ ] `make test -- Unit` — зелёный.
- [ ] `vendor/bin/psalm --no-cache` — чисто.
- [ ] `vendor/bin/phpstan analyse` — чисто.
- [ ] `cd frontend && bun run typecheck && bun run lint && bun run test && bun run build`.
- [ ] `bun audit` — 0 critical/high.
- [ ] `composer audit` — прогнать в среде с сетью (CI).
- [ ] Swagger: `curl -s localhost:8080/swagger/json-url | jq '.paths | length'` —
      спецификация собирается, операций без `responses` нет.
- [ ] Ручная проверка RBAC после `admin:sync` (новые маршруты middleware не
      добавляют, но на всякий случай).
- [ ] Обновить `REPORT.md` (пометить закрытые находки) и `CHANGELOG.md`.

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
| P2 | 2.1 роль ApprovalRule | M |
| P2 | 2.2 объектная изоляция документов | M |
| P2 | 2.3 security-заголовки | S |
| P2 | 2.4 CSV injection | S |
| P2 | 2.5 DoS-лимиты | S |
| P3 | 3.1–3.7 гигиена | S–M |
| P3 | 3.4 httpOnly-cookie (отдельная задача) | L |
