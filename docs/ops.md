# Ops

## Docker
- `make up` / `make down` / `make clear` — контейнеры `app` (FrankenPHP),
  `db` (PostgreSQL 16), `frontend` (Next.js/Bun).
- `make build` — **после правки `docker/Dockerfile` или `docker/Caddyfile`**
  (файлы копируются в образ; dev-Caddyfile watch не всегда перезапускает).
- Порты: backend `http://localhost:8080`, frontend `http://localhost` (80),
  PostgreSQL — на хосте (`5432`), Swagger — на входном порту (`/swagger`).
- Прод: `docker-compose.prod.yaml` — Postgres без проброса порта,
  обязательный `POSTGRES_PASSWORD`, volumes `attachment_data`/
  `document_template_data`/`caddy_*` отделены от системного `/data`.
- `.dockerignore` — `*` + whitelist. Новый каталог под `docker/` требует
  строки `!<путь>` (иначе `docker build` падает с `lstat ... no such file`).
- TLS Russian Trusted Root CA — `docker/ca/*.crt`, whitelist в `.dockerignore`,
  копируется в стадии `base`. Без него `api.modulbank.ru` даёт
  `self-signed certificate in certificate chain` (502).

## Переменные окружения (`.env`, копия `.env.example`)
| Переменная | Назначение |
|---|---|
| `APP_ENV`, `APP_DEBUG` | Окружение |
| `APP_PUBLIC_BASE_URL` | Публичный URL Finik (например `https://crm.svetona.com`) для webhook Wazzup/UIS и ссылок; пробрасывается в `app`/`migrate` из stack/`.env`. Публичный путь `/wazzup/webhook/*` проксирует фронтенд Next.js (`FINIK_API_URL`) |
| `DB_HOST`, `POSTGRES_DB/USER/PASSWORD` | БД |
| `APP_PORT=8080`, `POSTGRES_PORT=5432`, `FRONTEND_PORT=80` | Порты |
| `MAX_REQUESTS` | Максимум запросов воркера FrankenPHP |
| `CREDENTIALS_MASTER_KEY` | Master key (base64 32B) для SecretBox (Bank, Bot, CRM, UIS, DaData, Imbox, Wazzup); deprecated fallback — `BANK_CREDENTIALS_MASTER_KEY` |
| `WAZZUP_API_KEY` | Fallback API-ключа Wazzup24, если ключ не сохранён в настройках (основное хранение — SecretBox) |
| `WAZZUP_WEBHOOK_SECRET` | Fallback секрета webhook Wazzup, если он не сгенерирован в настройках |
| `ATTACHMENT_STORAGE_PATH` | Корень хранилища вложений (дефолт `/data/attachments`) |
| `IMBOX_ATTACHMENT_STORAGE_PATH` | Корень хранилища вложений Imbox (дефолт `/data/attachments/imbox`) |
| `IMBOX_ATTACHMENT_MAX_SIZE` | Максимальный размер скачиваемого вложения Imbox в байтах (дефолт 50 МБ) |
| `IMPORT_STORAGE_PATH` | Корень стейджа импорта (дефолт `/data/imports`) |
| `API_TOKEN_TTL_DAYS` | TTL API-токенов (дефолт 30, `0` — бессрочные) |
| `SWAGGER_PUBLIC` | `1` — показать Swagger в проде (иначе 404) |
| `TELEGRAM_WEBHOOK_SECRET`, `MAX_BOT_TOKEN` | Секреты webhook-ов |
| `PRODUCTION_CALENDAR_TOKEN` | Токен платного источника production-calendar.ru (пусто — источник пропускается); альтернатива — настройка `payroll.calendar.production_calendar_token` |
| `FINIK_API_URL`, `NEXT_PUBLIC_API_URL` | URL бэкенда для фронта |
| `SUPERVISOR_RPC_URL` | XML-RPC endpoint Supervisor (дефолт `http://127.0.0.1:9001/RPC2`) для вкладки «Аудит → Supervisor» |
| `SUPERVISOR_RPC_USER`, `SUPERVISOR_RPC_PASS` | Basic-auth для Supervisor XML-RPC, если включён `[inet_http_server]` |
| `SUPERVISOR_ACTIVITY_LOG` | Путь к activity-логу supervisord при fallback без RPC (дефолт `/var/log/supervisor/supervisord.log`) |
| `SUPERVISOR_CHILDLOG_DIR` | Каталог stdout/stderr-логов дочерних процессов при fallback без RPC (дефолт `/var/log/supervisor`) |

