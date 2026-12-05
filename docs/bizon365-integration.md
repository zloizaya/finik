# Интеграция Bizon365

Finik читает данные из Bizon365 API v2 и сохраняет вебинары, зрителей и
заказы для аналитики. Интеграция **односторонняя**: в Bizon365 ничего не
записывается, webhook не используется — только синхронизация по запросу.

## Настройка

1. В Bizon365 получите API-токен (`X-Token`) и идентификатор проекта.
2. Откройте **Настройки → Bizon365** (доступно администратору).
3. Укажите `Project ID`, вставьте токен и включите интеграцию.
4. Нажмите **«Проверить подключение»** — Finik запросит список проектов
   Bizon365 и покажет результат.
5. На странице **«Вебинары Bizon365»** запустите синхронизацию.

Токен хранится в таблице `bizon365_settings` в зашифрованном виде
(`SecretBox`, поле `api_token_encrypted`). В API возвращается только флаг
`tokenConfigured`, сам токен никогда не отдаётся.

## Таблицы

- `bizon365_settings` — одна строка настроек: `project_id`,
  `api_token_encrypted`, `is_enabled`, `last_sync_at`.
- `bizon365_webinars` — вебинары: `external_id`, `type` (`live`/`auto`),
  `title`, `started_at`, `synced_at`, `raw_report`.
- `bizon365_viewers` — зрители: `webinar_id`, `external_viewer_id`, email,
  телефон, длительность просмотра, `finished`, UTM-метки, `raw_data`,
  `counterparty_id`, `contact_id`. Уникальность — по паре
  `(webinar_id, external_viewer_id)`.
- `bizon365_orders` — заказы: `external_order_id`, `amount_kopecks`, `status`,
  дата заказа, `counterparty_id`, `raw_data`. Сумма хранится в копейках.

Новых колонок в `counterparties`, `contacts` и `deals` нет: связи хранятся
в Bizon-таблицах.

## API

### Настройки — только admin

```text
GET   /bizon365/settings
PATCH /bizon365/settings
POST  /bizon365/settings/test
```

`PATCH` принимает `enabled`, `projectId`, `apiToken` (write-only; пустая
строка очищает токен).

### Синхронизация — admin и manager

```text
POST /bizon365/sync/webinars
POST /bizon365/sync/webinars/{id}/viewers
POST /bizon365/sync/orders
POST /bizon365/sync/match
GET  /bizon365/sync/status
```

`sync/webinars` забирает список вебинаров. `sync/webinars/{id}/viewers`
загружает зрителей конкретного вебинара. `sync/orders` принимает
необязательные фильтры `from`, `to`, `status`, `search`. `sync/match`
сопоставляет зрителей и заказы с CRM.

### Отчёты — admin и manager

```text
GET /bizon365/webinars?type=&from=&to=&page=&perPage=
GET /bizon365/webinars/{id}/viewers?page=&perPage=
GET /bizon365/orders?counterpartyId=&from=&to=&page=&perPage=
GET /bizon365/counterparty/{id}
```

Последний маршрут возвращает метрики активности контрагента, последние
вебинары и заказы для карточки контрагента.

## Матчинг

Матчинг выполняется по email и телефону:

- email приводится к нижнему регистру;
- телефон нормализуется до `+7XXXXXXXXXX` (10 цифр → `+7`, 11 цифр с `8` →
  `+7`);
- сначала ищется контакт, затем контрагент;
- если у контакта есть `counterpartyId`, используется он;
- для заказов заполняется только `counterparty_id`, для зрителей — ещё и
  `contact_id`;
- новые контрагенты и контакты не создаются;
- при конфликте ссылок результат помечается как ambiguous, уже заполненные
  связи не перезаписываются.

## CRM Automation

В снимке контрагента доступны поля:

- `bizon365.last_webinar_at` — дата последнего вебинара;
- `bizon365.webinars_attended_count` — количество посещённых вебинаров.

В снимке сделки:

- `bizon365.related_orders_total` — сумма **всех** заказов контрагента сделки
  в копейках, без фильтра по статусу.

После успешной синхронизации вебинаров публикуется бизнес-событие
`bizon365.webinar_synced`.

## Ограничения

- Только чтение из Bizon365; обратной записи и webhook нет.
- Bizon365 ограничивает размер страницы (обычно до 100 записей) и частоту
  запросов; клиент делает до трёх попыток при `429`/`5xx`.
- Схема ответов Bizon365 может отличаться между проектами; парсер устойчив
  к вариантам `reports`/`items`, `viewers`/`visitors`, но при появлении новых
  полей требуется проверка на реальном токене.
- Если у зрителя нет стабильного `userId`, используется детерминированный
  хеш от email/телефона/имени. Это позволяет повторной синхронизации
  обновлять ту же запись, а не создавать дубликат.
