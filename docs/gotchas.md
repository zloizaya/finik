# Gotchas — сводная таблица граблей

## Cycle ORM
| Грабля | Решение |
|---|---|
| `#[Column(type: 'enum')]` | Не работает — string + `Enum::from()`, паттерн `Invoice::$status` |
| `decimal` в сущности | По умолчанию Cycle кастует в `float`; для точного `numeric` — `typecast: 'strval'`, свойство `?string` |
| `findAll(['is_active'=>true])` | Ключ — **имя свойства**: `['isActive'=>true]` |
| Сущности `final` | Нельзя — Proxy наследует; `ClassMustBeFinal` подавлен для `src/Module` |
| `private ?int $id = 0` | Нужно `= null`, иначе Cycle вставляет явный `0` в обход sequence |
| `whereNull` | Нет такого — `where('col', null)` |
| `iterator_to_array()` | `@var list<T>` **на результат**, не на вход (иначе MixedReturnStatement) |
| Самоссылочный `HasMany children` | Не держать на сущности — иерархия через репозиторий, иначе UnitOfWork падает |
| `innerKey`/`outerKey` в HasMany | `innerKey` — поле родителя, `outerKey` — дочерней; обратное даёт `FieldException` |
| Кэш в свойстве сервиса | FrankenPHP-воркер живёт между запросами — кэш локальный (`$cache = []`, по ссылке) |
| `Select::fetchAll()` / `findAll()` | Возвращают `iterable` — `iterator_to_array(..., false)` |
| Сущности вне `src/Module` | Cycle не видит Shared-сущности без пути в `yiisoft/yii-cycle.entity-paths` (`@src/Shared/CustomField`) |
| Наследование value-сущностей | Базовые колонки — `protected`, иначе `ReflectionClass::getProperties()` не видит private-поля родителя |

## Migrations
| Грабля | Решение |
|---|---|
| `'onDelete'`/`'onUpdate'` в FK | **Игнорируются.** Правильно: `'delete' => 'CASCADE'` / `'update' => 'CASCADE'` |
| `unique: true` в `addColumn` | Не создаёт индекс — явно `->addIndex([...], ['name'=>'...', 'unique'=>true])` |
| `migrate:generate` добавляет `CURRENT_TIMESTAMP` | Шум для ручных таблиц, не применять сгенерированное слепо |
| `migrate:generate` расширяет varchar до 255 | То же — не применять слепо |
| Ссылка на `wallets` | Таблица называется `wallet` (единственное число) — `->references('wallet')` |
| Пустой `down()` | Даёт невалидный SQL — дропать/пересоздавать иначе |
| `alterForeignKey` | Сохраняет имя ключа |
| Транзакции с `->create()` в `down()` | Невалидный SQL |

## Validation
| Грабля | Решение |
|---|---|
| `StringValue` без `max` | Длина — отдельным `Length(max: N)` (ошибка в конструкторе → 500 на каждом запросе) |
| `BooleanValue` | Только `"1"`/`"0"`, `"true"` → 422 |
| `Length(min: 5, max: 5)` | Запрещено — для фиксированной длины `exactly: 5` |
| Опциональное поле в PATCH | Правило собирать по `array_key_exists`, не `isset` (`isset(null)` = false) |
| `Integer(min: 1, skipOnEmpty: true)` | Пустая строка в query → 422; отсекать `''` до `(int)` |
| `Each(new StringValue(), skipOnEmpty: true)` | Без `skipOnEmpty` отсутствие поля → 422 «must be array or iterable» |
| `getSettingFields()` → TYPE_BOOLEAN | JSON-булево нормализовать в `"1"`/`"0"` до валидации (`is_bool`) |

## Psalm / PHPStan
| Грабля | Решение |
|---|---|
| `@var list<T>` на iterable | Ставить **на результат** `iterator_to_array(...)`, не на вход |
| `@param array<int>` | Это `array<array-key,int>`, не `list<int>`; писать `list<int>|null` |
| `isset($x) && $x !== null` | Redundant — только `isset()` |
| `getStatus()` PSR-7 | Проверять `if ($response === null) { continue; }` |
| `@var` на `$first` | В строках SQL с параметрами — докблок с `@param non-empty-string $sql` |
| Сравнение счётчика после `yield` | PHPStan сворачивает в always-false — вынести в метод вне генератора |
| `$this->assert*` в Cest | Не существует — `PHPUnit\Framework\Assert::assert*` |
| `seeResponseCodeIs([...])` | Только `int` (массив → TypeError) |
| `final readonly` с методами | Импурные методы в Psalm — значения в конструкторе |
| `array_values` в `toArray()` коллектора | Psalm RedundantFunctionCall — лишний |
| `@param array<int>` cross-курс | `array<array-key,int>`, не `list<int>` |

