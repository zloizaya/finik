# Интеграция с Wazzup24

Wazzup24 подключает WhatsApp, Telegram, Viber и MAX к ленте Imbox Finik.
Входящие сообщения, статусы доставки и обновления каналов приходят через
webhook; исходящие текстовые сообщения отправляются из интерфейса Imbox через
Finik API. Все диалоги и сообщения хранятся в существующих таблицах Imbox
(`imbox_conversations`, `imbox_messages`, `imbox_conversation_participants`),
а служебные данные интеграции — в `wazzup_channels` и `wazzup_message_map`.

Backend-код вынесен в Composer-пакет `finik/module-wazzup`
(`modules/backend/wazzup`), namespace `App\Module\Wazzup`.

## Подключение

1. Создайте API-ключ в личном кабинете Wazzup24.
2. Откройте **Настройки → Wazzup** (доступно только `admin`).
3. Вставьте API-ключ и нажмите **«Сохранить и подключить»**.
   Ключ шифруется через `SecretBox` (`CREDENTIALS_MASTER_KEY`) и в API не
   возвращается — отдаётся только `apiKeyConfigured: true`.
4. Finik автоматически создаёт webhook-секрет и регистрирует URL
   `https://<APP_PUBLIC_BASE_URL>/wazzup/webhook/<secret>` в Wazzup
   (`PATCH /v3/webhooks`, подписки `messagesAndStatuses` и `channelsUpdates`).
5. Нажмите **«Синхронизировать каналы»** — Finik запросит
   `GET https://api.wazzup24.com/v3/channels` и сохранит каналы, их транспорт
   и состояние (`active`, `qr`, `unauthorized` и т.д.).
6. Если канал в состоянии `qr`/`unauthorized`, пересканируйте QR-код в личном
   кабинете Wazzup; Finik покажет предупреждение и обновит статус по
   `channelsUpdates`.

Fallback для окружения: `WAZZUP_API_KEY` и `WAZZUP_WEBHOOK_SECRET` (если
значение не сохранено в настройках). Мастер-ключ шифрования —
`CREDENTIALS_MASTER_KEY`.

### Публичный адрес и Portainer

`APP_PUBLIC_BASE_URL` должен содержать публичный адрес Finik со схемой и без
завершающего слэша, например `https://crm.svetona.com` (не путь `/finik-api`
и не внутренний адрес контейнера `http://app`). В `docker-compose.prod.yaml`
и `docker-compose.portainer.yaml` переменная пробрасывается в контейнеры
`app`/`migrate`; задайте её в переменных stack в Portainer или в `.env`.

Публичный путь `/wazzup/webhook/:path*` проксируется фронтендом Next.js на
backend (`FINIK_API_URL`, по умолчанию `http://localhost:8080`), поэтому при
схеме «Nginx Proxy Manager → frontend → backend» отдельный путь `/finik-api`
в `APP_PUBLIC_BASE_URL` не нужен. Если внешний reverse proxy направляет
webhook напрямую в `app`, тот же путь `/wazzup/webhook/<secret>` также
работает без дополнительной настройки.

После изменения адреса или обновления контейнера откройте **Настройки →
Wazzup** и нажмите **«Сохранить и подключить»** с пустым полем API-ключа —
Finik перерегистрирует webhook с актуальным публичным URL. В production без
`APP_PUBLIC_BASE_URL` настройки показывают ошибку, а не внутренний адрес
`http://app`.

## Webhook

```text
POST /wazzup/webhook/{secret}
Content-Type: application/json
```

Маршрут публичный (без пользовательской сессии) и защищён секретом в URL:
он сравнивается с сохранённым `wazzup.webhook_secret` через `hash_equals`.
Заголовок `Authorization` не требуется — Wazzup при проверке URL может его не
передавать. Неверный секрет или отсутствие сохранённого секрета → `401`.
Payload с `{"test": true}` обрабатывается как проверочный и возвращает
`{"ok": true, "test": true, ...}` (HTTP `200`), чтобы Wazzup успешно
завершил регистрацию webhook.