Генерация master key: `docker compose exec app php yii bank:credentials:generate-key`,
результат — в `CREDENTIALS_MASTER_KEY` в `.env`. **Хардкода в коде нет**; тестовый ключ — только в `Makefile` `TEST_ENV`.

## Supervisor: вкладка аудита и RPC

Страница `#/audit?tab=supervisor` (право `audit/supervisor-view`, только admin)
показывает процессы supervisord и читает activity-лог и stdout/stderr-логи
процессов по запросу, не сохраняя их в БД. Приоритетный источник —
Supervisor XML-RPC (`getAllProcessInfo`, `readLog`,
`readProcessStdoutLog`/`readProcessStderrLog`); при недоступности RPC
используется файловый fallback по путям из `getAllProcessInfo()` и env
`SUPERVISOR_ACTIVITY_LOG`/`SUPERVISOR_CHILDLOG_DIR`.

На хосте с supervisord добавьте в `/etc/supervisor/conf.d/` секцию
`[inet_http_server]` с `port=...`, `username=...`, `password=...` (порт не
публиковать наружу; доступ только из доверенной сети/контейнера) и выполните
`supervisorctl reread && supervisorctl update`. В контейнере `app` задайте
`SUPERVISOR_RPC_URL`, `SUPERVISOR_RPC_USER`, `SUPERVISOR_RPC_PASS`; для
доступа к RPC на хосте из Docker добавьте
`extra_hosts: ["host.docker.internal:host-gateway"]` и firewall-правило,
разрешающее порт только сети контейнеров. Если RPC не используется,
смонтируйте каталог логов в контейнер и задайте пути через env. При
недоступности обоих источников API возвращает `503`.

## Внешние источники производственного календаря
Загрузка календаря (`GET /payroll/calendars/{year}/source-preview`, `POST
/payroll/calendars/{year}/sync`) идёт по приоритету:
1. **xmlcalendar.ru** — официальный XML `data/ru/{year}/calendar.xml` (основной);
2. **isdayoff.ru** — резервный текстовый API (`year`, `pre=1`, `holiday=1`);
3. **production-calendar.ru** (v2 API) — только если задан токен:
   `PRODUCTION_CALENDAR_TOKEN` в окружении или настройка
   `payroll.calendar.production_calendar_token` в таблице `settings`.
   Без токена источник молча пропускается.

Сбой источника логируется (`LoggerInterface`), оркестратор переходит к
следующему. Ответы кешируются в `payroll_calendar_external_cache`: прошлые
годы бессрочно (`expires_at = null`), текущий и будущие годы — 30 дней,
прогноз — 7 дней; `force=1`/`force: true` обходит кеш. Если официальные
источники недоступны для будущего года, формируется прогноз по ТК РФ
(Пн–Пт 8 ч, Сб–Вс выходные, фиксированные праздники, без переносов) с
`forecast=true` и предупреждением; для не-будущих лет возвращается `503
calendar_source_unavailable`. Ручные правки при sync сохраняются по
умолчанию (перезапись — `overwriteOverrides=true`). В `APP_ENV=test`
адаптеры подменяются управляемой заглушкой `ProductionCalendarSourceStub`
(файл `tests/_output/production-calendar-stub.json`), реальные сетевые
запросы в тестах не выполняются. Токен не логируется; в ответах источник
показывается как `xmlcalendar.ru` / `isdayoff.ru` / `production-calendar.ru` /
`forecast`.

## Консоль
```bash
make yii <command>                                        # внутри app
docker compose exec app sh -c 'cd /app && php ./yii <command>'
```

