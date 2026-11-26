# Testing

## Что где
- **Api (functional)** — `tests/Api/*Cest.php`. Codeception + REST-модуль,
  поднимает `composer serve` (встроенный PHP-сервер на `yii serve`) на 8080,
  в `_before` логинит admin через Helper `Auth` и ставит Bearer/cookie.
- **Unit** — `tests/Unit/**`. Codeception `Codeception\Test\Unit`,
  `$this->assert*` / `self::assert*` работают.
- **Functional (общий)** — `tests/Functional/*Cest.php` (смоук главной).
- **Frontend** — Vitest (`frontend/src/**/*.test.tsx`), Playwright (`frontend/e2e/*.spec.ts`).

## Запуск
```bash
# Backend Api (ПЕРЕД — остановить app/frontend, см. ниже)
make test -- Api <Cest>                    # один цест
make test -- Api "--filter" 'A\|B'         # несколько (кавычки обязательны!)
make test -- Api --filter Recurring        # одиночный фильтр

# Unit
make codecept -- run Unit
make codecept -- run Unit --filter Vat

# Покрытие
make coverage                              # Unit + Xdebug, HTML в tests/_output/coverage/
make coverage -- Unit --filter Vat

# Frontend
make test-frontend                         # Vitest
make test-e2e                              # Playwright в контейнере
E2E_BASE_URL=http://127.0.0.1:3112 bun run test:e2e   # на хосте против сборки
```

## ГРАБЛЯ: `make test -- Api A|B`
Makefile подставляет `CLI_ARGS` без кавычек, пайп съедается шеллом
(`/bin/sh: 1: AuthCest: not found`). Рабочий вариант:
```bash
make test -- Api "--filter" 'UsersCest\|AuthCest'
```

## ГРАБЛЯ: 4 vCPU / 3 ГБ RAM
Docker Desktop здесь — одна LinuxKit-VM. При работающих `app` (FrankenPHP) и
`frontend` (bun + Next.js) API-сьют даёт ложные падения:
- `cURL error 28` (простые POST уходят в 30+ c при реальных 0,13 с)
- `cURL error 7` (RunProcess не успел поднять `yii serve` за `sleep`)

**Перед прогоном backend-тестов:**
```bash
docker compose stop app frontend
```
После — `load average` падает с ~9 до ~3, сьют проходит чисто. Тесты поднимают
**свой** `composer serve`.

## ГРАБЛЯ: общая тестовая БД
**Все API-цесты делят одну БД `finance`.** Failed-прогоны оставляют сирот
(транзакции ломают ReportCest income statement без фильтра кошелька;
роли/пользователи дают 409 на create; правила авторазнесения перебивают
чужие сценарии; курсы валют ломают валютные отчёты).

Правила изоляции:
- Тест, полагающийся на **отсутствие** данных (правил, курсов, контрагентов),
  обязан сам их вычистить в `_before`/`_after`.
- Свои сценарии — на **своей** категории/кошельке/периоде с уникальным
  префиксом (`bin2hex(random_bytes(6))`).
- Пустые периоды — 2019/2020 год (свободен от демо-данных; демо-база курсов
  начинается с мая текущего года минус 5 месяцев).
- После прогона восстанавливать сиды: `make yii db:seed` (+ `counterparty:clear`
  чистит контрагентов — сиды пересоздать).

## Изоляция тестов на общей БД (сводка)
- Тест, полагающийся на **отсутствие** правил согласования, обязан сам
  вызывать `clearRules($I, $entityType)` — правила остаются от упавших прогонов.
- Тест `Categorization` ищет **подстроку** (`mb_stripos`), значения правил
  должны быть уникальными на прогон (`bin2hex(random_bytes(4))`).
- `entityType` в Approval зафиксирован (`invoice`), правила чистятся явно —
  случайный `entityType()` падал при наследии.
- Валютные тесты: `CurrencyCest`/`MultiCurrencyCest` вызывают
  `yii currency:rates:clear` (удаляет **все** курсы, включая сидовые).
  При `shuffle: true` это «обнуляет» базу для чужих сценариев — после чистки
  `tests/Support/Helper/DemoRateBaseline::restore($I)`.
