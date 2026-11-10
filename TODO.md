# TODO — CRM «Сделки» (модуль Deal)

Источник требований: `CRM.md` (корень репозитория).
Статус: **план, реализация не начата**.
Целевой результат: рабочий модуль `Deal` на бэкенде + страницы `#/deals` и `#/deals/{id}` на фронтенде, справочники CRM в «Настройках», тесты, миграции и документация.

## Уточнения заказчика (зафиксировано)

1. Отдельная стадия «Провалена» **не нужна**.
2. Нужны **кастомные воронки и стадии**: создание, переименование, удаление, порядок, произвольный цвет.
3. **Теги обязательны**.
4. **Тип сделки — настраиваемый справочник**, а не enum.
5. Управление воронками, стадиями и типами сделок — в разделе **«Настройки → CRM»**.

---

## 0. Границы и главный принцип

CRM — **агрегатор**, а не дубль существующих модулей:

- задачи — модуль `Task`;
- счета и платежи — модуль `Invoice`;
- документы и PDF — `DocumentFlow` + `Pdf`;
- шаблоны — `DocumentTemplate`;
- контрагенты — `Counterparty`;
- договоры — `Contract`;
- проекты — `Project`;
- сотрудники — `Auth` (users).

Модуль `Deal` хранит только сделку, воронки, стадии, типы и комментарии. Всё остальное читается/создаётся через существующие сервисные интерфейсы. Никаких `deal_tasks`, `deal_documents`, `deal_invoices`.

---

## 1. Решения, которые фиксируем до кода

| # | Решение | Обоснование |
|---|---------|-------------|
| R1 | Связь задачи со сделкой — полиморфные `tasks.entity_type` + `tasks.entity_id` | Требование `CRM.md`; не создаёт FK на `deals`, работает для будущих сущностей |
| R2 | Связь счёта со сделкой — nullable `invoices.deal_id` + FK `ON DELETE SET NULL` | Один счёт принадлежит одной сделке; удаление сделки не должно удалять счёт |
| R3 | Воронки — таблица `deal_pipelines`; стадии — `deal_stages.pipeline_id` | Кастомные воронки и стадии, а не фиксированный enum |
| R4 | Стадия хранит `color` в HEX (`#RRGGBB`) | Пользовательский цвет нельзя выразить только темой Gravity |
| R5 | Тип сделки — таблица `deal_types`, не enum | Требование «настраиваемый тип сделки» |
| R6 | Теги — `deals.tags jsonb NOT NULL DEFAULT '[]'` (массив строк) | Простое хранение и фильтрация; без отдельного справочника, пока не попросят |
| R7 | Деньги — только integer kopecks, `Rounding::halfUp()` | Жёсткое правило `AGENTS.md` |
| R8 | Kanban-агрегаты (сумма/количество/open tasks) — одним запросом через Cycle DBAL `$database->query()` с `:named` | Без N+1 на доске |
| R9 | Drag&drop — `@dnd-kit/core`, optimistic update в TanStack Query | В проекте DnD-библиотеки нет; нативный HTML5 DnD не даёт нормальный touch/accessibility |
| R10 | Режим отображения — Zustand persist + `?view=kanban\|table` | Требование `CRM.md` |
| R11 | Выбранная воронка — Zustand persist + `?pipeline=<id>` | Воронок несколько; доска должна открываться на последней выбранной |
| R12 | «Сгенерировать документ» — создаём запись `DocumentFlow` с `source_entity_type='deal'`, PDF отдаёт существующий `GET /documents/{id}/pdf` | `DocumentTemplateServiceInterface` не генерирует PDF; не дублируем рендер |
| R13 | «Принять оплату» — создаёт черновик счёта через `InvoiceServiceInterface::create(..., dealId)` и открывает его | Прямо по `CRM.md`; оплата регистрируется существующим `InvoicePaymentModal` |
| R14 | Soft-delete сделки не трогает задачи/счета/документы | Они живут своей жизнью; сделка просто скрывается из CRM |
| R15 | RBAC: `admin` — всё; `manager` — полный CRUD сделок; `accountant` — чтение сделок. Настройки CRM — только `admin` | Согласуется с текущими ролями; уточнить в §2 |
| R16 | Удаление стадии/воронки/типа, которые используются, — запрещено (409) | Не терять данные молча; пользователь сначала переносит сделки |
| R17 | При создании воронки автоматически создаётся первая стадия «Новая» | Воронка всегда пригодна для создания сделки |
| R18 | Перемещение сделки в другую воронку сбрасывает стадию на первую стадию новой воронки (с подтверждением в UI) | Стадии принадлежат воронке; иначе нарушается инвариант |

---

## 2. Открытые вопросы (не блокируют старт)

Блокеров нет — ключевые требования зафиксированы. Ниже решения по умолчанию, которые можно поменять до соответствующей фазы.

1. **Теги: свободный ввод или справочник?** По умолчанию — свободный ввод с чипами и подсказками из уже существующих тегов. Отдельный справочник тегов в настройках делаем.
2. **Цвет типа сделки.** По умолчанию — необязательный HEX-цвет; если не задан, тип отображается нейтральным бейджем.
3. **Обязательность ответственного.** В БД `responsible_id` nullable; при создании по умолчанию подставляется текущий пользователь. Если нужно жёстко требовать — сделать NOT NULL и валидацию. Если у пользователя есть разрешение менять отвественного - добавляем селект с выбором пользователей, у которых есть доступ к CRM.
4. **Удаление сделки со связанными сущностями.** По умолчанию soft-delete только сделки; задачи, счета и документы остаются. Альтернатива — запрещать удаление при наличии неоплаченных счетов. Сама сделка остаётся в статусе Deleted и видна только админу.
5. **Телефон/email для кнопок «Позвонить»/«Написать».** Берём из `Counterparty` (`email`, `phone` уже есть). Если пусто — кнопка disabled с tooltip.
6. **Кто может менять стадию/сумму.** По умолчанию все с доступом `deal/update` (admin, manager).
7. **Валюта.** Одна валюта сделки (`currency`, по умолчанию `RUB`), без конвертации в отчётах. На будущее заложить мультивалютность.
8. **Нумерация счёта при «Принять оплату».** По умолчанию `DEAL-{dealId}-{YmdHis}` с проверкой уникальности через `InvoiceRepositoryInterface`. Если в проекте есть принятый формат — заменить. Добавть в настройки возможность указать с какого номера вести нумерацию.
9. **Семантика «успешной/проигранной» стадии.** Специальных флагов нет: пользователь может создать стадии «Оплачено», «Закрыта», «Отказ» и красить их как угодно.

---

## 3. Карта изменений

### 3.1. Backend — новые файлы