### Команды по модулям (неполный список)
| Модуль | Команды |
|---|---|
| Auth | `admin:sync`, `user:create`, `user:seed`, `login-attempts:purge` |
| Settings | `db:purge --force` (полная очистка БД, сохраняет первого администратора) |
| RBAC | `admin:sync`, `rbac:sync` |
| Modules | `module:list`, `module:enable <key>`, `module:disable <key>`, `module:sync` (также входит в `admin:sync`), `module:doctor [--strict]` |
| Migrations | `migrate:up/down/create/list/generate` |
| Сиды | `db:seed`, `db:seed-perf --count=N --days=M [--clear]` |
| Wallet | — |
| Bank | `bank:credentials:generate-key`, `bank:connections:list`, `bank:statement:sync`, `bank:correspondent:sync`, `bank:webhook:secret` |
| Currency | `currency:import-cbr [date]`, `currency:seed [from] [to] [--step=7]`, `currency:rates:clear` |
| FixedAsset | `asset:depreciate [--as-of=]`, `asset:clear` |
| Payroll | `payroll:clear` |
| Inventory | `inventory:clear` |
| Counterparty | `counterparty:sync`, `counterparty:clear`, `sber:sync` |
| Recurring | `recurring:run [--as-of=]`, `recurring:list` |
| Notification | `notification:process [--limit=100]`, `notification:scan [--as-of=] [--contract-days=30] [--skip-balances]` |
| Report | `forecast:scan [--from=][--horizon=][--wallet=]`, `anomaly:scan [--from=][--to=][--k=][--category=]` |
| Vat | `vat:retro-analyze [--from=][--to=]` |
| Idempotency | `idempotency:purge` |
| Job | `queue:listen`, `queue:run <id>`, `queue:purge [--older-than=30]` |
| Import | `import:purge --days=N` |
| OneC | — |
| Bot | `bot:webhook:setup|delete|secret {provider}`, `bot:updates:purge [--days=30]` |
| CRM | `crm:webhook:generate <provider> [secret] [--show] [--clear]`, `crm:event:replay <id>` |
| PaymentExecution | `payment:status:poll` |

> `db:purge --force` — необратимая полная очистка БД: удаляет все бизнес-данные
> и пользователей, кроме первого администратора, сохраняя миграции и RBAC.
> Перед запуском сделайте backup. В production использовать только при
> необходимости полного сброса.

## Миграции
- **Схема БД управляется только миграциями.** SyncTables убран из
  schema-providers.
- Базовые production-справочники (например, 19 правил `tax_calendar_rules`
  из `TaxCalendarRuleDefaults` и 13 валют `currencies` из `CurrencyDefaults`)
  заполняются идемпотентной миграцией, а не только dev/test-сидом `db:seed`;
  иначе свежий production-инстанс получает пустой справочник, а создание
  сделок и импорт курсов ЦБ РФ не находят базовую валюту.
- Рабочие миграции лежат по модулям:
  - модули основного репозитория — `src/Module/<Module>/Migration/<Ymd.His>_<chunk>_<name>.php`;
  - build-time пакеты — `modules/backend/<Module>/migrations/<Ymd.His>_<chunk>_<name>.php`.
  Корневой `migrations/` — только staging для `migrate:create`; правила
  именования и переноса — в `migrations/README.md`.
- Cycle обходит `vendorDirectories` из `config/common/params.php`
  (абсолютные пути, резолв alias не поддерживается) и сортирует миграции по
  timestamp в имени файла. Каталоги пакетов добавляет
  `config/migrations.generated.php` (его создаёт `bin/finik-modules generate`).
  Порядок должен учитывать FK: родительская таблица создаётся раньше
  ссылающейся.
- Один модуль — один `create`-файл. Исключение — `Transaction`: два файла,
  потому что цикл `Inventory → Payroll → Transaction` нельзя создать одним
  проходом.
- Workflow:
  ```bash
  # 1. Изменить сущности
  # 2. Создать миграцию (файл появится в migrations/)
  php ./yii migrate:create add_something
  # 3. Перенести файл в src/Module/<Module>/Migration/ (или в
  #    modules/backend/<Module>/migrations/ для пакета), поправить
  #    namespace/класс и timestamp; для нового каталога — config:rebuild
  # 4. Применить
  php ./yii migrate:up --no-interaction
  ```
- `migrate:generate` тоже пишет в корневой `migrations/`; сгенерированный
  файл нужно перенести в модуль и вручную проверить FK/индексы.