- Сценарии «нет курса» — периоды **раньше демо-базы** (год ≤ 2025).
  `MultiCurrencyCest::reportWarnsWhenRateUnavailable` — 2020-01.
- `ForecastCest` ставит тестовый курс **на сегодня** (upsert перекрывает сид).
- Сироты от failed-прогонов ролей/пользователей чистить через
  `DELETE /rbac/roles/{name}` + `DELETE /users`.
- После тестовых прогонов `yii db:seed` восстанавливает контрагентов
  (сиды **удаляются** `counterparty:clear` в `_after` некоторых цестов).

## ГРАБЛЯ: `shuffle: true`
`codeception.yml` включает `shuffle: true` — порядок тестов **случайный**,
набор правил/уведомлений/курсов в общей БД накапливается между прогонами.
Не полагаться на «отсутствие» чего-либо без явной очистки.

## ГРАБЛЯ: логин ставит httpOnly-cookie
После `Auth`-хелпера (`_before` логинит admin) Guzzle-джар держит cookie.
`deleteHeader('Authorization')` **больше не деаутентифицирует** — джар
прикладывает cookie. В `tests/Support/Helper/Auth.php` после логина:
```php
$this->getModule('PhpBrowser')->client->getCookieJar()->clear();
```
`resetCookie()` не подходит — Symfony сравнивает домен точно, а stored-cookie
домен = хост URI. Все логины в тестах — только через хелпер.

## ГРАБЛЯ: `update_id` в Telegram-фикстурах
Канонический `update_id` строится как `crc32(text)` — два webhook-а с
одинаковым текстом («−5000 …» в двух разных тестах) дадут одинаковый
`update_id` и **сломают дедупликацией** все остальные тесты. В
`BotCest::telegramPayload()` — счётчик `$this->updateSeq` (`'u' . ++$this->updateSeq`).
MAX-фикстура использует фиксированный `event_id` — употребляется один раз.

## ГРАБЛЯ: cookie в тестах
Логин ставит httpOnly-cookie; Guzzle-джар Codeception прикладывает её к
запросам внутри теста — `deleteHeader('Authorization')` больше не
деаутентифицирует. В `tests/Support/Helper/Auth.php` — `clearCookies()`
(чистит `getCookieJar()`); `_before` вызывает после логина.

## ГРАБЛЯ: `seeResponseCodeIs()` только int
Массив кодов → TypeError. `grabResponse()` возвращает строку тела, не объект.
`grabHttpHeader('Set-Cookie', false)` — массив, склеивать `implode`.
`grabDataFromResponseByJsonPath('$.data.status')` — значение в одноэлементном
массиве, разворачивать.

## ГРАБЛЯ: долгий прогон
`nohup docker compose run ... &` **не переживает** завершение родительской
оболочки — контейнер с `--rm` исчезает, лог обрывается без итогов. Для
прогонов >30 мин:
```bash
docker compose run -d --name finik-fullsuite <...>
docker logs -f finik-fullsuite
docker logs finik-fullsuite | grep -c '✔'   # прогресс (не cat -v — ломает UTF-8)
```
Признак гибели: лог перестал расти, процессов `codecept` в `ps` нет.

## ГРАБЛЯ: opcache в долгом прогоне
`RunProcess` поднимает `composer serve` один раз на весь сьют (~1.5 ч). Если
править `src/` по ходу — новый код может не подхватиться, тесты продолжат
видеть старое поведение. После правки — перезапустить контейнер прогона.

## Фейковые репозитории в Unit
При добавлении метода в интерфейс — обновить **все** фейки (анонимные
классы в `TaxServiceSimpleTest`, `AutoCategorizationServiceTest`,
`AccrualIncomeStatementTest`, `BankStatementMappingServiceTest`,
`CustomerAnalyticsCalculatorTest` и т.п.), иначе PHP fatal «abstract method
not implemented» роняет **весь** Unit-сьют.