```
src/Module/Deal/
  Api/Controller/DealController.php
  Api/Controller/DealKanbanController.php
  Api/Controller/DealFeedController.php
  Api/Controller/DealCommentController.php
  Api/Controller/DealDocumentController.php
  Api/Controller/DealPipelineController.php
  Api/Controller/DealStageController.php
  Api/Controller/DealTypeController.php
  Api/Presenter/DealPresenter.php
  Api/Presenter/DealKanbanPresenter.php
  Api/Presenter/DealFeedPresenter.php
  Api/Presenter/DealCommentPresenter.php
  Api/Presenter/DealPipelinePresenter.php
  Api/Presenter/DealStagePresenter.php
  Api/Presenter/DealTypePresenter.php
  Application/Service/DealService.php
  Application/Service/DealActivityService.php
  Application/Service/DealDocumentService.php
  Application/Service/DealPipelineService.php
  Application/Service/DealStageService.php
  Application/Service/DealTypeService.php
  Domain/Entity/Deal.php
  Domain/Entity/DealPipeline.php
  Domain/Entity/DealStage.php
  Domain/Entity/DealType.php
  Domain/Entity/DealComment.php
  Domain/Repository/DealRepositoryInterface.php
  Domain/Repository/DealPipelineRepositoryInterface.php
  Domain/Repository/DealStageRepositoryInterface.php
  Domain/Repository/DealTypeRepositoryInterface.php
  Domain/Repository/DealCommentRepositoryInterface.php
  Domain/Service/DealServiceInterface.php
  Domain/Service/DealActivityServiceInterface.php
  Domain/Service/DealDocumentServiceInterface.php
  Domain/Service/DealPipelineServiceInterface.php
  Domain/Service/DealStageServiceInterface.php
  Domain/Service/DealTypeServiceInterface.php
  Domain/ValueObject/DealAmount.php
  Domain/Exception/DealNotFoundException.php
  Domain/Exception/DealValidationException.php
  Domain/Exception/DealConflictException.php
  Domain/Exception/DealPipelineNotFoundException.php
  Domain/Exception/DealStageNotFoundException.php
  Domain/Exception/DealTypeNotFoundException.php
  Infrastructure/Repository/CycleDealRepository.php
  Infrastructure/Repository/CycleDealPipelineRepository.php
  Infrastructure/Repository/CycleDealStageRepository.php
  Infrastructure/Repository/CycleDealTypeRepository.php
  Infrastructure/Repository/CycleDealCommentRepository.php
```

### 3.2. Backend — изменяемые файлы

| Файл | Что меняем |
|------|-----------|
| `config/common/di/modules.php` | DI-биндинги всех репозиториев и сервисов `Deal` |
| `config/common/routes.php` | 21 именованный маршрут (9 deal + 12 settings) |
| `src/Module/Task/Domain/Entity/Task.php` | поля `entityType`, `entityId`, getters, `changeEntityLink()` |
| `src/Module/Task/Domain/Repository/TaskRepositoryInterface.php` | `findByEntity()`, `countOpenByEntityIds()`, фильтры `entityType/entityId` |
| `src/Module/Task/Infrastructure/Repository/CycleTaskRepository.php` | реализация новых методов и фильтров |
| `src/Module/Task/Application/Service/TaskService.php` | приём `entity_type/entity_id`, валидация допустимых типов |
| `src/Module/Task/Api/Controller/TaskController.php` | фильтры `entityType`, `entityId` в `GET /tasks` |
| `src/Module/Invoice/Domain/Entity/Invoice.php` | `dealId`, getter, `changeDealId()` |
| `src/Module/Invoice/Domain/Repository/InvoiceRepositoryInterface.php` | `findByDealId()`, фильтр `dealId` |
| `src/Module/Invoice/Infrastructure/Repository/CycleInvoiceRepository.php` | реализация |
| `src/Module/Invoice/Domain/Service/InvoiceServiceInterface.php` | `?int $dealId = null` в `create()` |
| `src/Module/Invoice/Application/Service/InvoiceService.php` | сохранение `deal_id` |
| `src/Module/Invoice/Api/Presenter/InvoicePresenter.php` | отдаёт `dealId` |
| `src/Module/DocumentFlow/Domain/Service/DocumentServiceInterface.php` | `findBySource(string $type, int $id): array` |
| `src/Module/DocumentFlow/Application/Service/DocumentService.php` | тонкая обёртка над репозиторием |
| `src/Module/Rbac/Application/Service/RbacService.php` | префиксы/точные маршруты для manager/accountant, настройки — admin |
| `src/Console/SeedCommand.php` | сиды воронок, стадий, типов, сделок, комментариев |

### 3.3. Frontend — новые файлы

```
frontend/src/finik/entities/deal.ts
frontend/src/finik/features/deals/api/deals-api.ts
frontend/src/finik/features/deals/model/deals-view-store.ts
frontend/src/finik/features/deals/ui/deals-view-switcher.tsx
frontend/src/finik/features/deals/ui/deal-pipeline-select.tsx
frontend/src/finik/features/deals/ui/kanban-board.tsx
frontend/src/finik/features/deals/ui/kanban-column.tsx
frontend/src/finik/features/deals/ui/deal-card.tsx
frontend/src/finik/features/deals/ui/deal-table.tsx
frontend/src/finik/features/deals/ui/deal-form-modal.tsx
frontend/src/finik/features/deals/ui/deal-tag-input.tsx
frontend/src/finik/features/deals/ui/deal-progress-steps.tsx
frontend/src/finik/features/deals/ui/deal-sidebar.tsx
frontend/src/finik/features/deals/ui/deal-feed.tsx
frontend/src/finik/features/deals/ui/deal-tasks-tab.tsx
frontend/src/finik/features/deals/ui/deal-comments-tab.tsx
frontend/src/finik/features/deals/ui/deal-documents-tab.tsx
frontend/src/finik/features/deals/ui/deal-invoices-tab.tsx
frontend/src/finik/features/deals/ui/deals.module.css
frontend/src/finik/pages/deals/deals-page.tsx
frontend/src/finik/pages/deals/deal-detail-page.tsx
frontend/src/finik/pages/deals/deals-page.module.css
frontend/src/finik/features/crm/ui/crm-pipelines-tab.tsx
frontend/src/finik/features/crm/ui/crm-deal-types-tab.tsx
frontend/src/finik/features/crm/ui/pipeline-form-modal.tsx
frontend/src/finik/features/crm/ui/stage-form-modal.tsx
frontend/src/finik/features/crm/ui/deal-type-form-modal.tsx
frontend/src/finik/features/crm/ui/crm-dictionaries.module.css
```

### 3.4. Frontend — изменяемые файлы