## Тесты и окружение
| Грабля | Решение |
|---|---|
| Общая тестовая БД | Изоляция через **свою** категорию/уникальный префикс, `_after` чистит за собой |
| `shuffle: true` в Codeception | Порядок случайный — не полагаться на «отсутствие» правил/данных |
| Логин ставит httpOnly-cookie | После логина `getCookieJar()->clear()` (иначе `deleteHeader('Authorization')` не деаутентифицирует) |
| Долгий прогон `nohup &` | Не переживает родительскую оболочку — `docker compose run -d --name <n>` |
| Прогресс по логу | `docker logs \| grep -c '✔'`, не `cat -v` (ломает UTF-8) |
| FrankenPHP на 4 vCPU / 3 ГБ | Перед прогоном `docker compose stop app frontend` (тесты поднимают свой `yii serve`) |
| `make test -- Api A|B` | Makefile не передаёт кавычки — пайп съедается шеллом: `make test -- Api "--filter" 'A\|B'` |
| Фейковый репозиторий в Unit | При добавлении метода в интерфейс — обновить ВСЕ фейки, иначе fatal «abstract method not implemented» |
| `RunProcess sleep` | При нагрузке > 8 поднять до 60 c (иначе cURL error 7) |
| Stale opcache в долгом прогоне | Править `src/` по ходу — не подхватится, перезапустить контейнер |
| `update_id` в Telegram-фикстурах | `crc32(text)` → коллизии между тестами; счётчик `$this->updateSeq` |
| Одинаковые `update_id` | Ломают дедупликацией все остальные тесты |
| `grabResponse()` | Возвращает **строку** тела, не объект ответа |
| `grabDataFromResponseByJsonPath` | Значение в одноэлементном массиве — разворачивать |
| `seeResponseContainsJson` | Если ключ есть с другим значением — обернуть в `['data' => [...]]` |
| `seeHttpHeader()` | Проверяет **ответ**, не запрос |
| `['a'=>1] + $extra` | Приоритет **левому** операнду — использовать `array_merge` |
| `grabHttpHeader('Set-Cookie', false)` | Возвращает массив — `implode` |
| Хелперы в Cest | Нельзя называть как тесты (двойное объявление метода) |

## Контроллеры и роуты
| Грабля | Решение |
|---|---|
| Литерал после `{id}` | Регистрировать **до** `{id}`-роута, иначе `{id}` перехватит |
| Безымянный роут | → 500 (fail-closed); `RoutesAreNamedTest` проверяет |
| `#[OA\Get]` без `#[OA\Response]` | zircote/swagger-php бросает — **вся** спецификация 500, не только эндпоинт |
| Маппинг исключений | Доменные `extends \RuntimeException` **не маппятся** автоматически — ловить явно в контроллере |
| `CurrentRoute::getName()` | Не у `Route` — имя через `$route->getData('name')` |
| `assign` RBAC | Ставит роль **единственной** — прежние снимаются (`RbacService::assignRole`) |
| `Role::getDescription()` | Возвращает `string` (не nullable) |
| `Route::getName()` | Не существует — `$route->getData('name')` |
| `getRoutes()` | Возвращает `Route[]`, не объект |
| `grep ... \| grep -v responses` | Атрибуты многострочные — проверка бесполезна, только по спецификации |
| Проверка `responses` | `curl -s /swagger/json-url \| python3 -c "..."` (см. ops.md) |
| `ProviderErrorResponse` | Дубль в двух контроллерах — при изменении не забыть второй |
| Провайдер-исключения в генераторе | `expectException` оборачивать в `iterator_to_array(...)` |

## Parser / Domain
| Грабля | Решение |
|---|---|
| `RichText::addText()` | Только `ITextElement` — `new TextElement('…')`, не строку |
| PhpSpreadsheet RichText | `cellToString` обязан разворачивать `getPlainText()` |
| Шапка XLSX с колонкой даты в B, данные в A | Все строки «пустые» — колонка берётся из шапки |
| `registerXPathNamespace` для кириллицы | Не переносится между вызовами `DOMXPath` — строковый парсер |
| `str_contains('Дата операции')` в sharedStrings | RichText разрезан на фрагменты — не находит |
| `array<int>` в `@param` при cross-курсе | Это `array<array-key,int>`, не `list<int>` |
| Кэш курсов в `ReportService` в свойстве | FrankenPHP-воркер — переживает запрос → курс чужой даты |
| `itemsCount` в warnings | Передавать 1 **только первому** `toBase()` из нескольких полей, иначе позиция посчитается трижды |
| `array_values` в `toArray()` коллектора | Psalm RedundantFunctionCall |
| `mb_stripos` (contains) | Подстрока, не основа: `Аренда` ≠ `Оплата аренды` |
| `updateRuleObject`/`findAll` по колонке | Ключ — имя свойства, не колонка |
| `rowActions()` при `paid` начислении | Пустой `DropdownMenu` — пунктов нет |
| `Table` row-action «Изменить» в ФОТ | `paid` → пункт «Изменить период» |

