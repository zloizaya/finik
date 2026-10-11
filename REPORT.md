# Отчёт статического аудита безопасности Finik

Дата аудита: 2026-10-11. Метод: статический анализ кода, конфигураций, манифестов
зависимостей и миграций в корне репозитория. Динамическое тестирование не
производилось.

---

## 1. Резюме

**Общая оценка: Low — все High, Medium и Low устранены (#1–#23, включая #19 — httpOnly-cookie).**

> **Статус (2026-10-11, Фазы 0–3 из `TODO.md`):** находки **#1, #2, #3, #4,
> #5, #6, #7, #8, #9, #10, #11, #12, #13, #14, #15, #16, #17, #18, #20, #21, #22, #23
> устранены** (webhook-секреты, хеш API-токенов + TTL + revoke, docx-SSRF, prod-compose,
> rate limit логина, идемпотентность + user_id, UrlGuard webhook/банк, транзакции +
> forUpdate выплат/остатков, next/sharp, роль из ApprovalRule, объектная изоляция
> документов по проектам, security-заголовки, CSV formula injection, DoS-лимиты
> тела/ZIP, demo-seed guard, swagger в prod, безымянные роуты, тестовый мастер-ключ,
> OneC CDATA, ignoreBuildErrors, httpOnly-cookie вместо localStorage-токена).
> Детали изменений — в `CHANGELOG.md`, раздел «Безопасность».

Код в целом написан аккуратно: raw-SQL через bind-параметры, пароли через
`password_hash`, токены через CSPRNG, шифрование банковских учётных данных через
sodium secretbox, отсутствие `dangerouslySetInnerHTML`, Path-traversal в
Attachment закрыт проверкой `..` и случайными именами на диске, XXE в OneC
закрыт (`LIBXML_NONET`). Серьёзные проблемы — не в «грязном коде», а в
конфигурационных решениях и незакрытых авторизационных границах.

**Топ-3 самых опасных находки:**

1. **#1 — захардкоженные дефолтные секреты webhook-согласования**
   (`finik-telegram-secret` / `finik-max-secret` в `config/common/di/modules.php:530-531`)
   плюс полный обход проверки при пустом секрете — публичные эндпоинты
   `/webhooks/telegram|/webhooks/max` принимают решение о согласовании платежей.
2. **#2 — API-токены хранятся в БД в открытом виде без срока жизни**
   (`AuthService.php:66`, `ApiToken.php:38`) — утечка дампа/бэкапа = полный
   захват учётных записей без возможности «отравить» украденный токен хешем.
3. **#3 — SSRF/чтение локальных файлов через .docx-шаблоны** (PhpWord грузит
   внешние картинки по `TargetMode="External"` → `getimagesize($url)`), роль
   **manager** может загружать шаблоны и триггерить запрос при печати PDF.

Дополнительно: прод-compose публикует PostgreSQL на хост с паролем `finance` по
умолчанию; Next.js 16.3.5 имеет критический CVE на RCE (в `next/og`) и SSRF в
image-optimization.

---

## 2. Инвентаризация

### 2.1 Языки и структура

- **Backend:** PHP 8.4.26 (cli в среде; образ `dunglas/frankenphp:1-php8.4`),
  Yii3 (`yiisoft/app-api`-шаблон), Cycle ORM 2.18, PostgreSQL 16, FrankenPHP
  worker mode через Caddy.
- **Frontend:** Next.js 16 (App Router, SPA с hash-роутингом), React 19,
  Bun, Gravity UI, TanStack Query, Zod, Zustand.
- **Доли:** `src/` (37 модулей) + `config/` + `frontend/src/finik` — основной
  код; `migrations/`, `resources/templates` (PDF/approval), `tests/`, `postman/`.

### 2.2 Ключевые зависимости (точные версии из lock-файлов)

| Пакет | Версия |
|---|---|
| php | 8.4.26 (среда) / диапазон `8.2 - 8.5` |
| cycle/orm | 2.18.0 |
| cycle/database | 2.23.2 |
| yiisoft/yii-cycle | dev-master |
| yiisoft/rbac | 2.1.2 |
| yiisoft/validator | 2.6.0 |
| yiisoft/yii-swagger | 2.2.0 |
| zircote/swagger-php | 4.11.1 |
| dompdf/dompdf | **3.1.6** |
| phpoffice/phpword | **1.4.0** |
| phpoffice/phpspreadsheet | 2.4.8 |
| symfony/mailer | 7.4.19 |
| symfony/console | 7.4.19 |
| guzzlehttp/guzzle | 7.15.5 |
| next | **16.3.5** |
| react / react-dom | ^19.3.0 |
| @gravity-ui/uikit | ^7.49.0 |
| @gravity-ui/navigation | ^6.6.0 |
| @tanstack/react-query | ^5.103.2 |
| zod | ^4.6.5 |
| next-pwa | ^5.6.0 (dev/build-цепочка) |
| sharp | ^0.35.4 |

