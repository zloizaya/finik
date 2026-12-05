# Imbox — единая лента диалогов

Imbox повторяет основной сценарий amoCRM imBox внутри Finik. На первом этапе
это **read-only импорт**: Finik забирает из amoCRM беседы и историю сообщений,
но ничего не отправляет и не изменяет в amoCRM.

## Что переносится

- беседы из `GET /api/v4/talks`;
- история сообщений из `GET /api/v4/talks/{talk_id}/messages`;
- отправитель, текст, время, тип вложения, ссылка на файл, статус доставки;
- участники беседы (клиент, сотрудник, бот);
- связи с контактом, сделкой и контрагентом по данным amoCRM.

Локально в Finik хранятся статус беседы, избранное, прочитанность и привязки к
сущностям. Эти действия не пишутся обратно в amoCRM.

## Требования amoCRM

Нужен долгоживущий токен с scope **`External chat history`** (Chats API
add-on). Scope отправки сообщений (`Sending to external chats`) не нужен.
Токен задаётся в существующей интеграции amoCRM; отдельного токена для Imbox
нет.

Если scope отсутствует, `POST /imbox/sync` вернёт ошибку доступа amoCRM.
Перевыпустите токен в amoCRM с нужным scope и сохраните его в настройках
интеграции.

## Синхронизация

```http
POST /imbox/sync
Authorization: Bearer <token>
Content-Type: application/json

{"full": true}
```

- `full: true` — полная синхронизация, история помечается прочитанной;
- `full: false`, `since: "2026-01-01T00:00:00+00:00"` — только изменённые
  беседы и новые сообщения;
- запуск доступен только роли `admin`.

Ответ:

```json
{
  "data": {
    "conversationsCreated": 1,
    "conversationsUpdated": 0,
    "messagesCreated": 120,
    "messagesUpdated": 0,
    "participantsCreated": 4,
    "participantsUpdated": 0,
    "errors": 0
  }
}
```

Синхронизация идемпотентна: беседы уникальны по `(provider,
external_conversation_id)`, сообщения — по `(conversation_id,
external_message_id)`.

## API

- `GET /imbox/conversations` — список с фильтрами `status`, `channel`,
  `provider`, `counterpartyId`, `contactId`, `dealId`, `responsibleUserId`,
  `isFavorite`, `search`, `dateFrom`, `dateTo`, `sort`, `page`, `perPage`;
- `GET /imbox/conversations/{id}` — беседа;
- `GET /imbox/conversations/poll?since=...&limit=100` — беседы, изменённые
  после указанного времени (polling);
- `GET /imbox/conversations/recent?counterpartyId=&contactId=&dealId=&limit=5`
  — последние беседы для карточек;
- `GET /imbox/conversations/{id}/messages?beforeId=&limit=50` — история,
  новые сообщения первыми;
- `GET /imbox/conversations/{id}/participants` — участники;
- `PATCH /imbox/conversations/{id}/status` — `{"status":"closed"}`;
- `POST /imbox/conversations/bulk-status` — `{"ids":[1,2],"status":"closed"}`;
- `PATCH /imbox/conversations/{id}/favorite` — `{"isFavorite":true}`;
- `POST /imbox/conversations/{id}/read` — отметить прочитанной;
- `POST /imbox/conversations/{id}/link` —
  `{"entityType":"deal","entityId":42}`;
- `DELETE /imbox/conversations/{id}/link/{entityType}` — отвязать
  `deal`, `contact` или `counterparty`.

Отправки сообщений нет: `canReply` всегда `false`, composer в интерфейсе
скрыт.

## Статусы и избранное

- `open` — открытая;
- `needs_reply` — требует ответа (новое входящее);
- `no_reply_needed` — ответ не требуется (после исходящего);
- `closed` — закрытая.

`isFavorite` — отдельный флаг, не статус. Массовые действия меняют статус
выбранных бесед.

## Видимость

Доступ наследуется от связанной сущности:

1. если беседа привязана к сделке — нужен доступ к сделке;
2. иначе к контакту — доступ к контакту;
3. иначе к контрагенту — доступ к контрагенту;
4. беседа без связей видна всем, у кого есть доступ к Imbox.

Привязка новой сущности также требует доступа к её типу. Пользователь без
доступа к сделке не видит беседу, привязанную к этой сделке.

## Frontend

- страница `#/imbox`, группа «Коммуникации»;
- три колонки: список бесед, история, карточка связей;
- фильтры по статусу, каналу, избранному и поиск;
- массовые действия и polling списка/истории каждые 5 секунд;
- блок «Диалоги» в карточках контрагента, контакта и сделки.

## Ограничения первого этапа

- нет отправки сообщений и шаблонов;
- нет webhook для новых сообщений — используется polling;
- вложения только отображаются по ссылке из amoCRM, загрузка файлов в Finik
  не поддерживается;
- реальные Telegram/MAX/Wazzup подключаются отдельными адаптерами позже.

## Проверка

```bash
make test -- Api ImboxCest
make codecept -- run Unit --filter Imbox
```

Перед API-тестами остановите `app` и `frontend`, как описано в
`docs/testing.md`.