## Cest-грабли (Codeception 5)
- `$this->assert*` в Cest-классе **нет** — `PHPUnit\Framework\Assert::assert*`.
- `seeResponseCodeIs([...])` — только `int` (массив → TypeError).
- `grabResponse()` возвращает **строку** тела, не объект ответа.
- `grabDataFromResponseByJsonPath('$.data.status')` — значение в
  одноэлементном массиве, разворачивать.
- `seeResponseContainsJson` ищет подмножество рекурсивно, но если ключ есть
  на верхнем уровне с другим значением (`status`) — оборачивать в `['data' => [...]]`.
- `seeHttpHeader()` проверяет **ответ**, не запрос.
- Хелперы нельзя называть как тесты (двойное объявление метода).
- `['a'=>1] + $extra` отдаёт приоритет **левому** операнду — использовать `array_merge`.
- `grabHttpHeader('Set-Cookie', false)` возвращает массив — `implode`.

## Покрытие
- **Unit** — `make coverage` (Xdebug, `XDEBUG_MODE=coverage` только в контейнер
  прогона). HTML → `tests/_output/coverage/index.html`, сводка →
  `tests/_output/coverage.txt`. Baseline Unit (06.10.2026): 6.69% строк
  (1311/19594), 5.64% классов, 9.66% методов.
- **HTTP/c3-покрытие Api-сьюта НЕ настроено** — c3 требует
  `APP_C3=1 composer serve` + корректный c3tmp; `codecoverage.serialized`
  не создаётся (сервер под тестом — отдельный процесс). Api гоняется без покрытия.
- Xdebug собирается из исходников GitHub (`docker/Dockerfile`,
  dev-стадия, `ARG XDEBUG_VERSION=3.5.3`) — `install-php-extensions xdebug`
  падает (PECL-зеркало недоступно). В образе `xdebug.mode=off`,
  обычные прогоны не замедляются. Prod-стадия — без xdebug.

## Тестовая БД: подготовка
- `tests/prepare-db.sh` — сброс + миграции + сиды + `admin:sync` +
  `user:seed`. Полагается на демо-курс USD→RUB от `db:seed`
  (`SeedCommand::seedCurrencyRatesForHistory`, 10-е число за 5 месяцев назад).
- `tests/Support/Helper/DemoRateBaseline::restore($I)` — после глобальной
  чистки курсов (`currency:rates:clear`) восстанавливает демо-базу через
  `POST /currency/rates` (upsert). Helper **сам логинит админа** —
  тесты аутентификации оставляют невалидный/менеджерский токен.

## Frontend
- **Vitest** — `bun run test`, `bun run test:watch`, `bun run test:coverage`.
  jsdom под Bun в контейнере падает («addEventListener ... not a valid
  instance of EventTarget») — гонять под Node (`frontend-test` на
  `node:22-slim`).
- **Playwright** — `bun run test:e2e`; в CI/контейнере — docker-сервис `e2e`
  (`mcr.microsoft.com/playwright:v1.62.0-noble`, `ipc: host`, `shm_size: 1gb`),
  ждёт готовности `http://frontend:3000`. Весь `/finik-api/*` мокается
  ролезависимо (`e2e/support/api-mock.ts`), бэкенд не нужен.
- **Модули в E2E** — `e2e/modules.spec.ts`. Состояние модулей задаётся через
  `installApiMock({ modules: { counterparty: false, contact: true } })`:
  мок `/auth/me` возвращает карту `modules`, приложение скрывает навигацию
  и поля. Пустой список счетов рисует EmptyState без таблицы, поэтому форма
  открывается по `invoice-create-button`, а не по `invoices-table`.

## Нагрузочный сидер
```bash
php yii db:seed-perf --count=60000 --days=365 [--clear]
```
Создаёт кошельки/категории `PERF%` и операции `perf:` (вставка через DBAL,
не EntityManager — иначе heap overflow на 60k). `--clear` удаляет строго
по префиксам. **После нагрузочных прогонов:** `db:seed-perf --clear` + `db:seed`.