### 2.3 Точки входа

- **HTTP (backend):** 272 именованных роута (`config/common/routes.php`), все
  с `->name()`. Публичные (без Bearer) — 11 шт. в
  `AccessControlMiddleware::PUBLIC_ROUTES` (`src/Module/Auth/Api/Middleware/AccessControlMiddleware.php:47-59`):
  `app/index`, `health/*`, `auth/token/create`, `swagger/*`,
  `external-approval/{view,approve,reject}`, `webhook/{telegram,max}`.
- **HTTP (frontend):** Next.js standalone на :3000, reverse-proxy
  `/finik-api/*`, `/swagger/*`, `/assets/*` на backend (`frontend/next.config.ts:15-19`).
- **Консоль:** ~30 команд (`config/console/commands.php`), в т.ч.
  `recurring:run`, `asset:depreciate`, `notification:process|scan`, `queue:run`,
  `forecast:scan`, `anomaly:scan`, `user:seed`, `db:seed` — кандидаты на cron.
- **Webhook (внешние, публичные):** `POST /webhooks/telegram`, `POST /webhooks/max`.

### 2.4 Результаты SCA-инструментов

| Инструмент | Результат |
|---|---|
| `composer audit` | **Не удалось проверить:** нет сети до `repo.packagist.org` (curl error 28, таймаут). Offline-режим вернул «No security vulnerability advisories found», но без загрузки advisory-базы это ненадёжно. |
| `bun audit` (frontend) | **11 уязвимостей: 1 critical, 5 high, 4 moderate, 1 low** (см. §6). |
| trivy | не установлен |
| osv-scanner | не установлен |
| semgrep | не установлен |

### 2.5 Что не найдено (проверено явно)

- Секретов в git-истории: `git log --all --diff-filter=A --name-only` по
  `.env|pem|id_rsa` — 0 совпадений; `.env` не в индексе (только `.env.example`).
- `eval/exec/shell_exec/system/passthru/proc_open/popen/unserialize/assert(` в
  `src/` — 0 совпадений.
- Конкатенации значений в SQL — 0 совпадений; все `$database->query($sql, $params)`
  с именованными плейсхолдерами.
- `dangerouslySetInnerHTML/outerHTML/document.write/eval` во
  `frontend/src` — 0 (единственный `innerHTML` — в jsdom-тесте
  `frontend/src/finik/shared/lib/table.test.ts:24`).
- `LIBXML_NOENT`/`libxml_disable_entity_loader` — не используются; OneC парсит
  через `simplexml_load_string(..., LIBXML_NONET)`
  (`src/Module/OneC/Infrastructure/Xml/CommerceMlParser.php:73`).

---

## 3. Карта модулей

| Модуль | Назначение | Sec. | Файлы |
|---|---|---|---|
| Auth | Токены Bearer, пользователи, профиль | **High** | `src/Module/Auth/` |
| Rbac | Роли/права, объектные скоупы | **High** | `src/Module/Rbac/` |
| Approval | Правила и заявки на согласование | **High** | `src/Module/Approval/` |
| PaymentRequest | Внешнее согласование по одноразовому токену + webhook'и | **High** | `src/Module/PaymentRequest/` |
| Bank | Подключения к банкам, шифрование кредов, синхронизация выписок | **High** | `src/Module/Bank/` |
| Attachment | Загрузка/отдача файлов | **High** | `src/Module/Attachment/` |
| DocumentTemplate | .docx/.xlsx-шаблоны, рендер в PDF | **High** | `src/Module/DocumentTemplate/` |
| Pdf | Dompdf-генерация документов | Medium | `src/Module/Pdf/` |
| OneC | Импорт/экспорт CommerceML 3.1 | Medium | `src/Module/OneC/` |
| Idempotency | Идемпотентность POST | Medium | `src/Module/Idempotency/` |
| Job | Фоновая очередь (JSON-payload) | Medium | `src/Module/Job/` |
| Notification | Каналы in_app/email/telegram/webhook | **High** | `src/Module/Notification/` |
| Transaction | Операции, переводы, НДС | Medium | `src/Module/Transaction/` |
| Invoice / Contract / Counterparty | Документооборот, AR/AP | Medium | `src/Module/{Invoice,Contract,Counterparty}/` |
| Inventory | Товары, склады, остатки | Medium | `src/Module/Inventory/` |
| Payroll / FixedAsset | ФОТ, амортизация | Medium | `src/Module/{Payroll,FixedAsset}/` |
| Report / Currency / Tax / Vat | Аналитика, курсы, налоги | Low–Medium | `src/Module/{Report,Currency,Tax,Vat}/` |
| LegalEntity / Project | Группа компаний, проекты (объектные скоупы) | Medium | `src/Module/{LegalEntity,Project}/` |
| Export | CSV/JSON для 1С | Medium | `src/Module/Export/` |
| Settings / Health / Audit / Budget / Wallet / Category / Recurring / PaymentSchedule / Categorization / Assistant | Служебные | Low | `src/Module/*/` |