| Файл | Что меняем |
|------|-----------|
| `frontend/package.json` | `@dnd-kit/core`, `@dnd-kit/utilities` |
| `frontend/src/finik/app/router.tsx` | route names `deals`, `deal`; `dealIdFromPath`, `navigateToDeal`, `navigateToDeals`; парсинг query |
| `frontend/src/finik/app/app-root.tsx` | `ROUTE_SECTION`/`ROUTE_PAGE` для `deals`, `deal` |
| `frontend/src/finik/app/nav-config.ts` | пункт «Сделки» в группе «Работа», active для `deal` |
| `frontend/src/finik/shared/api/query-keys.ts` | ключи `deals`, `deal`, `dealKanban`, `dealFeed`, `dealPipelines`, `dealTypes` |
| `frontend/src/finik/features/tasks/api/tasks-api.ts` | `useTasksQuery`, `useCreateTaskMutation`, `useUpdateTaskMutation`, `useCompleteTaskMutation` |
| `frontend/src/finik/features/invoices/api/invoices-api.ts` | фильтр `dealId`, тип `CreateInvoicePayload.dealId` |
| `frontend/src/finik/features/crm/ui/crm-settings-tab.tsx` | обёртка с подвкладками «Интеграция», «Воронки и стадии», «Типы сделок» |
| `frontend/src/finik/features/crm/api/crm-api.ts` | мутации/запросы справочников CRM (или отдельный `crm-dictionaries-api.ts`) |
| `frontend/src/finik/pages/settings/settings-page.tsx` | без нового top-level tab; убедиться, что `crm` открывается с подвкладками |
| `frontend/e2e/support/api-mock.ts` | моки `/deal-pipelines`, `/deal-types`, `/deals`, `/deals/kanban`, `/deals/{id}/feed` |

---

## 4. Фазы работ

### Фаза 0. Подготовка

1. Подтянуть актуальные `docs/architecture.md`, `docs/conventions.md`, `docs/gotchas.md`, `docs/testing.md`, `docs/frontend.md`.
2. Проверить `git status`: в репозитории есть незакоммиченные изменения прошлых задач — **не коммитить их вслепую**, работать поверх.
3. Установить frontend-зависимости:
   ```bash
   cd frontend && bun add @dnd-kit/core @dnd-kit/utilities
   ```
4. Зафиксировать, что `@gravity-ui/uikit` не экспортирует `Grid`; сетки делать CSS-grid на `Box`.
5. Убедиться, что `DocumentTemplateServiceInterface` не имеет `generate()`; генерация документа идёт через `DocumentFlow` + `PdfGeneratorInterface::document()`.

**Готово, когда:** зависимости установлены, `bun run typecheck` проходит до изменений.

---

### Фаза 1. Миграции

Порядок и имена:

1. `migrations/20261110.100000_0_0_default_create_deal_pipelines.php`
2. `migrations/20261110.101000_0_0_default_create_deal_stages.php`
3. `migrations/20261110.102000_0_0_default_create_deal_types.php`
4. `migrations/20261110.103000_0_0_default_create_deals.php`
5. `migrations/20261110.104000_0_0_default_create_deal_comments.php`
6. `migrations/20261110.105000_0_0_default_change_invoices_add_deal_id.php`
7. `migrations/20261110.106000_0_0_default_change_tasks_add_entity.php`

#### `deal_pipelines`

| Колонка | Тип | Ограничения |
|---------|-----|-------------|
| `id` | primary | |
| `name` | string(128) | NOT NULL |
| `is_default` | boolean | NOT NULL DEFAULT false |
| `sort_order` | integer | NOT NULL DEFAULT 0 |
| `created_at` | datetime | NULL |
| `updated_at` | datetime | NULL |

Инвариант «ровно одна воронка по умолчанию» — на уровне `DealPipelineService` (partial unique index не добавляем, чтобы не усложнять генератор миграций). Индекс: `(sort_order, id)`.

#### `deal_stages`

| Колонка | Тип | Ограничения |
|---------|-----|-------------|
| `id` | primary | |
| `pipeline_id` | bigInteger | NOT NULL, FK `deal_pipelines(id)` ON DELETE CASCADE, ON UPDATE CASCADE |
| `name` | string(128) | NOT NULL |
| `sort_order` | integer | NOT NULL DEFAULT 0 |
| `color` | string(16) | NOT NULL DEFAULT `#5A7DFF` |
| `created_at` | datetime | NULL |
| `updated_at` | datetime | NULL |

Индексы: `(pipeline_id, sort_order, id)`, unique `(pipeline_id, name)`.
Важно: `Cycle`-генератор не добавляет `delete/update` для FK — прописать вручную (см. `docs/gotchas.md`).

#### `deal_types`

| Колонка | Тип | Ограничения |
|---------|-----|-------------|
| `id` | primary | |
| `name` | string(128) | NOT NULL, UNIQUE |
| `color` | string(16) | NULL |
| `sort_order` | integer | NOT NULL DEFAULT 0 |
| `is_active` | boolean | NOT NULL DEFAULT true |
| `created_at` | datetime | NULL |
| `updated_at` | datetime | NULL |

#### `deals`

| Колонка | Тип | Ограничения |
|---------|-----|-------------|
| `id` | primary | |
| `title` | string(255) | NOT NULL |
| `description` | text | NULL |
| `amount` | bigInteger | NOT NULL DEFAULT 0 (копейки) |
| `currency` | string(3) | NOT NULL DEFAULT `RUB` |
| `pipeline_id` | bigInteger | NOT NULL, FK `deal_pipelines(id)` ON DELETE RESTRICT |
| `stage_id` | bigInteger | NOT NULL, FK `deal_stages(id)` ON DELETE RESTRICT |
| `type_id` | bigInteger | NULL, FK `deal_types(id)` ON DELETE SET NULL |
| `counterparty_id` | bigInteger | NULL, FK `counterparties(id)` ON DELETE SET NULL |
| `responsible_id` | bigInteger | NULL, FK `users(id)` ON DELETE SET NULL |
| `project_id` | bigInteger | NULL, FK `projects(id)` ON DELETE SET NULL |
| `contract_id` | bigInteger | NULL, FK `contracts(id)` ON DELETE SET NULL |
| `tags` | jsonb | NOT NULL DEFAULT `'[]'` |
| `due_date` | date | NULL |
| `created_at` | datetime | NOT NULL |
| `updated_at` | datetime | NULL |
| `deleted_at` | datetime | NULL |

Индексы: `(pipeline_id, stage_id)`, `(responsible_id)`, `(counterparty_id)`, `(type_id)`, `(deleted_at)`.
`stage_id` должен принадлежать `pipeline_id` — проверка в `DealService`, не в БД.

#### `deal_comments`

| Колонка | Тип | Ограничения |
|---------|-----|-------------|
| `id` | primary | |
| `deal_id` | bigInteger | NOT NULL, FK `deals(id)` ON DELETE CASCADE, ON UPDATE CASCADE |
| `content` | text | NOT NULL |
| `author_id` | bigInteger | NULL, FK `users(id)` ON DELETE SET NULL |
| `created_at` | datetime | NOT NULL |

Индекс: `(deal_id, created_at, id)`.

#### `invoices.deal_id`