Поддерживаются события Wazzup API v3:
- `messages` — входящие и echo-сообщения (`text`, `image`, `video`, `audio`,
  `document`, `geo`, `vcard` и др.);
- `statuses` — статусы `sent`/`delivered`/`read`/`error`;
- `channelsUpdates` — состояние, транспорт и QR-данные канала;
- legacy-события `channel.create`, `channel.delete`, `channel.qr_update`.

Идемпотентность входящих сообщений: уникальность
`(conversation_id, external_message_id)` в Imbox и таблица
`wazzup_message_map` по `wazzup_message_id`; повторный webhook не создаёт
дубликат сообщения и не увеличивает счётчик непрочитанных.

## Сопоставление с CRM

При первом сообщении Finik создаёт беседу с `provider = wazzup`; в `raw_data`
сохраняются `channelId`, `chatId`, `chatType`, а `external_conversation_id`
равен `<channelId>:<chatId>`. Канал (`whatsapp`, `telegram`, `viber`, `max`,
`other`) определяется по `chatType`, включая групповые варианты
`whatsgroup`/`telegroup`/`maxgroup`.

Автоматически заполняются только пустые связи беседы:
- контакт ищется по нормализованному телефону клиента или `chatId` (для
  телефонных каналов), затем по email; существующие контакты не создаются;
- контрагент берётся из контакта или ищется по телефону/email;
- сделка привязывается только если среди открытых сделок контакта/контрагента
  нашлась ровно одна;
- ручные привязки в Imbox сохраняются.

## Исходящие сообщения

```http
POST /wazzup/message
Authorization: Bearer <токен Finik>
Content-Type: application/json

{
  "conversationId": 123,
  "text": "Ответ клиенту",
  "crmMessageId": "уникальный-id-сообщения"
}
```

Доступно ролям с правом `imbox/conversation/status` (manager, accountant,
admin). Finik отправляет запрос в Wazzup:
`POST https://api.wazzup24.com/v3/message` с `channelId`, `chatType`, `chatId`,
`text`, `crmMessageId` и сохраняет исходящее сообщение в Imbox со статусом
`sent`. Повторный запрос с тем же `crmMessageId` возвращает уже созданное
сообщение (`200`, `idempotent: true`) без повторной отправки в Wazzup.
Если `crmMessageId` не передан, Finik генерирует его автоматически.

Вложения через Finik пока не отправляются — только текст. Для ответа
используйте композер в карточке диалога Imbox; для каналов без API-ключа
показывается режим только чтения.

## API Finik

| Метод | Путь | Доступ | Назначение |
|---|---|---|---|
| `POST` | `/wazzup/webhook/{secret}` | публичный + secret в URL | события Wazzup |
| `GET` | `/wazzup/settings` | admin | статус ключа, webhook, каналов |
| `PUT` | `/wazzup/settings` | admin | сохранить API-ключ и зарегистрировать webhook |
| `GET` | `/wazzup/channels` | admin | список каналов |
| `POST` | `/wazzup/channels/sync` | admin | синхронизация каналов из Wazzup |
| `POST` | `/wazzup/message` | `imbox/conversation/status` | отправка сообщения |

Webhook-секрет и API-ключ в ответах не возвращаются. `GET/PUT /wazzup/settings`
возвращают `apiKeyConfigured`, `webhookRegistered`, `webhookRegisteredAt`,
`webhookUri`, `webhookPath`, `webhookUrl`, `webhookError`, `lastSyncAt`.

После обновления на существующей установке примените миграции и
синхронизируйте права: `make yii migrate:up --no-interaction` и
`make yii CLI_ARGS='admin:sync'`.

## Установка модуля

В `Настройки → Модули` модуль `wazzup` должен быть включён. `frontend`-пакет
`@finik/feature-wazzup` генерирует вкладку настроек через `ModuleSlot`.

## Проверка

```bash
make codecept -- run Unit --filter Wazzup
make test -- Api WazzupCest
make test -- Api ImboxCest
cd frontend && bunx vitest run packages/feature-wazzup packages/feature-imbox
```

Перед API-тестами остановите `app` и `frontend` (`docs/testing.md`).