Фронтенд-фичи: `frontend/src/finik/features/` — auth, bank, counterparty,
contract, invoice, notifications, users, rbac, document-template, attachments,
pdf, currency, payment-calendar, recurring, payroll, inventory, fixed-asset,
legal-entities, projects, export, tax, assistant и др. (секции дублируют
backend-модули).

---

## 4. Таблица уязвимостей

| № | Уязвимость | Severity | CWE | Файл:строка | Описание | Сценарий | Рекомендация |
|---|---|---|---|---|---|---|---|
| 1 | ✅ Захардкоженные дефолтные секреты webhook + обход при пустом секрете (**устранено 2026-10-11, Фаза 0**) | **High** | CWE-798 / CWE-306 | `config/common/di/modules.php:530-531`, `src/Module/PaymentRequest/Api/Controller/WebhookController.php:200-201` | `getenv(...) ?: 'finik-telegram-secret'`; `if ($configured === '') return true;` — роуты в `PUBLIC_ROUTES` | Ставим `X-Telegram-Bot-Api-Secret-Token: finik-telegram-secret` → `POST /webhooks/telegram` с токеном из перехваченного письма/лога → согласуем платёж без прав | Убрать fallback-значения: при пустом env — **503/отключать** webhook-роут, не «пропускать» |
| 2 | ✅ API-токены в БД в plaintext, без срока жизни (**устранено 2026-10-11, Фаза 0**) | **High** | CWE-312 / CWE-613 | `src/Module/Auth/Domain/Entity/ApiToken.php:36-41`, `Application/Service/AuthService.php:66-73` | `bin2hex(random_bytes(32))` сохраняется как есть; `expiresAt = null` по умолчанию | Утечка дампа БД/бэкапа/лога = активные токены всех пользователей, ротации нет | Хранить `hash('sha256', $token)` (или HMAC), искать по хешу; обязательный TTL + revoke-all |
| 3 | ✅ SSRF/чтение локальных файлов через .docx-шаблоны (PhpWord external images) (**устранено 2026-10-11, Фаза 0**) | **High** | CWE-918 / CWE-22 | `src/Module/DocumentTemplate/Infrastructure/Office/OfficeTemplateRenderer.php:162-166`, `vendor/phpoffice/phpword/.../AbstractPart.php:513-521`, `Element/Image.php:441` | `WordIoFactory::load` → `if ('External' == $this->getTargetMode(...)) { $imageSource = $target; }` → `@getimagesize($this->source)`; `allow_url_fopen=On` | Manager грузит .docx с `<Relationship Target="http://169.254.169.254/..." TargetMode="External">` или `file:///...png`, активирует как шаблон счёта, жмёт «PDF» → сервер делает запрос/читает файл, содержимое попадает в PDF | Отключить image loading у reader'а (`setImageLoading(false)`) либо вычищать/запрещать `TargetMode="External"` в `.rels` при `fillPlaceholders()` |
| 4 | ✅ PostgreSQL опубликован на хост с дефолтным паролем в prod-compose (**устранено 2026-10-11, Фаза 0**) | **High** | CWE-1188 / CWE-798 | `docker-compose.prod.yaml:73-75` | `POSTGRES_PASSWORD: ${POSTGRES_PASSWORD:-finance}` + `ports: - "${POSTGRES_PORT:-5432}:5432"` | Деплой «как есть» → БД с финансовой отчётностью доступна снаружи на 5432 с паролем `finance` | Убрать `ports` у db в prod; пароль — только из vault/secret, без дефолта |
| 5 | ✅ Нет rate limiting на `POST /auth/tokens` (brute force) (**устранено 2026-10-11, Фаза 1**) | Medium | CWE-307 | `src/Module/Auth/Api/Middleware/LoginRateLimitMiddleware.php`, миграция `..._create_login_attempts.php` | 5 неудач за 15 минут на пару email+IP → `429` с `Retry-After`; purge — `login-attempts:purge` | Тест: `AuthCest::loginRateLimitedAfterTooManyFailures` | **Реализовано**: per-pair limiter на роуте `auth/token/create` |
| 6 | ✅ SSRF через webhook-канал уведомлений (admin) (**устранено 2026-10-11, Фаза 1**) | Medium | CWE-918 | `src/Shared/Domain/Network/UrlGuard.php`, `NotificationRuleService::assertRecipients`, `WebhookChannel::send` | `UrlGuard::assertSafeExternalUrl` — схема http/https + запрет приватных/резервных/CGNAT/link-local (IPv4+IPv6); create/update правила → 422; вторичная проверка в `send` | Тесты: `UrlGuardTest` (14), `NotificationCest` +2 | **Реализовано**: SSRF-guard на всех webhook-получателях |
| 7 | ✅ SSRF через `base_url` банковского подключения (admin) (**устранено 2026-10-11, Фаза 1**) | Medium | CWE-918 | `BankConnectionService::assertCredentials` (TYPE_URL-поля), `UrlGuard` | Для поля типа `TYPE_URL` — тот же `assertSafeExternalUrl` → 422 при приватном IP/не-URL | Покрыто `UrlGuardTest` (схема `file://` → `rejectsNonHttpScheme`) | **Реализовано**: guard на `TYPE_URL`-полях банковских учётных данных |
| 8 | ✅ Ключ идемпотентности не привязан к пользователю (**устранено 2026-10-11, Фаза 1**) | Medium | CWE-345 / CWE-294 | `IdempotencyMiddleware`, `IdempotencyKey`, миграция `..._change_idempotency_keys_add_user_id.php` | `idempotency_keys.user_id` + unique `(idempotency_key, user_id)`; `begin`/`findByKey` получают `userId` из request-атрибута; replay от чужого пользователя = отдельный record | Тест: `IdempotencyCest::keyIsBoundToUser` | **Реализовано**: владелец-ключ + проверка при replay |
| 9 | ✅ Race condition: двойная выплата ФОТ/планового платежа, отрицательный складской остаток (**устранено 2026-10-11, Фаза 1**) | Medium | CWE-362 | `PayrollService::pay`, `ScheduledPaymentService::markPaid`, `InvoiceService::registerPayment`, `StockService::create/update/delete` | Все три выплаты — DB-транзакция + `findByIdForUpdate`; склад — транзакция + `lockPair` (forUpdate последнего движения пары «товар+склад») | Регрессия: `PayrollCest\|PaymentScheduleCest\|InvoiceCest\|InventoryCest` (172 OK) | **Реализовано**: forUpdate + транзакции на всех горячих путях |
| 15 | ✅ Next.js 16.3.5 — критический CVE (RCE в `next/og`) + SSRF image-optimization (**устранено 2026-10-11, Фаза 1**) | **High** | CWE-94 / CWE-918 | `frontend/package.json` (`"next": "^16.4.0"`), `frontend/bun.lock` | `next` → 16.4.0 (закрывает GHSA-vcvr-r3jv-pc5j + др.), `sharp` → 0.35.x, `serialize-javascript` overrides; FrankenPHP по digest | `make test-frontend` 34 OK; `bun audit` — 0 critical | **Реализовано**: зависимости обновлены, digest закреплён |
| 10 | Роль из `ApprovalRule` не проверяется при решении заявки | Medium | CWE-863 | `src/Module/Approval/Application/Service/ApprovalService.php:30-49` | `approve(int $id, int $approverId, ?string $comment)` — `$rule->getRole()` нигде не сверяется | Правило «согласует только *accountant*» фиксируется в UI/API, но любой пользователь с правом `approval/approve` (admin+accountant) подписывает заявку по любому правилу; документированная в докблоке инвариантность не выполняется | При `approve/reject` загружать последнее сработавшее правило и сверять роль approver'а |
| 11 | Объектная авторизация не покрывает документы (invoice/contract/attachment и др.) | Medium | CWE-639 | `src/Module/Auth/Api/Middleware/AccessControlMiddleware.php:85-117` (`OBJECT_ROUTES` только wallet/budget/project/legal-entity) | Менеджер с префиксом `invoice` имеет доступ к **любому** счёту, даже привязанному к проекту, членом которого он не является — в отличие от транзакций/бюджетов (`allowedProjectIds`) | Менеджер проекта A читает/оплачивает счёт проекта B (`POST /invoices/{id}/payments`) — обход проектной изоляции | Расширить OBJECT_ROUTES/фильтрацию списков по `projectId` для invoice/contract/scheduled-payment |
| 12 | Отсутствуют security-заголовки (CSP, HSTS, X-Frame-Options, X-Content-Type-Options) | Medium | CWE-693 | `frontend/next.config.ts` (секции `headers()` нет), `docker/Caddyfile`, `docker/dev/Caddyfile` (только `encode`) | Ни один слой не ставит заголовков; публичная страница `/approval/{token}` с inline-`<script>` (`resources/templates/approval/view.php:124`) | Clickjacking на странице согласования, MIME-sniffing, отсутствие HSTS при переводе на HTTPS | `headers()` в next.config + `header`-директивы в Caddy; CSP `script-src 'self'` для approval-страницы |
| 13 | CSV formula injection в экспорте для 1С | Medium | CWE-1236 | `src/Module/Export/Application/Service/ExportService.php:139-147` | `escapeCsv` не нейтрализует `= + - @` в начале поля; `counterparty`/`purpose` — пользовательские | Контрагент «`=HYPERLINK(...)» / «`@SUM(...)` → при открытии экспорта в Excel/LibreOffice выполняется формула (credential leakage в URL) | Экранировать префикс `'` (или `"` + `\t`) для значений, начинающихся с `=+-@` |
| 14 | DoS: тело запроса/архив читаются в память до проверки лимита | Medium | CWE-400 | `src/Module/Attachment/.../AttachmentService.php:104-108`, `src/Module/OneC/.../OneCController.php:286-289`, `OfficeTemplateRenderer.php:124-130` | `$contents = (string) $file->getStream();` → потом `if ($size > MAX)`; ZIP распаковывается целиком без лимита на распакованный объём | Загрузка multipart/ZIP-bomb на 24 МБ тело (предел PHP) × параллельные запросы → исчерпание памяти воркера (256M) | Проверять `Content-Length` до чтения; лимитить суммарный распакованный размер ZIP (по аналогии с `zip://` ratio) |
| 15 | Next.js 16.3.5 — критический CVE (RCE в `next/og`) + SSRF image-optimization и др. | **High** | CWE-94 / CWE-918 | `frontend/package.json` (`"next": "^16.3.5"`), `frontend/bun.lock` | `bun audit`: critical GHSA-vcvr-r3jv-pc5j, high GHSA-cjq9-62q9-8jv4, 4 moderate | Эксплуатация зависит от использования `next/og` и image-optimizer; в SPA роутов нет, но пакет в проде | Обновить `next` до ≥16.3.8 (см. §6) |
| 16 | ✅ Демо-учётки и пароли зашиты в репозиторий и сид-команду (**устранено 2026-10-11, Фаза 3**) | Medium | CWE-798 | `src/Console/UserSeedCommand.php:47,56,65`, `README.md:136`, `postman/*` | `'password' => 'secret123'`, `mng123`, `acc123`; Postman-окружение и README их же | Прод-развёртывание с `yii user:seed` (или забытая демо-БД) → вход по `admin@finik.local/secret123` | **Реализовано**: guard `Environment::isProd()` в `UserSeedCommand`/`SeedCommand` → FAILURE; README — «только dev/test» |
| 17 | ✅ Swagger UI и JSON-спецификация публичны (**устранено 2026-10-11, Фаза 3**) | Low | CWE-200 | `AccessControlMiddleware.php:52-53` | `swagger/index`, `swagger/json` в `PUBLIC_ROUTES` (осознанно, для кнопки Authorize) | Полная карта API + примеры тел доступна без аутентификации — ускоряет разведку | **Реализовано**: `docker/Caddyfile` — `@if !env(SWAGGER_PUBLIC)` `{ respond /swagger* 404 }` |
| 18 | ✅ Маршрут без `->name()` проходит авторизацию целиком (**устранено 2026-10-11, Фаза 3**) | Low | CWE-862 | `src/Module/Auth/Api/Middleware/AccessControlMiddleware.php:130` | `if ($routeName === null \|\| in_array($routeName, self::PUBLIC_ROUTES, true))` | Сейчас все 272 роута именованы (проверено), но будущий безымянный роут станет публичным молча | **Реализовано**: инвертировано — `routeName === null` → 500; смоук-тест `RoutesAreNamedTest` (284 = 284) |
| 19 | ✅ Bearer-токен в `localStorage` (**устранено 2026-10-11, задача 3.4**) | Low | CWE-922 | `frontend/src/finik/features/auth/model/auth-store.ts`, `shared/api/http-client.ts` | `window.localStorage.getItem('finik.auth.token')` | Любая XSS (в т.ч. через будущие зависимости) мгновенно крадёт все сессии | **Реализовано**: токен — httpOnly-cookie `finik_auth_token` (SameSite=Strict, Secure в prod), фронт хранит только флаг сессии; CSRF — `CsrfProtectionMiddleware` (Origin + Sec-Fetch-Site) + SameSite; Bearer остаётся для API-клиентов |
| 20 | ✅ Захардкоженный тестовый мастер-ключ шифрования в общем конфиге (**устранено 2026-10-11, Фаза 3**) | Low | CWE-798 | `config/common/di/modules.php:446-451` | `$masterKey = Environment::isTest() ? 'kZLc9uXZzvIfFQlgcIdezWDYZgcco1L9a0JDPR+LNqU=' : '';` — строка попадает в prod-образ | Используется только при `isTest()`, но ключ в коде = компрометация всех test-стендов и риск «скопировать в prod» | **Реализовано**: хардкод убран; `Makefile` `TEST_ENV` передаёт `BANK_CREDENTIALS_MASTER_KEY`; `.env.test.example` в репо, `.env.test` в `.gitignore` |
| 21 | ✅ Экспорт 1С: CDATA без разрыва `]]>` (**устранено 2026-10-11, Фаза 3**) | Low | CWE-91 | `src/Module/OneC/Application/Service/OneCExportService.php:191-195` | `createCDATASection($value)` без замены `]]>` | Контрагент с `]]>` в имени ломает XML для 1С (DoS интеграции, не RCE) | **Реализовано**: `str_replace(']]>', ']]]]><![CDATA[>', $value)`; unit-тест `OneCExportCdataTest` (3 OK) |
| 22 | ✅ `typescript: { ignoreBuildErrors: true }` (**устранено 2026-10-11, Фаза 3**) | Low | CWE-1040? (качество) | `frontend/next.config.ts:13` | Сборка не падает на типовых ошибках | Типовые регрессии могут дойти до прода | **Реализовано**: флаг удалён; `bun run typecheck` 0 ошибок, `bun run build` OK (TypeScript-проверка проходит) |
| 23 | ✅ Prod: вложения хранятся в томе Caddy (`caddy_data:/data`), отдельного volume нет (**устранено 2026-10-11, Фаза 0**) | Low | CWE-552 | `docker-compose.prod.yaml:27-32` | `volumes: runtime:/app/runtime, caddy_data:/data, caddy_config:/config` — `/data/attachments` живёт в томе Caddy | Бэкап/вращение тома Caddy задевает пользовательские файлы; смешение данных | Вернуть `attachment_data`/`document_template_data` volumes в prod-compose |