- nullable `deal_id bigInteger`, FK `deals(id)` ON DELETE SET NULL, ON UPDATE CASCADE;
- индекс `(deal_id)`.

#### `tasks.entity_type` / `tasks.entity_id`

- `entity_type varchar(32) NULL`;
- `entity_id bigint NULL`;
- индекс `(entity_type, entity_id)`;
- старые задачи остаются с `NULL` — обратная совместимость.

**Проверка фазы:**
```bash
make yii migrate:up --no-interaction
make yii cycle:schema
```
Ожидаемо: схема совпадает, лишних `CURRENT_TIMESTAMP`/`varchar(255)` правок нет.

---

### Фаза 2. Domain: сущности, VO, репозитории

#### Сущности

- `DealPipeline`: `id`, `name`, `isDefault`, `sortOrder`, `createdAt`, `updatedAt`; методы `rename()`, `markDefault()`, `unmarkDefault()`, `changeSortOrder()`, `touch()`.
- `DealStage`: `id`, `pipelineId`, `name`, `sortOrder`, `color`; методы `rename()`, `changeColor()`, `changeSortOrder()`, `changePipeline()` (не использовать в UI), `touch()`.
- `DealType`: `id`, `name`, `color`, `sortOrder`, `isActive`; методы `rename()`, `changeColor()`, `changeSortOrder()`, `activate()`, `deactivate()`.
- `Deal`: поля из таблицы; методы `changeTitle()`, `changeDescription()`, `changeAmount()`, `changeCurrency()`, `moveToStage()`, `moveToPipeline()`, `linkCounterparty()`, `linkResponsible()`, `linkProject()`, `linkContract()`, `changeType()`, `changeTags()`, `changeDueDate()`, `markDeleted()`, `restore()`, `touch()`.
- `DealComment`: `id`, `dealId`, `content`, `authorId`, `createdAt`.

Требования:
- `declare(strict_types=1)`;
- сущности **не** `final` (Proxy);
- `id = 0` не использовать, только `null`;
- enum-колонок нет, только string + value object/enum при необходимости.

#### VO `DealAmount`

- хранит integer kopecks;
- `fromInt(int $amount): self` — запрет отрицательных;
- `toInt(): int`;
- `format(): string` — для тестов/презентера;
- при расчётах с процентами — `Rounding::halfUp()`.

#### Репозитории

`DealRepositoryInterface`:
```php
findById(int $id): ?Deal;
findWithDeleted(int $id): ?Deal;
/** @return PaginatedResult<Deal> */
searchPage(array $filters, PaginationParams $params): PaginatedResult;
/** @return list<Deal> */
findByStage(int $stageId): array;
countByStageId(int $stageId): int;
countByPipelineId(int $pipelineId): int;
/** @return list<array{stage_id:int,total:int,count:int}> */
kanbanTotals(int $pipelineId): array;
save(Deal $deal): void;
delete(Deal $deal): void;
```

`DealPipelineRepositoryInterface`: `findAll()`, `findById()`, `findDefault()`, `save()`, `delete()`, `unsetDefaultExcept(?int $id)`, `countDeals()`, `maxSortOrder()`.

`DealStageRepositoryInterface`: `findByPipeline(int $pipelineId)`, `findById()`, `save()`, `delete()`, `reorder(int $pipelineId, array $ids)`, `countByPipeline()`, `maxSortOrder()`, `existsNameInPipeline()`.

`DealTypeRepositoryInterface`: `findAll(bool $includeInactive = true)`, `findById()`, `save()`, `delete()`, `countDealsByType()`, `existsName()`.

`DealCommentRepositoryInterface`: `findByDeal(int $dealId)`, `save()`, `deleteByDeal()`.

Все реализации — `extends AbstractCycleRepository`, списки сортировать явно (`id ASC`, стадии — `sort_order ASC, id ASC`).

**Готово, когда:** Unit-тесты на VO и простые мутации сущностей зелёные.

---

### Фаза 3. Application-сервисы

#### `DealService`

- `create(array $data, ?int $actorId): Deal`
  - обязательные: `title`, `pipeline_id`, `stage_id`;
  - проверка: воронка существует, стадия существует и принадлежит воронке;
  - `type_id` — существует и активен (или null);
  - `counterparty_id`, `responsible_id`, `project_id`, `contract_id` — существуют, если переданы;
  - `amount >= 0`, `currency` — 3 буквы;
  - `tags` — массив строк, trim, dedupe, максимум 10, длина 1–32;
  - `responsible_id` по умолчанию — `$actorId`;
  - audit `deal.create`, событие `deal.created`.
- `update(int $id, array $data, ?int $actorId): Deal`
  - частичное обновление; смена `pipeline_id` требует `stage_id` из новой воронки;
  - audit `deal.update`.
- `moveToStage(int $id, int $stageId, ?int $actorId): Deal`
  - стадия должна принадлежать текущей воронке;
  - audit `deal.stage_changed`, событие `deal.stage_changed`.
- `moveToPipeline(int $id, int $pipelineId, ?int $stageId, ?int $actorId): Deal`
  - если стадия не передана — первая стадия новой воронки;
  - audit `deal.pipeline_changed`.
- `delete(int $id, ?int $actorId): void` — soft-delete, audit `deal.delete`.
- `restore(int $id, ?int $actorId): Deal`.
- `findById(int $id): Deal` — 404 при отсутствии/удалении.
- `findPage(array $filters, PaginationParams $params): PaginatedResult`.

#### `DealPipelineService`

- `listWithStages(): array` — воронки + стадии + `dealsCount` по стадиям (для настроек).
- `create(string $name, ?int $actorId): DealPipeline` — транзакция: воронка + первая стадия «Новая»; если это первая воронка — `is_default = true`.
- `update(int $id, array $data, ?int $actorId)` — имя, сортировка, `is_default`.
- `setDefault(int $id)` — снять флаг у остальных.
- `delete(int $id)`:
  - нельзя удалить последнюю воронку;
  - нельзя, если есть сделки (409);
  - стадии удаляются каскадом;
  - если удалена воронка по умолчанию — назначить первую оставшуюся.

#### `DealStageService`

- `create(int $pipelineId, string $name, string $color, ?int $sortOrder)` — проверка HEX, уникальности имени в воронке.
- `update(int $id, array $data)` — имя, цвет, сортировка; смена воронки запрещена.
- `reorder(int $pipelineId, array $ids)` — транзакция, все id принадлежат воронке, полный набор.
- `delete(int $id)`:
  - нельзя удалить последнюю стадию воронки;
  - нельзя, если есть сделки (409 с количеством);
  - иначе удалить.

#### `DealTypeService`

- `list(bool $includeInactive = true)`.
- `create(string $name, ?string $color, int $sortOrder, bool $isActive)`.
- `update(int $id, array $data)`.
- `delete(int $id)` — запрещено, если тип используется сделками (409); вместо удаления — `deactivate`.