- `migrate:list`, `migrate:down` (по одной миграции), `migrate:create`.
- `/ready` считает `*.php` во всех каталогах модулей (включая
  `modules/backend/*/migrations` из `config/migrations.generated.php`) плюс
  корневой `migrations/`; `applied`/`total` должны совпадать.
- Проверка схемы: `php ./yii cycle:schema` (с двоеточием).
- `php ./yii config:rebuild` / `composer yii-config-rebuild` — после правки
  `config/configuration.php` или добавления нового каталога `Migration/`
  (пересобрать merge plan).

### ГРАБЛИ `migrate:generate`
| Грабля | Решение |
|---|---|
| `unique: true` в `addColumn` | Не создаёт индекс — добавлять явно через `->addIndex([...], ['name'=>'...', 'unique'=>true])` |
| FK/индексы без ORM-описания | Не переносятся — вносить в миграцию руками |
| `CURRENT_TIMESTAMP` в `created_at` | Шум для ручных таблиц — не применять сгенерированное слепо |
| `varchar` расширяется до 255 | То же — не применять слепо |
| Опции FK `'onDelete'`/`'onUpdate'` | **Игнорируются.** Правильно: `'delete' => 'CASCADE'` / `'update' => 'CASCADE'` |
| Ссылка на `wallets` | Таблица называется `wallet` (единственное число) |
| Пустой `->create()` в `down()` | Даёт невалидный SQL — дропать/пересоздавать иначе |
| `alterForeignKey` | Сохраняет имя ключа |

## FrankenPHP (worker mode)
- Точка входа — `worker.php`; `docker/Caddyfile` (prod) и `docker/dev/Caddyfile`
  (dev, + `watch /app/**/*.php` для автоперезагрузки).
- `MAX_REQUESTS` — максимум запросов воркера.
- Воркер держит DI-сервисы между запросами:
  - **Кэш курсов в `ReportService` нельзя хранить в свойстве** — переживает
    запрос, отчёты показывают курс чужой даты. Кэш локальный: `$rateCache = []`,
    по ссылке в `toBase`/`resolvedRate`/`walletHistoricalCostAsOf`/`buildArAp`.
  - **`refreshHeap()`** в местах, где ORM-объекты могли устареть между
    запросами (уведомления).
- При высокой нагрузке (load average > 10) воркер не успевает инициализировать
  DI за 30 c → `failed to initialize workers: ... has not reached
  frankenphp_handle_request()` и краш-луп. Лечение:
  `docker compose stop app && sleep 20 && docker compose up -d app`, ожидание 30–60 c.
- Прод-стадия собирается из `base` — без xdebug.

## Xdebug
- `install-php-extensions xdebug` падает — PECL-зеркало `pecl.php.net`
  недоступно из этой среды. Собирать из исходников GitHub:
  `ARG XDEBUG_VERSION=3.5.3`, dev-стадия.
- В образе `xdebug.mode=off`, `XDEBUG_MODE=coverage` прокидывается только в
  контейнер прогона — обычные прогоны не замедляются (замер: NotificationCest
  52.7 c с xdebug против 57 c без).
- Prod-стадия — из `base`, **без xdebug**.

## Производительность
- Баланс кошелька — SQL-агрегат через Cycle DBAL
  (`sumSignedByWallet(InPeriod)`, `COALESCE(SUM(...))`). Замер на 60k операций
  (2026-10-10): баланс кошелька на 20k транзакций — ~15 мс SQL / 35–43 мс HTTP,
  Bitmap Index Scan. **Снапшоты не вводить**, пока тайминги в норме (<50 мс на 60k).
- Индексы (миграция `20260925.120000`): `transactions (date,type)`,
  `(wallet_id,date)`, `(category_id,date)`, `(counterparty_id,date)`,
  `(transfer_group_id)`; `invoices (status,due_at)`, `(counterparty_id,status)`;
  `scheduled_payments (due_date,status)`. `audit_logs (entity_type,entity_id,created_at)`,
  `(user_id,created_at)`, `recurring_rules (next_run_at,is_active)` — в более ранних миграциях.