---

## 5. Детали по ключевым находкам

### #1 Hardcoded webhook-секреты (High)

```php
// config/common/di/modules.php:530-531
$telegramSecret = getenv('TELEGRAM_WEBHOOK_SECRET') ?: 'finik-telegram-secret';
$maxSecret = getenv('MAX_BOT_TOKEN') ?: 'finik-max-secret';
```

```php
// WebhookController.php:199-206
private function checkSecret(...): bool
{
    if ($configured === '') {
        return true;   // пустой секрет = пропуск всех запросов
    }
    $present = trim($request->getHeaderLine($header));
    return $present !== '' && hash_equals($configured, $present);
}
```

Оба роута публичны (`PUBLIC_ROUTES`), а `decide()` вызывает
`$this->approvals->approve($token, null, ...)` — т.е. **принимает решение о
согласовании платежа без какой-либо аутентификации пользователя**. Секреты
значений по умолчанию лежат в репозитории и продублированы в `Makefile`
(`TEST_ENV := ... TELEGRAM_WEBHOOK_SECRET=finik-telegram-secret`), что делает их
де-факто публичными. `.env.example` поставляет пустые значения →
`getenv()` вернёт `''`, `?:` подставит захардкоженный дефолт.

**Исправление:** убрать fallback'и; при незаданном env возвращать из DI
`null`, а контроллер при `null` — `503 Service Unavailable` (webhook отключён).
Значение секрета — из secret-store, в репозитории только имя переменной.

