# RELEASE-CHECK — pre-release прогон Finik

> Релиз-инженерный baseline. Дата прогона: 2026-09-21.
> Статус: прогон «как есть» (итерация 1) завершён, отчёт зафиксирован.
> Решение заказчика (2026-09-21): **правки в итерации 2 НЕ вносить**, задача
> (лечение blocker'ов и финальный baseline) переносится на следующий раз.
> Файл не коммитится без явной просьбы.

## 1. Итоговый вердикт (итерация 1)

**НЕ ГОТОВ к релизу.** Прогон «как есть» выявил 1 blocker-класс проблем и несколько
вопросов, требующих решения:

- **BLOCKER: тесты проходят только в «загрязнённом» состоянии БД** — на чистой
  установке 2 теста `BudgetCest` захардкожены на несуществующую категорию id=21
  (сид даёт id 1–10). Дополнительно `Functional/HomePageCest` ожидает устаревшее
  шаблонное имя "My Project". Т.е. задокументированный в AGENTS baseline
  «95/398 OK» воспроизводится только при специфичной истории БД.
- **BLOCKER (среда Dop): сборка образа `app` падает** — `install-php-extensions xdebug`
  не может резолвить `pecl.php.net` из bridge-сети BuildKit (DNS отдаёт только IPv6).
  Рабочий обход: `docker compose build --network host app`. Сборка с host-сетью
  проходит (проверено) → это ограничение среды, не Dockerfile.
- **BLOCKER/требует решения: 90 уязвимостей фронтенда (3 critical)** — Next.js
  RCE (16.1.3 < 16.3.3) в prod-режиме, next-auth CVE. Причина — шаблонный мусор
  зависимостей (16 неиспользуемых пакетов). Требуется решение: обновить next и
  удалить неиспользуемые зависимости.
- **WARN: README «Быстрый старт» не воспроизводим** — (1) `make yii migrate:up
  --no-interaction` падает (make съедает `--no-interaction` как опцию); (2) порядок
  `user:create` до `admin:sync` не назначает роль (роль ещё не создана в storage →
  RoleNotFoundException) → demo-admin без прав.

## 2. Сводная таблица baseline

| Инструмент | Область | Команда | Результат | Baseline | Статус |
|---|---|---|---|---|---|
| composer install/validate | backend | `composer install --no-interaction --prefer-dist`, `composer validate --strict` | valid, lock in sync | OK | ✅ |
| Migrations | backend | `./yii migrate:up --no-interaction` | 7/7 applied | 7 | ✅ |
| cycle:schema | backend | `./yii cycle:schema` | exit 0, 11 tables | OK | ✅ |
| Psalm (L1) | backend | `./vendor/bin/psalm --no-cache` | 0 errors, 99.81% inferred | 0 | ✅ |
| PHPStan | backend | `./vendor/bin/phpstan analyse src …` | 0 errors (уровень 0, нет конфига) | 0 @L0 | ⚠️ нет phpstan.neon, не в require-dev |
| php-cs-fixer | backend | `php-cs-fixer fix --dry-run --diff` | 108/154 файлов к правке | 105×`\n`+2 src+1 gen | ⚠️ |
| Codeception Api | backend | `codecept run Api` | 95 tests, 387 assertions, 2 failures | 95/387 (НЕ зелёный) | 🔴 |
| Codeception Unit | backend | `codecept run Unit` | OK 24 tests / 37 assertions | 24/37 | ✅ |
| Codeception Console | backend | `codecept run Console` | OK 2 tests / 4 assertions | 2/4 | ✅ |
| Codeception Functional | backend | `codecept run Functional` | 1 failure ("My Project" vs "Finance API") | — | 🔴 |
| composer audit | backend | `composer audit` | 0 advisories | 0 | ✅ |
| composer-dependency-analyser | backend | `./vendor/bin/composer-dependency-analyser` | 3 shadow + 1 unused | — | ⚠️ |
| raw-SQL | backend | grep QueryBuilder/->query(/SQL keywords в src | чисто | — | ✅ |
| bun install | frontend | `bun install --frozen-lockfile` | no changes, lock in sync | OK | ✅ |
| ESLint | frontend | `bun run lint` | 0 errors, 12 warnings (RHF watch) | 0 / 12w | ✅ |
| tsc | frontend | `bunx tsc --noEmit` | 0 errors | 0 | ✅ |
| next build | frontend | `bun run build` | OK (standalone) | OK | ✅ |
| Unit/E2E (Vitest/Jest/Playwright) | frontend | нет конфигов | — | — | ⚠️ не настроено |
| bun audit | frontend | `bun audit` | **90** (3 crit, 48 high, 34 mod, 5 low) | 90 | 🔴 |
| Unused deps | frontend | анализ imports в src | 16 неиспользуемых прямых deps | — | ⚠️ |
| Bundle size | frontend | `du -sh .next/*` | static 3.1M, standalone 79M | — | ℹ️ |
| DB-прямые обращения | frontend | grep prisma/pg/DATABASE_URL в src | только мёртвый `src/lib/db.ts` | — | ⚠️ |
| docker compose up | docker | `make clear && make up` | 3 сервиса, db+app healthy | OK | ✅ |
| docker compose build app | docker | `compose build app` | **FAIL** pecl.php.net DNS в BuildKit | — | 🔴 (env) |
| Healthchecks | docker | inspect | app=healthy, db=healthy, frontend=none | — | ⚠️ frontend без healthcheck |
| Logs (error/warn) | docker | `compose logs` | app:1×INFO; front:0; db:7 (4 до миграций, 1 type-mismatch) | — | ⚠️ |
| Секреты | security | git grep + git ls-files | 0 секретов, `.env` не трекаются | — | ✅ |
| Лицензии backend | security | `composer licenses` | 234 пакета, все permissive; 1 OSL-3.0 | — | ✅ |
| Лицензии frontend | security | скрипт по node_modules | все MIT/ISC/Apache/Unlicense | — | ✅ |
| Swagger | docs | `GET /swagger/json-url` | 35 paths / 56 ops | — | ✅ |
| Postman | docs | `jq .`, grep токенов | валидно; только demo-креды | — | ✅ |
| OS-файлы | docs | чек-лист | LICENSE/README/CONTRIBUTING/CODE_OF_CONDUCT/AGENTS есть; SECURITY.md, CHANGELOG.md, .github — нет | — | ⚠️ |
| CI | docs | `.github/workflows` | отсутствует | — | ⚠️ рекомендация |

## 3. Детали по инструментам

### Бэкенд
- **Psalm**: 0 ошибок, `errorLevel=1`. В `psalm.xml` глобально подавлены
  `MixedAssignment` и `RiskyTruthyFalsyComparison`, `ClassMustBeFinal` — suppress для
  `src/Module` (Cycle-сущности, Proxy). Baseline-файла (`psalm-baseline.xml`) нет —
  подавления явные в конфиге, что допустимо (см. аргументацию в AGENTS). ‑
- **PHPStan**: бинарь присутствует транзитивно (roave/infection-static-analysis-plugin).
  `phpstan.neon` отсутствует; прогнан `analyse src` на дефолтном уровне 0 — 0 ошибок.
  Это НЕ официальный инструмент проекта — для release-строгости либо добавить конфиг
  с уровнем (например, 6), либо не включать в CI.
- **php-cs-fixer** (PER-CS2.0 + no_unused_imports): к правке пригодны 108 из 154
  файлов. Расклад: 105 — только отсутствующий перенос строки в конце файла
  (механическая правка, большая) ; 2 файла источников — пустое тело конструктора
  `){ }` → `) {}` и порядок `use` в `UserController`; 1 файл — сгенерированный
  `tests/Support/_generated/ApiTesterActions.php` (перезаписывается codecept build,
  в fixer стоит исключить). **Косметический дефицит, не блокер**, но для open-source
  рекомендуется `make cs-fix` перед тегом.
- **Codeception Api**: на свежей БД 2 из 95 падают (оба BudgetCest):
  - `createBudget` — ждёт 201, получает 404 `Category not found` (хардкод id=21);
  - `usageCalculatedFromExpenses` — бюджет по категории 21 (404).
  Все остальные 93 проходят, включая TransactionCest (id=9 совпадает с сидом income).
  Причина — тесты полагаются на конкретные id категорий, которых нет на чистой БД.
- **Functional**: `HomePageCest` ожидает `'name' => 'My Project'` (шаблон), приложение
  отдаёт `'Finance API'` — неактуализированный тест.
- **composer-dependency-analyser**: 3 shadow-зависимости используются напрямую, но не
  объявлены в composer.json: `cycle/database`, `cycle/orm`, `zircote/swagger-php`.
  1 «unused»: `yiisoft/yii-runner-frankenphp` — false positive (используется через
  конфигурацию runner'а).
- **raw-SQL**: чисто. Совпадений `QueryBuilder|->query(|SELECT/INSERT/UPDATE/DELETE`
  в `src/` нет.
- **Makefile**: `make test`/`make test-coverage`/`make codecept` падают —
  `docker compose -e APP_ENV=test …` (флаг `-e` недопустим на верхнем уровне для
  установленного compose v2.34). Рабочий путь — `docker compose exec -u appuser app …`
  (использован выше) либо `docker compose run --rm -e APP_ENV=test app …`.
  Makefile по контракту не правится (known issue).
- **`make yii … --flag`**: не работает (make парсит `--no-interaction` как опцию).
  Рабочий вариант: `docker compose -f docker-compose.yaml run --rm app ./yii …`.
- **Логи db**: 4 ошибки «relation does not exist» — в окне до `migrate:up` (старт
  стека раньше миграций, штатно для README-флоу; желательно Healthcheck не зависит)
  и 1 ошибка «operator does not exist: character varying = integer» во время прогона
  Api-сьюта (не воспроизведена повторно; требует log_statement для диагностики).

### Фронтенд
- **lint/tsc/build** зелёные. 12 warnings — известный RHF `watch()` (`react-hooks/
  incompatible-library`), ошибок нет.
- **Unit/E2E** не настроены (нет vitest/jest/playwright конфигов) — рекомендация для
  следующего miestone, не блокер.
- **bun audit — 90 уязвимостей (3 critical)**:
  - Next.js RCE (аутентифицированный, windows-хост) и RCE в Image Optimization при
    AVIF — обе `>=16.0.0 <16.3.3`, устранены в 16.3.3; у нас `next@16.1.3`.
  - Auth.js email normalizer homoglyph bypass — `next-auth@4` (<4.24.15), при этом
    `next-auth` НЕ используется в `src/`.
  - Остальные (48 high) — преимущественно транзитивные от неиспользуемого шаблонного
    мусора (radix, mdx-editor, recharts, lodash, minimatch, nanoid и т.п.).
- **Unused deps** (нет ни одного упоминания в src): @dnd-kit/{core,sortable,
  utilities}, @mdxeditor/editor, @reactuses/core, date-fns, framer-motion, next-auth,
  next-intl, react-markdown, react-syntax-highlighter, sharp, tailwindcss-animate,
  uuid, z-ai-web-dev-sdk (+ призрачные prisma/@prisma/client — есть только в мёртвом
  `src/lib/db.ts`). **Удаление резко снизит audit и бандл.**
- Прямых обращений к БД из `src/` нет; `src/lib/db.ts` — мёртвый код (0 импортеров),
  `frontend/.env` содержит устаревший `DATABASE_URL` (server-only, не трекается).

### Docker / инфра
- `make clear && make up` — успешно, db+app healthy; frontend без healthcheck (note).
- Сборка образа `app` падает в этом окружении (pecl.php.net резолвится только по IPv6,
  bridge BuildKit её не добирает): `docker compose build --network host app` — ОК.
- Логи: аномалий нет, кроме указанных выше db-ошибок.

## 4. Open source readiness

| Файл | Статус |
|---|---|
| LICENSE (AGPL-3.0, полный текст, 105KB) | ✅ |
| README.md | ✅ |
| CONTRIBUTING.md | ✅ |
| CODE_OF_CONDUCT.md | ✅ |
| SECURITY.md | ❌ (рекомендация — создать) |
| CHANGELOG.md | ❌ (рекомендация — создать) |
| AGENTS.md | ✅ (в .gitignore, не коммитится) |
| .github/ISSUE_TEMPLATE, PULL_REQUEST_TEMPLATE.md, workflows | ❌ (рекомендация) |
| postman/README.md + коллекции | ✅ |

## 5. Лицензии

- Backend: 234 пакета, все permissive (MIT/BSD-3/Apache-2.0), 1 экзотика —
  `netresearch/jsonmapper` OSL-3.0 (OSI, передача без изменений, совместима с
  распространением приложения). **Нет GPL/copyleft-конфликтов.**
- Frontend: прямые зависимости все MIT/ISC/Apache-2.0/Unlicense — совместимо.
- **ВНИМАНИЕ — метаданные**: `composer.json` имеет `"license": "BSD-3-Clause"`,
  а в репозитории LICENSE/README заявлен AGPL-3.0. Также homepage/support — ссылки
  на yiisoft/app-api (шаблон). Требуется решение о значении поля license.

## 6. Безопасность

- Секретов в git нет: `.env` не трекаются, закрытых ключей нет, пароли только demo.
- `.env.example` — плейсхолдеры (dev-дефолты), реальных значений нет.
- `composer audit`: 0. `bun audit`: 90 (см. п.3) — драйверы: Next.js upgrade +
  удаление неиспользуемых пакетов.
- Postman-коллекция: demo-креды (admin/secret123 и т.п.) — это документированные
  demo-access, не секреты.

## 7. Инфраструктура

- Сервисы: app(healthy), db(healthy), frontend(нет healthcheck). Docker stack поднимается
  с нуля. Сборка dev-образа — см. blocker (env). 

## 8. Что не удалось проверить

- Сборка образа в «чистом» сетевом окружении (pecl резолвится) — окружение даёт IPv6-only
  для pecl, поэтому обычный `compose build` падает; с `--network host` проходит.
- Production-сборка (`docker/prod` target) не проверялась полностью (требует затяжной
  composer install prod; частично покрывается dev-сборкой).
- Причина единичной db-ошибки `character varying = integer` — не воспроизведена.
- Юнит/линт/audit на CI (нет CI).
- E2E-прогон SPA (нет Playwright).

## 9. Рекомендации (итерация 2, отложена по решению заказчика)

Выполнено только фиксирование результата; изменения НЕ внесены. Для следующего
раунда (категории и файлы — как в этой секции):

1. **Тесты (BLOCKER, 3 файла, 1 категория):** BudgetCest и TransactionCest — убрать
   хардкод id категорий, создавать их через API и подчищать; Functional
   HomePageCest — ожидать 'Finance API'.
2. **README (docs):** рабочий порядок «Быстрый старт»: migrate → seed → admin:sync →
   user:create (с ролью); заменить `make yii … --no-interaction` на рабочую команду;
   troubleshooting про `build --network host`.
3. **OS-файлы (docs):** создать SECURITY.md, CHANGELOG.md (минимальные шаблоны).
4. **Frontend deps (требует решения):** удалить ~16 неиспользуемых пакетов и обновить
   next ≥16.3.3 (critical CVE). Влечёт пересборку и повторный audit.
5. **composer.json (требует решения):** поле license (AGPL-3.0?) и объявление
   shadow-зависимостей (cycle/database, cycle/orm, zircote/swagger-php).

## 10. Чек-лист перед git tag v0.x.0

- [ ] Зелёные Api/Unit/Console/Functional на чистой БД (после фиксов п.1).
- [ ] `bun audit` без critical/high после чистки deps и next upgrade.
- [ ] Решение по `composer.json license`.
- [ ] README «Быстрый старт» воспроизводим end-to-end.
- [ ] `make cs-fix` (или осознанно пропустить) и повтор `psalm`.
- [ ] SECURITY.md / CHANGELOG.md (минимальные).
- [ ] CI (хотя бы линт+tsc+psalm+codecept в GitHub Actions).