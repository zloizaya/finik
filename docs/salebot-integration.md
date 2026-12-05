# Интеграция с Salebot

Двусторонняя интеграция Finik с чат-ботом Salebot:

- **Salebot → Finik**: webhook сообщений и бизнес-событий из воронки;
- **Finik → Salebot**: отправка сообщений, синхронизация клиентов, уведомления о сделках и задачах.

Интеграция включается в `Настройки → Salebot`. API-ключ хранится зашифрованным
через `SecretBox`; в ответах API возвращается только `apiKeyConfigured`.

## Подключение

1. В Salebot: **Проекты → Настройки проекта → Интеграции → Добавить API ключ**.
2. Выдайте ключу права:
   - чтение информации о клиентах;
   - изменение/удаление информации о клиентах.
3. Скопируйте ключ и вставьте его в Finik: **Настройки → Salebot → API-ключ**.
4. Нажмите «Проверить соединение».
5. Скопируйте Webhook URL из Finik и вставьте в Salebot:
   **Настройки проекта → Webhook URL**.

Webhook публичный: доступ определяется токеном в URL. Токен можно
перегенерировать; после этого обновите URL в Salebot.

## Форматы webhook

### Native-сообщения Salebot

Штатный Webhook URL проекта присылает входящие и исходящие сообщения:

```json
{
  "id": 123,
  "client": {
    "id": 456,
    "recepient": "79990000000",
    "client_type": 1,
    "name": "Иван",
    "avatar": "https://...",
    "created_at": 1684490569,
    "tag": null,
    "group": "my_bot"
  },
  "message": "Текст сообщения",
  "attachments": [],
  "message_id": 42,
  "project_id": 1,
  "is_input": 1,
  "delivered": 1,
  "error_message": null
}
```

- `is_input = 1` — входящее сообщение;
- `is_input = 0` — исходящее сообщение бота;
- дедупликация — по `id` сообщения.

Native-webhook не содержит телефона/email. Если API-ключ настроен, Finik
пытается добрать переменные клиента через `get_variables`. Если ключ недоступен,
клиент создаётся без телефона/email и может остаться несматченным.

### Custom-события из воронки

В блоке Salebot настройте **API-запрос → POST-json** на тот же Webhook URL:

```json
{
  "event_type": "client_created | deal_stage_changed | task_created",
  "event_id": "уникальный-id-события",
  "occurred_at": "2026-12-05T12:00:00+00:00",
  "client": {
    "id": 456,
    "platform_id": "79990000000",
    "name": "Иван",
    "phone": "+79990000000",
    "email": "ivan@example.com"
  },
  "data": {
    "funnel_id": "sales",
    "funnel_stage_id": "payment",
    "funnel_stage_name": "Ожидаем оплату",
    "task_title": "Позвонить клиенту"
  }
}
```

`event_id` обязателен для идемпотентности; без него используется хеш payload.

## Матчинг с CRM

Порядок:

1. существующая привязка `salebot_clients`;
2. контакт по нормализованному телефону;
3. контакт по email;
4. контрагент по email;
5. контрагент по телефону (последние 10 цифр).

Если совпадений нет, Finik создаёт контрагента (`isCustomer = true`) и контакт,
связывает их и сохраняет привязку в `salebot_clients`.

Если у контрагента ровно одна открытая сделка, она автоматически привязывается
к клиенту Salebot.

## Маппинг этапов

Событие `deal_stage_changed` должно содержать `data.funnel_id`,
`data.funnel_stage_id` и, желательно, `data.funnel_stage_name`.

- Неизвестный этап попадает в таблицу `salebot_stage_mappings` как несматченный.
- В **Настройки → Salebot → Маппинг этапов** выберите воронку и этап Finik.
- После маппинга событие меняет этап сделки через `DealService::moveToStage`.
- Если у клиента нет однозначной открытой сделки, событие сохраняется со
  статусом `skipped`, этап не меняется.

Изменение, инициированное Salebot, помечается `reason = salebot` и не отправляет
обратное уведомление в Salebot (анти-эхо).

## Исходящие уведомления

В настройках включаются отдельно:

- создание сделки;
- смена этапа сделки;
- создание задачи.

Шаблоны поддерживают подстановки:

| Событие | Подстановки |
|---|---|
| Сделка создана | `{title}`, `{amount}`, `{currency}` |
| Этап изменён | `{title}`, `{stage}`, `{amount}`, `{currency}` |
| Задача создана | `{title}`, `{dueDate}` |

Сообщение отправляется клиенту Salebot, привязанному к контакту или
контрагенту сделки/задачи. Повторная отправка подавляется по `dedupe_key`.
Ошибки Salebot логируются и не откатывают бизнес-операцию Finik.

## API Finik

| Метод | Путь | Доступ |
|---|---|---|
| GET | `/salebot/settings` | admin |
| PATCH | `/salebot/settings` | admin |
| POST | `/salebot/settings/test` | admin |
| POST | `/salebot/settings/rotate-webhook` | admin |
| POST | `/salebot/webhook/{token}` | публичный |
| GET | `/salebot/clients` | manager, accountant |
| GET | `/salebot/clients/{id}/messages` | manager, accountant |
| POST | `/salebot/clients/{id}/send-message` | manager |
| GET | `/salebot/counterparties/{id}` | manager, accountant |
| POST | `/salebot/sync/clients` | admin, manager |
| GET | `/salebot/stage-mappings` | admin, manager |
| PATCH | `/salebot/stage-mappings/{id}` | admin |
| DELETE | `/salebot/stage-mappings/{id}` | admin |

`POST /salebot/clients/{id}/send-message` поддерживает `Idempotency-Key`.

## Синхронизация клиентов

- `POST /salebot/sync/clients` — до 500 клиентов на страницу, параметры
  `afterId`, `limit`, `maxPages`;
- `make yii salebot:sync-clients --limit=500 --max-pages=20` — для больших баз.

Синхронизация идемпотентна по `external_client_id`; повторный запуск обновляет
профиль и не создаёт дублей.

## Ограничения

- Salebot не подписывает webhook. Защита — секретный токен в URL; не публикуйте
  URL в открытых источниках.
- API-ключ должен иметь права на чтение и изменение клиентов, иначе отправка
  сообщений и/или матчинг будут недоступны.
- Native-webhook не передаёт этап воронки; для смены этапа нужно custom-событие
  `deal_stage_changed`.
- Автосоздание сделки по событию Salebot не выполняется: обновляется только
  уже существующая однозначная открытая сделка.