### #2 Токены в plaintext (High)

```php
// AuthService.php:66-73
$token = bin2hex(random_bytes(32));
$this->apiTokenRepository->save(new ApiToken($token, $userId, $expiresAt));
```

```php
// ApiToken.php:36-41
#[Column(type: 'string(128)', unique: true)]
private string $token;
#[Column(type: 'datetime', nullable: true)]
private ?\DateTimeImmutable $expiresAt = null;
```

`findByToken()` сравнивает токен как есть; `expiresAt=null` → бессрочная
сессия. Пароли при этом хешируются корректно (`password_hash(PASSWORD_DEFAULT)`).
**Исправление:** хранить `hash('sha256', $token)` в отдельной колонке, искать по
ней; полный токен показывать только один раз при выдаче; TTL по умолчанию
(например, 90 дней) + эндпоинт отзыва всех токенов пользователя.

### #3 SSRF через PhpWord-шаблоны (High)

```php
// OfficeTemplateRenderer.php:162-166
private function docxToHtml(string $path): string
{
    $phpWord = WordIoFactory::load($path, self::READER_DOCX);  // 'Word2007'
    $writer = new WordHtmlWriter($phpWord);
```

```php
// vendor/phpoffice/phpword/.../Reader/Word2007/AbstractPart.php:513-521
if ($this->hasImageLoading() && null !== $target) {
    if ('External' == $this->getTargetMode($docPart, $rId)) {
        $imageSource = $target;
    } else {
        $imageSource = "zip://{$this->docFile}#{$target}";
```