#### `DealActivityService`

- `getTasks(int $dealId): array` — `TaskRepositoryInterface::findByEntity('deal', $dealId)`.
- `getDocuments(int $dealId): array` — `DocumentServiceInterface::findBySource('deal', $dealId)`.
- `getInvoices(int $dealId): array` — `InvoiceRepositoryInterface::findByDealId($dealId)`.
- `getComments(int $dealId): array` — `DealCommentRepositoryInterface::findByDeal()`.
- `getFeed(int $dealId): array` — `{tasks, documents, invoices, comments}`; каждый элемент содержит `type`.
- `taskCounts(array $dealIds): array` — `TaskRepositoryInterface::countOpenByEntityIds('deal', $dealIds)`.

#### `DealDocumentService`

- `generate(int $dealId, string $documentType, ?int $templateId, ?int $actorId): Document`.
- Маппинг: `invoice|act|contract` → `DocumentKind::Invoice|Act|Contract`.
- Вызывает `DocumentServiceInterface::create()`:
  - `number` — `DEAL-{dealId}-{documentType}-{YmdHis}`;
  - `issued_at` — сегодня;
  - `counterparty_id`, `contract_id`, `amount`, `currency`, `title`, `description`;
  - `source_entity_type = 'deal'`, `source_entity_id = dealId`;
  - `extra = ['deal_id' => $dealId, 'template_id' => $templateId]` (если `templateId` передан);
  - `created_by = $actorId`.
- PDF не генерирует: фронтенд открывает `GET /documents/{id}/pdf`.
- Если нужен именно шаблонный DOCX-рендер — отдельная задача; текущий `DocumentTemplateServiceInterface` этим не занимается.

**Готово, когда:** Unit-тесты сервисов с моками репозиториев зелёные; нет обратных зависимостей `Deal → DocumentFlow` кроме `DocumentServiceInterface`.

---

### Фаза 4. API, маршруты, DI, RBAC

#### Маршруты сделок (9)

| Метод | Путь | Имя | Доступ |
|-------|------|-----|--------|
| GET | `/deals` | `deal/index` | admin, manager, accountant |
| POST | `/deals` | `deal/create` | admin, manager |
| GET | `/deals/kanban` | `deal/kanban` | admin, manager, accountant |
| GET | `/deals/{id}` | `deal/view` | admin, manager, accountant |
| PATCH | `/deals/{id}` | `deal/update` | admin, manager |
| DELETE | `/deals/{id}` | `deal/delete` | admin, manager |
| GET | `/deals/{id}/feed` | `deal/feed` | admin, manager, accountant |
| POST | `/deals/{id}/comments` | `deal-comment/create` | admin, manager |
| POST | `/deals/{id}/documents` | `deal-document/create` | admin, manager |

Правила:
- literal `/deals/kanban` регистрировать **до** `/deals/{id}`;
- POST-маршруты — с `IdempotencyMiddleware`;
- все маршруты именованные;
- фильтры `GET /deals`: `pipelineId`, `stageId`, `typeId`, `responsibleId`, `counterpartyId`, `tag`, `search`, `page`, `perPage`;
- пагинация через `PaginationParams`, ответ `CollectionPresenter`/`PaginatedResult`;
- `GET /deals/{id}` отдаёт вложенные `pipeline` (со стадиями), `stage`, `type`, `counterparty {id,name,phone,email}`, `responsible {id,name}`, `project`, `contract`, `tags`;
- `GET /deals/kanban?pipelineId=` — `{pipeline, stages: [{stage, totalAmount, dealsCount, deals: [...]}], totals: {amount, count}}`;
- открытые задачи в карточке — из `taskCounts`, без N+1;
- `GET /deals/{id}/feed` — `{tasks, documents, invoices, comments, counts}`; каждый элемент с `type`.

#### Маршруты настроек CRM (12)

| Метод | Путь | Имя | Доступ |
|-------|------|-----|--------|
| GET | `/deal-pipelines` | `deal-pipeline/index` | admin, manager, accountant |
| POST | `/deal-pipelines` | `deal-pipeline/create` | admin |
| PATCH | `/deal-pipelines/{id}` | `deal-pipeline/update` | admin |
| DELETE | `/deal-pipelines/{id}` | `deal-pipeline/delete` | admin |
| POST | `/deal-stages` | `deal-stage/create` | admin |
| PATCH | `/deal-stages/{id}` | `deal-stage/update` | admin |
| DELETE | `/deal-stages/{id}` | `deal-stage/delete` | admin |
| POST | `/deal-stages/reorder` | `deal-stage/reorder` | admin |
| GET | `/deal-types` | `deal-type/index` | admin, manager, accountant |
| POST | `/deal-types` | `deal-type/create` | admin |
| PATCH | `/deal-types/{id}` | `deal-type/update` | admin |
| DELETE | `/deal-types/{id}` | `deal-type/delete` | admin |

Правила:
- `/deal-stages/reorder` — до `/deal-stages/{id}`;
- POST/PATCH/DELETE — с `IdempotencyMiddleware`;
- `GET /deal-pipelines` отдаёт вложенные стадии и `dealsCount` (для предупреждения при удалении);
- `GET /deal-types` по умолчанию отдаёт все типы (включая неактивные), с флагом `isActive`.

#### DI

В `config/common/di/modules.php` добавить биндинги:

```php
DealRepositoryInterface::class => CycleDealRepository::class,
DealPipelineRepositoryInterface::class => CycleDealPipelineRepository::class,
DealStageRepositoryInterface::class => CycleDealStageRepository::class,
DealTypeRepositoryInterface::class => CycleDealTypeRepository::class,
DealCommentRepositoryInterface::class => CycleDealCommentRepository::class,
DealServiceInterface::class => DealService::class,
DealActivityServiceInterface::class => DealActivityService::class,
DealDocumentServiceInterface::class => DealDocumentService::class,
DealPipelineServiceInterface::class => DealPipelineService::class,
DealStageServiceInterface::class => DealStageService::class,
DealTypeServiceInterface::class => DealTypeService::class,
```

#### RBAC

В `RbacService::DEFAULT_ROLES`:
- `manager`: префикс `deal` (полный CRUD сделок) + точные `deal-pipeline/index`, `deal-type/index` для форм;
- `accountant`: точные `deal/index`, `deal/view`, `deal/kanban`, `deal/feed`, `deal-pipeline/index`, `deal-type/index`;
- настройки (`deal-pipeline/create|update|delete`, `deal-stage/*`, `deal-type/create|update|delete`) — только `admin`.

После маршрутов:
```bash
make yii admin:sync
```
Проверить, что `RoutesAreNamedTest` не падает.

**Готово, когда:** Swagger открывается, все маршруты именованные, `admin:sync` проходит.

---

### Фаза 5. Сиды

В `src/Console/SeedCommand.php` добавить (вызывать после `seedContracts`/`seedInvoices`, из-за FK):