- Отчёты на ~60k операций переведены на SQL-агрегацию (Task 1, 2026-10-06) —
  тайминги: `income-statement` ~1.0 s (было 500 memory exhausted ~2.1 s),
  `vat` ~0.06 s, `payment-calendar` ~0.04 s, `balance-sheet` ~0.7 s.

## Health / monitoring
- `GET /health` — liveness (БД + timestamp), публичный.
- `GET /ready` — readiness (БД + применённые миграции, `applied`/`total`/`latest`),
  `503` при неприменённых миграциях.
- `EXPLAIN ANALYZE` — через `psql` в контейнере `db`.

## Безопасность (см. REPORT.md)
Полный отчёт — `REPORT.md` (23 находки, все закрыты).
- **Фаза 0 (#1–#4, #23):** webhook-секреты без дефолтов (пустой env → 503),
  API-токены sha256 + TTL + revoke-all при смене пароля, docx-SSRF (вычистка
  `TargetMode="External"` из `.rels`), prod-compose (Postgres без проброса
  порта, обязательный `POSTGRES_PASSWORD`, volumes для вложений).
- **Фаза 1 (#5–#9, #15):** rate limit логина (`LoginRateLimitMiddleware`,
  5 неудач/15 мин → 429, таблица `login_attempts`), идемпотентность привязана
  к `user_id`, транзакции + `findByIdForUpdate` в `PayrollService::pay`/
  `ScheduledPaymentService::markPaid`/`InvoiceService::registerPayment`,
  `UrlGuard` (SSRF), `next` 16.4.0.
- **Фаза 2 (#10–#14):** роль из `ApprovalRule` при approve/reject (403),
  объектная изоляция документов по проектам, security-заголовки (CSP/HSTS/XFO/XCTO),
  CSV formula injection (`ExportService::escapeCsv()`), DoS-лимиты
  (Content-Length до чтения, лимит распакованного ZIP).
- **Фаза 3 (#16–#18, #20–#22):** guard `Environment::isProd()` в seed-командах,
  Swagger скрыт в проде (`SWAGGER_PUBLIC`), безымянные роуты → 500
  (`RoutesAreNamedTest`), убран хардкод тестового мастер-ключа банка
  (`Makefile` `TEST_ENV`), CDATA-экранирование `]]>` в `OneCExportService::text()`,
  удалён `typescript.ignoreBuildErrors`.
- **Задача 3.4 (REPORT #19):** httpOnly-cookie + CSRF (`CsrfProtectionMiddleware`).
  Порядок middleware: CSRF → Authentication → AccessControl. JS не хранит
  токен — только флаг `sessionActive` в localStorage.

## Swagger в проде
- `@if !env(SWAGGER_PUBLIC)` `{ respond /swagger* 404 }` в `docker/Caddyfile`.
- Передать `SWAGGER_PUBLIC=1` в окружение Caddy, если Swagger нужен в проде.
- Проверка количества путей:
  ```bash
  curl -s -o /tmp/spec.json -w 'HTTP %{http_code}\n' http://localhost:8080/swagger/json-url
  python3 -c "
  import json
  d = json.load(open('/tmp/spec.json', encoding='utf-8'))
  ops = [(p, m) for p, item in d['paths'].items() for m in item if m in ('get','post','patch','delete','put')]
  bad = [(p, m) for p, m in ops if 'responses' not in d['paths'][p][m]]
  print('путей:', len(d['paths']), '| операций:', len(ops), '| без responses:', len(bad), bad)"
  ```
- Поиск операций без `responses` — **по самой спецификации**, не grep по
  исходникам (атрибуты многострочные).

## Покрытие
- `make coverage` (alias `test-coverage`) — Unit + Xdebug, HTML в
  `tests/_output/coverage/index.html`, сводка `tests/_output/coverage.txt`.
- HTTP/c3-покрытие Api-сьюта **не настроено** — `codecoverage.serialized`
  не создаётся (сервер под тестом — отдельный процесс).
- Baseline Unit (06.10.2026): 6.69% строк (1311/19594), 5.64% классов,
  9.66% методов.

## Деплой (образы)
Стенд обновляется пересозданием контейнеров из готовых образов. Исходники в
runtime-контейнеры не монтируются: `/opt/finik:/app` и `./frontend:/app`
перекрывают содержимое образов, поэтому обновление тега ничего не меняет.
Production backend собирается из `docker/Dockerfile.prod`; `docker/Dockerfile`
остаётся dev-образом (Debian + Xdebug).

Production-образ собирается на публичном FrankenPHP (digest закреплён);
PHP-расширения `intl`, `gd`, `pgsql`, `zip` и `opcache` компилируются в
отдельной стадии `php-ext-builder` того же Dockerfile, поэтому внешний
донорский образ и предварительная публикация `finikerp-app` не требуются.

1. CI `.github/workflows/publish-images.yml` собирает и публикует
   `ghcr.io/zloizaya/finikerp-app` и
   `ghcr.io/zloizaya/finikerp-frontend` с тегами `latest` и SHA коммита.
   Workflow запускается только на push в `main` (после ручного merge
   `dev -> main`) или вручную из `main`; использует GitHub Actions Buildx и
   `GITHUB_TOKEN` с правом `packages: write`. Отдельных секретов не требуется.
2. Локальная сборка/пуш: `make prod-build`, `make prod-push`. Для пуша в GHCR
   нужен `docker login ghcr.io` с GitHub PAT (scope `write:packages`); для
   скачивания опубликованных публичных образов авторизация не нужна.
3. Готовый стек для Portainer + NPM — `docker-compose.portainer.yaml`
   (внешняя сеть `npm-net`, без bind-mount исходников).
4. Прод-compose: `make prod-up` (pull + up) или в Portainer — Update the stack
   с включённым Re-pull image.
5. Миграции: сервис `migrate` выполняет `migrate:up --no-interaction` до
   старта `app`; вручную — `docker compose exec app php /app/yii migrate:up --no-interaction`.
6. `admin:sync`, `user:seed` — **только в dev/test** (в проде guard
   `Environment::isProd()` → FAILURE).
7. Healthcheck: `curl http://<host>:8080/health`, `/ready`.

Frontend-образ собирается с `--build-arg FINIK_API_URL=http://app:80`:
`next.config.ts` фиксирует rewrites на этапе сборки, поэтому смена только
runtime-env не перенаправит API.

`latest` — изменяемый тег. Для воспроизводимого деплоя и отката используйте
`IMAGE_TAG`/`FRONTEND_IMAGE_TAG` с SHA коммита.

GHCR не имеет ограничений на размер blob-запросов прежнего реестра:
Buildx пушит образы стандартными слоями без Kaniko и чанкового пушера.
Пакеты `finikerp-app` и `finikerp-frontend` публикуются как public, чтобы
production-стенды могли делать `docker pull` без авторизации; при первом
создании пакета visibility при необходимости переключается в GitHub →
Packages → Package settings → Change visibility → Public. Крупные CJK-шрифты
mPDF (`Sun-ExtA/B`) по-прежнему вынесены в отдельные слои для ускорения
обновлений.

## ГРАБЛИ окружения
| Грабля | Решение |
|---|---|
| `install-php-extensions xdebug` падает | Собирать из исходников GitHub (`ARG XDEBUG_VERSION`) |
| `.dockerignore` с `*` и новый каталог | Добавить `!<путь>` в whitelist |
| TLS Russian Trusted Root CA | `docker/ca/*.crt` + whitelist + `make build` |
| `CREDENTIALS_MASTER_KEY` в dev | `bank:credentials:generate-key` + `.env` |
| Docker Desktop 4 vCPU / 3 ГБ RAM | Перед тестами `docker compose stop app frontend` |
| Долгий прогон через `nohup &` | `docker compose run -d --name <n>` + `docker logs` |
| Прогресс по логу | `grep -c '✔'`, не `cat -v` (UTF-8) |
| Прерванная сборка фронта | `.next.stale-rootfiles/` от root — `.next*/` в `.gitignore` и eslint ignores |
| `composer yii-config-rebuild` перегенерирует aliases | `config/common/aliases.php` может потерять `@messages` — при чистом diff откатить `git checkout` |
| Modulbank песочница регенерирует id | Повторный `sync` дублирует — чистить psql в `db` (FK мешает API-удалению) |