```php
// vendor/phpoffice/phpword/.../Element/Image.php:441-444
$imageData = @getimagesize($this->source);   // allow_url_fopen=On → http/file
```

`OfficeXmlPlaceholderReplacer::TEXT_PART_PATTERNS` белый список **не включает
`*.rels`**, поэтому внешние связи не вычищаются. Цепочка: manager
(`document-template/*` в его префиксах) загружает .docx → при печати
invoice/contract PDF (`DompdfPdfGenerator::renderCustom`) сервер выполняет
HTTP/файловый запрос и может внедрить содержимое в PDF.

**Исправление (минимум):** после `fillPlaceholders()` удалять/переписывать все
`*.rels` с `TargetMode="External"`; надёжнее — `setImageLoading(false)` перед
чтением (PhpWord 1.4 это поддерживает).

### #4 Postgres наружу с паролем `finance` (High)

```yaml
# docker-compose.prod.yaml:70-75
  db:
    image: postgres:16-alpine
    environment:
      POSTGRES_PASSWORD: ${POSTGRES_PASSWORD:-finance}
    ports:
      - "${POSTGRES_PORT:-5432}:5432"
```

**Исправление:** в prod убрать `ports` у сервиса db, пароль обязателен (падение
компоуза при пустом значении), лучше `secrets:`.