- `seedDealPipelines()`:
  - «Основная воронка» — `is_default = true`, `sort_order = 0`;
  - опционально «Партнёрская воронка» — для демонстрации переключения.
- `seedDealStages()`:
  - для основной: «Новая» `#5A7DFF`, «Квалификация» `#8B5CF6`, «Предложение» `#0EA5E9`, «Переговоры» `#F59E0B`, «Договор» `#F97316`, «Ожидание оплаты» `#10B981`, «Закрыта» `#22C55E`;
  - для партнёрской: 3–4 стадии;
  - idempotent upsert по `(pipeline_id, name)`.
- `seedDealTypes()`: «Продажа», «Услуга», «Подписка», «Другое»; цвета опционально.
- `seedDeals()`: 8–12 демо-сделок с разными стадиями, суммами, тегами, ответственными, контрагентами, проектами, договорами.
- `seedDealComments()`: 2–3 комментария к демо-сделкам.

Требования:
- сиды идемпотентны;
- не создавать дубликаты при повторном `make yii db:seed`;
- не использовать `DealService` для сидов, если он шлёт audit/events; использовать репозитории или DBAL.

**Проверка:**
```bash
make yii db:seed
make yii db:seed   # второй раз — без дублей
```

---

### Фаза 6. Backend-тесты

#### Unit

- `tests/Unit/Deal/DealAmountTest.php` — kopecks, negative, rounding.
- `tests/Unit/Deal/DealServiceTest.php` — create/update/move, stage not in pipeline, tags normalization, default responsible.
- `tests/Unit/Deal/DealPipelineServiceTest.php` — first pipeline default, auto first stage, cannot delete last, delete default reassigns.
- `tests/Unit/Deal/DealStageServiceTest.php` — reorder, duplicate name, cannot delete last/with deals.
- `tests/Unit/Deal/DealTypeServiceTest.php` — used type cannot delete, deactivate.
- `tests/Unit/Deal/DealActivityServiceTest.php` — feed aggregation via mocked repositories.
- `tests/Unit/Task/TaskEntityLinkTest.php` — entity type/id set/clear; invalid type rejected.

#### API (Codeception)

- `tests/Api/DealCest.php` — CRUD, пагинация, фильтры `pipelineId/stageId/typeId/tag/search`, 422 при чужой стадии, RBAC accountant read-only.
- `tests/Api/DealKanbanCest.php` — суммы/количества по стадиям, только стадии выбранной воронки, open task counts.
- `tests/Api/DealFeedCest.php` — задачи/документы/счета/комментарии в фиде, `type` у элементов.
- `tests/Api/DealPipelineCest.php` — CRUD, default invariant, cannot delete last/with deals, accountant 403.
- `tests/Api/DealStageCest.php` — CRUD, reorder, cannot delete last/with deals, цвет/валидация HEX.
- `tests/Api/DealTypeCest.php` — CRUD, used type 409, inactive type not allowed for new deal.
- `tests/Api/TaskDealLinkCest.php` — `GET /tasks?entityType=deal&entityId=...`.
- `tests/Api/InvoiceDealLinkCest.php` — `dealId` в create/response/filter.

**Команды:**
```bash
docker compose stop app frontend
make codecept -- run Unit
make test -- Api DealCest
make test -- Api DealKanbanCest
make test -- Api DealFeedCest
make test -- Api DealPipelineCest
make test -- Api DealStageCest
make test -- Api DealTypeCest
make test -- Api TaskDealLinkCest
make test -- Api InvoiceDealLinkCest
```
После тестов:
```bash
make yii db:seed
```

---

### Фаза 7. Frontend: entity, API, store

#### `entities/deal.ts`

Типы:

```ts
export interface DealPipeline { id: number; name: string; isDefault: boolean; sortOrder: number; stages: DealStage[]; }
export interface DealStage { id: number; pipelineId: number; name: string; sortOrder: number; color: string; dealsCount?: number; }
export interface DealType { id: number; name: string; color: string | null; sortOrder: number; isActive: boolean; }
export interface Deal {
  id: number; title: string; description: string | null;
  amount: number; currency: string;
  pipeline: DealPipeline; stage: DealStage; type: DealType | null;
  counterparty: { id: number; name: string; phone: string | null; email: string | null } | null;
  responsible: { id: number; name: string } | null;
  project: { id: number; name: string } | null;
  contract: { id: number; name: string } | null;
  tags: string[]; dueDate: string | null; createdAt: string; updatedAt: string | null;
}
export type DealFeedItem = DealFeedTask | DealFeedDocument | DealFeedInvoice | DealFeedComment;
```

Мапперы `dealFromApi`, `dealStageFromApi`, `dealTypeFromApi`, `dealPipelineFromApi`, `dealFeedFromApi` — snake_case → camelCase.

#### `features/deals/api/deals-api.ts`

- `useDealPipelinesQuery()` → `GET /deal-pipelines`;
- `useDealTypesQuery({includeInactive?})` → `GET /deal-types`;
- `useDealsQuery(filters)` → `GET /deals` (пагинация 50);
- `useDealQuery(id)` → `GET /deals/{id}`;
- `useDealKanbanQuery(pipelineId)` → `GET /deals/kanban`;
- `useDealFeedQuery(id)` → `GET /deals/{id}/feed`;
- `useCreateDealMutation`, `useUpdateDealMutation`, `useMoveDealMutation`, `useDeleteDealMutation`;
- `useCreateDealCommentMutation`, `useGenerateDealDocumentMutation`.

Инвалидировать: `deals`, `deal`, `dealKanban`, `dealFeed`, `dealPipelines` (после изменения стадий/сделок).

#### `shared/api/query-keys.ts`

Добавить:
```ts
deals: (filters) => ['deals', filters],
deal: (id) => ['deal', id],
dealKanban: (pipelineId) => ['deal-kanban', pipelineId],
dealFeed: (id) => ['deal-feed', id],
dealPipelines: () => ['deal-pipelines'],
dealTypes: (includeInactive) => ['deal-types', includeInactive],
```

#### `features/deals/model/deals-view-store.ts`

Zustand + `persist`:
```ts
{ view: 'kanban' | 'table'; pipelineId: number | null; setView; setPipelineId; }
```
`name: 'finik.deals.view'`.

**Готово, когда:** `bun run typecheck` проходит, хуки возвращают типизированные данные.

---

### Фаза 8. Страница `#/deals`

#### Роутинг

- `RouteName`: добавить `deals`, `deal`.
- `PATH_TO_ROUTE`: `deals: 'deals'`, `deal: 'deal'`.
- `dealIdFromPath(path)` — `/^deal\/(\d+)$/`.
- `navigateToDeal(id)` → `#/deal/{id}`.
- `navigateToDeals({view, pipelineId})` → `#/deals?view=...&pipeline=...`.
- `parseHash` должен **отрезать query string** до сопоставления с `PATH_TO_ROUTE`.
- Страница читает `view`/`pipeline` из hash; при изменении — `history.replaceState`/`location.hash` без полной перезагрузки.