## SQL-агрегация отчётов
| Грабля | Решение |
|---|---|
| Округление после группировки | ±1 копейка на группу vs per-операционно — компромисс зафиксирован |
| Вторичные поля (НДС/взносы) | `itemsCount=0`, warnings-сумма = по операциям как раньше |
| `(:projectId IS NULL OR …)` в Postgres | `42P08` — писать `AND t.project_id = :projectId` |
| Переводы в P&L/Cash Flow | Обе ноги `transferGroupId` пропускаются до `toBase()` |
| `walletHistoricalCostAsOf` | Переводы **учитывает** (они меняют остаток) |
| `@var` на `$first` | В строках SQL — докблок с `@param non-empty-string $sql` |
| Докблок над хелпером | Лежит **непосредственно** над ним — новые хелперы вставлять **после**, не между |

## Frontend (Gravity UI, Next.js)
| Грабля | Решение |
|---|---|
| `DatePicker` без `qa` | Оборачивать в `<div data-qa="…">` |
| Plain `<div>` не принимает `qa` | `data-qa="…"` |
| `Table.onRowClick` + `DropdownMenu` | `isInteractiveRowClick(event)` из `shared/lib/table.ts` |
| `useForm defaultValues` в постоянных модалках | `useEffect(() => form.reset(fromEntity(entity)), [open, entity])` |
| Префилл счёта из сделки | Проверять контрагента через `useCounterpartyQuery(id, { silentForbidden: true })`, применять один раз и не перетирать изменённые поля |
| Автосчёт по сделке и контакт | `contactId` передавать только если контакт принадлежит контрагенту; иначе бэкенд вернёт 422, хотя оплата не должна зависеть от контакта |
| Иконки `@gravity-ui/icons` | Проверять `<Name>.d.ts`, `User` нет — `Person`, `Repeat` нет — `ClockArrowRotateLeft` |
| CSP ломает Next 16 | Через `src/proxy.ts` (Next 16), не `next.config.ts` |
| `dynamic = 'force-dynamic'` в layout | Обязателен — статический пререндер делает инлайн-скрипты на сборке без nonce |
| `eval()` в dev | `'unsafe-eval'` только при `NODE_ENV !== 'production'` (React dev-tools) |
| `TableColumnConfig` | Проп `template`, не `render` |
| `Label theme` | `'normal'`, `'default'` нет |
| `useQuery` не сужает `data` | `!query.data \|\| query.data.items.length === 0` |
| `kopecksToRubles()` → number | В `defaultValues` — `.toFixed(2).replace('.', ',')` |
| `Dialog.Footer` вне `<form>` | `formRef.current?.requestSubmit()` |
| `Drawer` без `onClose` | Использовать `Sheet` (`visible`, `onClose`, `title`) |
| `role="button"` в строке | Входит в `isInteractiveRowClick` — клик не всплывает к строке |
| Тест-файлы Vitest | `css: { postcss: {} }` + `test.server.deps.inline: [/@gravity-ui/]` |
| jsdom под Bun в контейнере | Падает — гонять Vitest под Node (`frontend-test` на `node:22-slim`) |
| `bun run build` на хосте при запущенном `frontend` | Пересобирает bind-mount `.next` под работающим standalone-сервером → 500 на static и вечная «Загрузка приложения…»; перезапустить `docker compose restart frontend` |
| Итоги оплаты сделки | `paid` — только `invoice_payments.status='completed'`, пересчёт в валюту сделки на `paidAt`; `deals.amount` не мутировать |
| `make yii migrate:up --no-interaction` | Make съедает флаг; использовать `make yii CLI_ARGS="migrate:up --no-interaction"` |
| Gravity `Select` в Playwright | `option.click()` ловит «element was detached» — `click({ force: true })` + retry |
| Статический CSP + `localhost` в host-Chrome | Не гидрируется — использовать Playwright-контейнер |
| `TableColumnConfig.template` | Не `render` |
| `Disclosure` свёрнутого содержимого | В DOM, но `getBoundingClientRect().height === 0`; клик по `button.g-disclosure__trigger`, не по `section` |
| Вкладки через `{tabs[activeTab!]}` | Без `key` теряют позицию |
| `react-hooks/incompatible-library` | Baseline warnings про RHF `watch()` — не ошибки |
| Заголовок лицензии 17/19 строк | `head -18` обрезает ` */` → TS1109 |
| `useSectionGrant` и ранний `return null` | Число хуков меняется — React «Rendered more hooks…»; гейт на финальный `return` |
| `eval` в dev | `'unsafe-eval'` только при `NODE_ENV !== 'production'` |
| `E2E_BASE_URL` | `docker compose run --rm --no-deps -e HOME=/tmp e2e node probe.mjs` |
| `dispose`/`restore` в UI | Restore-кнопки может не быть (fixed-assets, projects) |
| `useRestoreProjectMutation` | Неиспользуемый экспорт |
| `Role.getDescription()` | Возвращает `string`, не nullable |
| `Form` + `Dialog.Footer` | Кнопка вне `<form>` — `formRef.current?.requestSubmit()` |
| `Amount` поля через `parseRublesInput` | Тип результата объявлять `Kopecks \| null` |
| `rows.reduce` по копейкам | Начинать с `0`, приводить на выходе `asKopecks(total)` |
| `TabsItemProps.title` legacy | `ReactNode`, для ariaLabel — `typeof === 'string'` |
| DatePicker в CDP-пробе | Не открывается по клику на input — кнопка `button[aria-label="Календарь"]`, настоящие события мыши через CDP |