### #8 Ключ идемпотентности без привязки к пользователю (Medium)

```php
// IdempotencyMiddleware.php:91-92
$endpoint = strtoupper($request->getMethod()) . ' ' . $path;
$requestHash = hash('sha256', $endpoint . "\n" . (string) $request->getBody());
```

В таблице `idempotency_keys` колонки `user_id` нет (миграция
`20260927.110000_0_0_default_create_idempotency_keys.php`). Replay-ответ
отдаётся любому предъявителю ключа.

**Исправление:** `user_id` в вес ключа и в WHERE при `findByKey`; при
несовпадении владельца — трактовать как новый ключ или 403.

### #9–#10 Бизнес-логика (Medium)

- `PayrollService::pay()` (строки 239-275): проверка `isPaid()` и создание
  расходной операции без транкзации — двойная выплата при параллельных
  вызовах. `ScheduledPaymentService::markPaid()` — тот же паттерн.
- `ApprovalService::approve()` не сверяет `ApprovalRule::getRole()` —
  заявка может быть подписана ролью, не предусмотренной правилом (вопреки
  комментарию в `ApprovalRequestListener.php:41`). **Исправлено (Фаза 2):**
  `rule_id` добавлен в `approval_requests` (FK), `approve/reject` проверяют
  роль согласующего через `userHasAnyRole`; несоответствие → `403`.

### Положительные наблюдения (для баланса)

- Path traversal в Attachment закрыт: `LocalStorage.php:90-96` —
  `str_contains($relativePath, '..')` + имя на диске `bin2hex(random_bytes(16))`.
- MIME определяется по **содержимому** (`finfo(FILEINFO_MIME_TYPE)->buffer`),
  `text/html` и `image/svg+xml` не в белом списке → XSS через отдачу файла
  невозможен.
- XXE в OneC закрыт (`LIBXML_NONET`, без `NOENT`); эмпирически DOCTYPE-инъекция
  не читает файлы, раздувание ограничено libxml (~500 КБ / глубина 256).
- Dompdf: `setChroot(resources)`, `setIsRemoteEnabled(false)`,
  `setIsPhpEnabled(false)` (`DompdfPdfGenerator.php:244-247`).
- Токен внешнего согласования: `bin2hex(random_bytes(32))` (64 hex = 256 бит),
  TTL 24 ч, одноразовость (`ApprovalToken.php:68,81`, `useToken`).
- Банковские креды: sodium secretbox + случайный nonce, TLS verify on,
  `CURLOPT_FOLLOWLOCATION => false`.
- Job-очередь: payload — JSON (`JsonCodec`), `kind` — whitelist,
  `reserveNext` — `transaction` + `forUpdate()`.
- Секретов в git-истории нет.

---

## 6. Зависимости с CVE