#### `deals-page.tsx`

- Заголовок «Сделки», кнопка «Создать сделку».
- `DealPipelineSelect` — только если воронок > 1; выбор сохраняется в store и URL.
- `DealsViewSwitcher` — «Канбан» / «Таблица», сохраняется в store и URL.
- `KanbanBoard`:
  - `DndContext` + `useDroppable` для колонок, `useDraggable` для карточек;
  - optimistic `useMoveDealMutation`; при ошибке — откат и toast;
  - колонка: название стадии, цветная точка, сумма, количество;
  - карточка: название, контрагент, крупная сумма + валюта, дата, теги, аватар ответственного, бейдж задач;
  - клик по карточке — переход в деталку; кнопка `...` не открывает карточку (`isInteractiveRowClick`).
- `DealTable`:
  - Gravity `Table`, колонки ID, Название, Контрагент, Сумма, Стадия, Ответственный, Дата, Действия;
  - сортировка по ID/дате/сумме;
  - пагинация 50;
  - действия: открыть, изменить, удалить.
- `DealFormModal`:
  - RHF + Zod;
  - поля: название, сумма (в рублях → kopecks), валюта, воронка, стадия (зависит от воронки), тип, контрагент, ответственный, проект, договор, дата, теги, описание;
  - при смене воронки стадия сбрасывается на первую.
- Empty states: «Нет сделок» / «В этой воронке пока нет сделок».

**Готово, когда:** переключение режима и воронки сохраняется после reload; drag&drop меняет стадию; таблица листается.

---

### Фаза 9. Деталка `#/deals/{id}`

#### `deal-detail-page.tsx`

- Хлебные крошки «Сделки / {title}».
- `DealHeader`:
  - inline-редактирование названия (RHF + Zod, PATCH);
  - кнопки «Позвонить» (`tel:`) и «Написать» (`mailto:`) — disabled, если у контрагента нет телефона/email;
  - dropdown «Сгенерировать документ»: Счёт / Акт / Договор → `useGenerateDealDocumentMutation` → PDF;
  - кнопка «Создать счёт» → `POST /invoices` с `dealId`, затем переход в счёт;
  - кнопка «Удалить» с подтверждением.
- `DealProgressSteps`:
  - стадии текущей воронки;
  - текущая — цветом стадии, остальные — серые;
  - клик — `moveToStage` с подтверждением, если стадия не первая.
- `DealSidebar`:
  - стадия, сумма, валюта;
  - «Принять оплату» → создаёт счёт с `dealId` и открывает `InvoicePaymentModal`; disabled без контрагента;
  - тип сделки (Select из справочника);
  - дата завершения;
  - воронка (Select; смена — подтверждение, стадия сбрасывается на первую);
  - связанные сущности: контрагент, договор, проект (ссылки).
- `DealFeed` с вкладками:
  - **Задачи**: список задач по `entityType='deal'`, `entityId`; quick-create input; кнопки «ВЫПОЛНЕНО» / «РЕДАКТИРОВАТЬ»; выполненные — зачёркнуты;
  - **Комментарии**: список + добавление;
  - **Документы**: список документов `source_entity_type='deal'`, скачивание PDF;
  - **Счета**: счета `dealId`, статус, сумма, ссылка.
- Счётчики вкладок из `feed.counts`.

#### Reuse

- `TaskCard` / task mutations из `features/tasks`;
- `InvoicePaymentModal` из `features/invoices`;
- `documentPdfUrl` из `features/documents/api/documents-api.ts`;
- `isInteractiveRowClick` из `shared/lib/table.ts`;
- Gravity tokens для цветов; кастомный цвет стадии — inline style на чипе/точке.

**Готово, когда:** все 4 вкладки работают, бысткая задача создаётся, документ генерируется и скачивается, счёт создаётся и оплачивается.

---

### Фаза 10. «Настройки → CRM»

`frontend/src/finik/features/crm/ui/crm-settings-tab.tsx` превращается в контейнер с `Tabs`:

1. **Интеграция** — текущее содержимое (amoCRM/Битрикс24, webhook-секреты, значения по умолчанию, журнал событий). Вынести в `crm-integration-tab.tsx`, сохранить data-qa и поведение.
2. **Воронки и стадии** — `crm-pipelines-tab.tsx`:
   - слева список воронок: название, бейдж «Основная», кнопки «Сделать основной», «Переименовать», «Удалить»;
   - кнопка «Добавить воронку»;
   - справа таблица стадий выбранной воронки: цвет, название, порядок, количество сделок, действия;
   - кнопки вверх/вниз для сортировки → `POST /deal-stages/reorder`;
   - «Добавить стадию», «Изменить», «Удалить»;
   - при удалении стадии/воронки с сделками — понятная ошибка 409 и предложение сначала перенести сделки;
   - `StageFormModal`: имя, цвет (палитра 8 цветов + HEX `TextInput`), порядок;
   - `PipelineFormModal`: имя, «сделать основной».
3. **Типы сделок** — `crm-deal-types-tab.tsx`:
   - таблица: название, цвет, порядок, активен, количество сделок;
   - CRUD через `DealTypeFormModal`;
   - удаление используемого типа — 409; предложение деактивировать.

Требования:
- вкладка CRM уже существует в `settings-page.tsx` — новый top-level tab не нужен;
- настройки доступны только admin (frontend guard + backend RBAC);
- сохранить существующие data-qa для e2e внешней интеграции;
- цвета — HEX, валидация `^#[0-9A-Fa-f]{6}$`, палитра по умолчанию.

**Готово, когда:** созданная в настройках воронка/стадия сразу появляется на `#/deals`, цвет отображается, типы доступны в форме сделки.

---

### Фаза 11. Frontend-тесты

#### Vitest

- `entities/deal.test.ts` — мапперы snake_case → camelCase, feed union.
- `features/deals/model/deals-view-store.test.ts` — persist view/pipeline.
- `features/deals/ui/deal-form-modal.test.tsx` — валидация, сброс стадии при смене воронки.
- `features/deals/ui/kanban-board.test.tsx` — drag&drop вызывает mutation, откат при ошибке.
- `features/crm/ui/crm-pipelines-tab.test.tsx` — CRUD, reorder, 409.
- `features/crm/ui/crm-deal-types-tab.test.tsx` — CRUD, deactivate.

#### Playwright

- `frontend/e2e/deals.spec.ts`:
  - переключение «Канбан/Таблица», reload сохраняет режим;
  - выбор воронки сохраняется в URL;
  - открытие карточки;
  - drag&drop карточки между стадиями (mock);
  - quick-create задачи в деталке;
  - генерация документа (mock) и ссылка на PDF;
  - таблица: пагинация/сортировка.