## Docker / инфраструктура
| Грабля | Решение |
|---|---|
| `install-php-extensions xdebug` | PECL-зеркало недоступно — собирать из исходников GitHub (`ARG XDEBUG_VERSION`) |
| `.dockerignore` с `*` | Новый каталог под `docker/` требует `!<путь>` в whitelist |
| TLS Russian Trusted Root CA | Корень в `docker/ca/`, whitelist в `.dockerignore`, `make build` после правки |
| `BANK_CREDENTIALS_MASTER_KEY` в dev | `docker compose exec app php yii bank:credentials:generate-key` → `.env` |
| `SWAGGER_PUBLIC` в prod | `@if !env(SWAGGER_PUBLIC)` `{ respond /swagger* 404 }` в Caddyfile |
| Проброс 5432 в dev | Комментарий «не для прода»; в prod-compose порт не пробрасывается |
| FrankenPHP воркер (stale ORM) | Точечный `refreshHeap()` в местах, где проявлялось |
| Высокая нагрузка на хост (load > 10) | Воркер не успевает инициализировать DI за 30 c — `docker compose stop app && sleep 20 && up -d app` |
| Прерванная сборка фронта | `.next.stale-rootfiles/` от root — `.next*/` в `.gitignore` и eslint ignores |
| `composer yii-config-rebuild` | `config/common/aliases.php` может потерять `@messages` — при чистом diff откатить `git checkout` |
| Песочница Modulbank регенерирует id | Повторный `sync` дублирует — чистить psql в `db` (FK мешает API-удалению) |
| Bind-mount Docker Desktop отдаёт старый файл | После правки миграции/конфига `docker compose restart app` — иначе `run` видит кэш |

## Миграции (Cycle)
| Грабля | Решение |
|---|---|
| `down()` после `migrate:generate` | `$this->table('x')->drop()->delete()` → `Call to a member function delete() on null`; правильно `->drop()` |
| `dropForeignKey()`/`dropIndex()` | Принимают **массив колонок**, не имя ограничения: `->dropForeignKey(['merged_into_id'])->dropIndex(['status'])` |
| `down()` обобщающей миграции полей | Старая схема не хранит `entity_type` — определения contact/counterparty удаляются, иначе после up они станут deal-полями |
| Проверка rollback | `make yii CLI_ARGS='migrate:down --no-interaction'` N раз, затем `migrate:up --no-interaction` и `cycle:schema` |

## E2E модулей
| Грабля | Решение |
|---|---|
| Пустой список счетов | Таблицы нет — EmptyState; ждать `invoice-create-button`, а не `invoices-table` |
| Контакт без имени в Gravity Select | `Contact` использует `fullName`, а не `name`; мок контакта должен содержать `fullName` |
| Отключение модуля в E2E | Передавать `modules` в `ApiMockOptions`; мок `/auth/me` должен вернуть эту карту |
| `make test-e2e -- modules.spec.ts` | Запускает весь набор Playwright, не только указанный файл; это ожидаемо |