| Пакет | Версия | CVE / GHSA | Суть | Мин. безопасная |
|---|---|---|---|---|
| next | 16.3.5 | **GHSA-vcvr-r3jv-pc5j** (critical) | RCE в `next/og` ImageResponse | ≥16.3.6 |
| next | 16.3.5 | GHSA-cjq9-62q9-8jv4 (high) | SSRF в Image Optimization | ≥16.3.8 |
| next | 16.3.5 | GHSA-f87g-xv8r-7p7x, GHSA-mcj8-r9mp-w47p, GHSA-4jqv-mc3x-m676, GHSA-3w37-wq28-93x7, GHSA-39w2-rjm5-chcv | info disclosure / cache poisoning / Draft Mode leak / dev MCP | ≥16.3.8 |
| sharp | 0.35.4 | GHSA-wq5f-xc86-pv6w (high) | уязвимость librsvg (CVE-2026-96889) | ≥0.35.5 |
| braces | 3.0.3 | GHSA-vfj7-8cjw-p6xm (high) | stack-exhaustion DoS (transitive) | ≥3.0.4 |
| serialize-javascript | 4.0.0 | GHSA-5c6j-r48x-rmvq (high) | RCE (build-цепочка next-pwa/workbox) | ≥3.0.3 (upstream) |
| source-map-js | 1.2.1 | GHSA-68fv-2mgg-jv7q (high) | event-loop DoS | ≥1.2.2 |
| dompdf/dompdf | 3.1.6 | **не удалось проверить** | `composer audit` без сети; версия — последняя ветки 3.1, исторические CVE (path traversal, file oracle) должны быть закрыты, но свежие advisory подтвердить не удалось | проверить онлайн |
| dunglas/frankenphp | тег `1-php8.4` (floating) | **не удалось проверить** | floating-tag — воспроизводимость и свежесть патчей не гарантированы | pin по digest |
| yiisoft/*, cycle/*, symfony/mailer 7.4.19, phpoffice/*, zod, tanstack | — | **не удалось проверить** | нет сети до advisory-базы | прогнать `composer audit`/`bun audit` в CI с сетью |

Источник для фронтовых строк — локальный `bun audit` (2026-10-11).

---

## 7. Что не проверено и почему

- **Динамическое тестирование** (pen-test API, fuzzing) — по условию задачи
  только статический анализ; реальная эксплуатация race-условий (#9) и SSRF
  (#3/#6/#7) не подтверждалась на живом стенде.
- **`composer audit` / trivy / osv-scanner / semgrep** — инструменты либо не
  установлены (trivy, osv-scanner, semgrep), либо не имеют сети до
  advisory-базы (composer). CVE-статус PHP-зависимостей (dompdf, phpword,
  FrankenPHP) не подтверждён.
- **Прод-инфраструктура:** реальные переменные окружения на сервере, настройки
  reverse-proxy/TLS, бэкапы БД, сетевая сегментация — недоступны.
- **Содержимое `.env` на диске** не раскрывалось (только имена переменных);
  известно, что локальные `TELEGRAM_WEBHOOK_SECRET`/`MAX_BOT_TOKEN` пустые.
- **Собственные CVE/адвайзоры Yii3/Cycle** — проверить не удалось (см. выше).
- **Фронтовые тесты/страницы по DOM** — не прогонялись; XSS оценён статически
  (нет синков, рендер через React text-content).
- **Функция `Assistant`** — проверена на инъекции/LLM-вызовы (отсутствуют), но
  бизнес-логику сопоставления не тестировал.

---

## 8. Приоритизированный план remediation

| # | Действие | Риск | Трудоёмкость |
|---|---|---|---|
| 1 | Убрать дефолтные webhook-секреты; при пустом env — отключать `/webhooks/*` (503), не «пропускать» (#1) | Critical | **S** |
| 2 | Хранить API-токены в виде хеша + обязательный TTL + revoke-all (#2) | Critical | **M** |
| 3 | Запретить `TargetMode="External"` в .docx-шаблонах / `setImageLoading(false)` (#3) | Critical | **S** |
| 4 | Prod-compose: убрать публикацию Postgres, убрать дефолтный пароль (#4); вернуть volumes для вложений (#23) | High | **S** |
| 5 | ✅ Обновить `next` ≥16.3.8, `sharp` ≥0.35.5, подтянуть transitive (`braces`, `source-map-js`) (#15); закрепить FrankenPHP по digest | High | **S** |
| 6 | ✅ Rate limiting на `POST /auth/tokens` (+ учёт неудачных попыток) (#5) | Medium | **M** |
| 7 | ✅ Привязать идемпотентность к `user_id` (#8) | Medium | **S** |
| 8 | ✅ Транзакции + `forUpdate` в `PayrollService::pay`, `ScheduledPaymentService::markPaid`, пересчёт остатков под блокировкой (#9) | Medium | **M** |
| 9 | ✅ Валидация URL webhook-канала и `base_url` банка (приватные диапазоны, allowlist) (#6, #7) | Medium | **M** |
| 10 | ✅ Security-заголовки (CSP/HSTS/XFO/XCTO) в Caddy и `next.config.headers()` (#12) | Medium | **M** |
| 11 | ✅ Роль из ApprovalRule при решении (#10) — 403 при несоответствии роли | Medium | **S** |
| 12 | ✅ Объектная изоляция документов по проектам (#11) — Invoice/Contract/ScheduledPayment фильтр + 403 | Medium | **M** |
| 13 | ✅ CSV formula injection (#13) — нейтрализация `=`, `+`, `-`, `@` в `ExportService::escapeCsv()` | Medium | **S** |
| 14 | ✅ DoS-лимиты тела/ZIP (#14) — Content-Length до чтения, лимит распакованного объёма | Medium | **S** |
| 15 | ✅ Демо-учётки: guard `isProd()` в seed-командах (#16) | Medium | **S** |
| 16 | ✅ Swagger в prod: `@if !env(SWAGGER_PUBLIC)` `{ respond /swagger* 404 }` (#17) | Low | **S** |
| 17 | ✅ Безымянные роуты: `routeName === null` → 500 + смоук-тест (#18) | Low | **S** |
| 18 | ✅ Тестовый мастер-ключ: убрать хардкод, env-источник (#20) | Low | **S** |
| 19 | ✅ OneC CDATA: экранирование `]]>` (#21) | Low | **S** |
| 20 | ✅ `ignoreBuildErrors` удалён (#22) | Low | **S** |

| 21 | ✅ Токен в httpOnly-cookie + CSRF (#19, задача 3.4) | Low | **M** |

Все находки аудита устранены.

---

*Аудит выполнен статически по состоянию рабочей копии от 2026-10-11. Все находки
подтверждены файлом, строкой и цитатой; ничего из перечисленного не является
предположением без источника.*