- `frontend/e2e/crm-settings.spec.ts`:
  - открыть «Настройки → CRM → Воронки и стадии»;
  - создать воронку, стадию с кастомным цветом;
  - вернуться в «Сделки», выбрать воронку, увидеть стадию и цвет;
  - создать тип сделки, выбрать в форме сделки;
  - удаление используемой стадии — ошибка.

Моки — в `frontend/e2e/support/api-mock.ts`, по образцу существующих ролевых моков.

**Команды:**
```bash
make test-frontend
cd frontend && bun run typecheck && bun run lint
make test-e2e
```

---

### Фаза 12. Документация и статические проверки

#### Документация

- `API.md`:
  - новый раздел «Сделки (Deals)»: 9 маршрутов, параметры, примеры, коды ошибок;
  - подраздел «Настройки CRM: воронки, стадии, типы сделок»: 12 маршрутов;
  - ограничения: удаление используемой стадии/типа — 409; стадия обязана принадлежать воронке.
- `CHANGELOG.md` — секция `Unreleased`: модуль Deal, настройки CRM, миграции, frontend.
- `docs/architecture.md` — добавить `Deal` в список модулей и описать связи.
- `docs/frontend.md` — routes `deals`, `deal`, Zustand store, dnd-kit.
- `docs/crm-integration.md` — явно разделить: внешняя CRM-интеграция (webhooks) и внутренние воронки/стадии/типы; не путать `CrmEvent` с `Deal`.
- `docs/testing.md` — новые Cest/Unit/Playwright.

#### Статические проверки

```bash
make psalm
make phpstan
cd frontend && bun run typecheck && bun run lint
```

Ожидаемо: Psalm/PHPStan без новых ошибок; lint — 0 errors (существующие warnings допустимы).

---

### Фаза 13. Ручная приёмка и Definition of Done

#### Ручной сценарий

1. `make up`, `make yii migrate:up --no-interaction`, `make yii db:seed`.
2. Войти `admin@finik.local / secret123`.
3. «Настройки → CRM»:
   - создать воронку «Тестовая»;
   - добавить стадии «Лид» (`#EF4444`), «КП» (`#3B82F6`), «Оплата» (`#10B981`);
   - создать тип «Консалтинг»;
   - сделать воронку основной.
4. «Сделки»:
   - выбрать «Тестовая», режим «Канбан»;
   - создать сделку с суммой, тегами, контрагентом, ответственным, типом;
   - перетащить в «КП», обновить страницу — стадия сохранилась;
   - переключить «Таблица» — сделка видна, пагинация работает.
5. Открыть сделку:
   - изменить название inline;
   - добавить задачу, выполнить её;
   - добавить комментарий;
   - сгенерировать «Акт», скачать PDF;
   - «Создать счёт», проверить `deal_id` в ответе;
   - «Принять оплату», провести платёж.
6. Войти `manager@finik.local` — CRUD сделок доступен, настройки CRM — нет.
7. Войти `accountant@finik.local` — сделки только чтение, настройки — нет.

#### Definition of Done

- [ ] Все 7 миграций применены, `make yii cycle:schema` без расхождений.
- [ ] Нет raw SQL вне разрешённых DBAL-агрегатов с `:named`.
- [ ] Деньги — integer kopecks, `float` отсутствует.
- [ ] Задачи связаны через `entity_type/entity_id`, счета — через `deal_id`.
- [ ] Воронки/стадии/типы полностью CRUD в «Настройки → CRM».
- [ ] Кастомные цвета стадий сохраняются и отображаются.
- [ ] Теги сохраняются, фильтруются и отображаются.
- [ ] `#/deals` kanban/table, режим и воронка persist + URL.
- [ ] `#/deals/{id}`: заголовок, прогресс, sidebar, 4 вкладки, быстрое создание задачи, документы, счета.
- [ ] Drag&drop с optimistic update и откатом.
- [ ] Unit/API/Vitest/Playwright — зелёные.
- [ ] Psalm, PHPStan, typecheck, lint — без новых ошибок.
- [ ] `make yii admin:sync` выполнен, все маршруты именованные.
- [ ] `API.md`, `CHANGELOG.md`, `docs/*` обновлены.
- [ ] Демо-данные идемпотентны, повторный `db:seed` без дублей.

---

## 5. Порядок зависимостей (кратко)

```
0 подготовка
  → 1 миграции
    → 2 domain
      → 3 services
        → 4 API/DI/RBAC
          → 5 seeds
            → 6 backend tests
              → 7 frontend entity/API/store
                → 8 deals list
                → 10 CRM settings
                  → 9 deal detail
                    → 11 frontend tests
                      → 12 docs/static
                        → 13 acceptance
```

Фазы 8, 9, 10 можно вести параллельно после фазы 7, но 9 зависит от 8 (навигация/форма) и 10 (справочники в формах).

---

## 6. Риски и меры

| Риск | Мера |
|------|------|
| `migrate:generate` добавляет шум (`CURRENT_TIMESTAMP`, `varchar(255)`) | Ревью каждой миграции перед `migrate:up`; FK-actions прописывать вручную |
| `tasks.entity_type/entity_id` ломает существующие выборки | Поля nullable, старые запросы не меняются; новые фильтры только добавляются |
| `invoices.deal_id` и soft-delete сделки | FK `SET NULL` не срабатывает при soft-delete; счёт остаётся, `deal_id` указывает на скрытую сделку — фильтры должны учитывать `deals.deleted_at` |
| Удаление стадии с делами | 409 + количество сделок; UI предлагает перенести |
| Смена воронки у сделки | Сброс стадии на первую, подтверждение; иначе сделка окажется в чужой стадии |
| `parseHash` не понимает `?view=` | Явно отрезать query string, покрыть тестом |
| dnd-kit и SSR | Компоненты `'use client'`, `DndContext` только на клиенте |
| `@gravity-ui/uikit` без `Grid` | CSS-grid на `Box` |
| `DocumentTemplateServiceInterface` без `generate()` | Использовать `DocumentFlow` + `PdfGeneratorInterface::document()`; шаблонный DOCX-рендер — отдельная задача |
| N+1 по задачам на канбане | `TaskRepositoryInterface::countOpenByEntityIds()` + один запрос |
| RBAC после новых маршрутов | `make yii admin:sync` + обновить `DEFAULT_ROLES` |
| Незакоммиченные изменения прошлых задач | Не коммитить вслепую; перед PR — отдельный review |

---

## 7. Что не входит в этот этап

- Двойная запись/РСБУ-проводки по сделкам.
- Конвертация валют.
- Отдельный справочник тегов.
- Шаблонный DOCX-рендер документов сделки (используем существующий PDF).
- Автоматические стадии «успех/провал» с флагами.
- Уведомления по сделкам (можно добавить через `Notification` позже).
- Импорт/экспорт сделок в 1С.
- Массовые операции над сделками.
