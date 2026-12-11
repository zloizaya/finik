# Интеграция с amoCRM / Битрикс24 — методология и эксплуатация

Внешняя CRM сообщает Finik о **выигранной сделке** — Finik заводит на неё
**плановый платёж** (`ScheduledPayment`, направление `in`), который потом
виден в платёжном календаре и участвует в прогнозе кассовых разрывов.
Проигранная сделка отменяет ранее созданный плановый платёж, смена стадии
обрабатывается опционально.

API: `POST /crm/webhook/{provider}/{secret}` (§43 API.md). Журнал —
`GET /crm/events`, состояние провайдеров — `GET /crm/providers`, настройки —
`PATCH /crm/settings`.

Ядро: `modules/backend/crm/` (`finik/module-crm`); драйверы — отдельные
пакеты `modules/backend/crm-amocrm/` и `modules/backend/crm-bitrix24/`.
Таблица `crm_events` (журнал событий), unique-индекс
`(provider, external_id, event_type)` защищает от дублей при ретраях CRM.

## Как это работает

```
CRM (amoCRM / Битрикс24)
      ↓  событие сделки (JSON) на webhook
POST /crm/webhook/{provider}/{secret}
      ↓  неизвестный провайдер → 404
      ↓  секрет в URL → 401
      ↓  провайдер выключен → 403
      ↓  X-Signature (если есть) → 401
      ↓  разбор payload → CrmWebhookEvent (иначе 422)
CrmEventProcessor
      ↓  запись в crm_events (дедуп по unique-индексу)
      ↓  deal_won  → ScheduledPaymentService::create(... in ...)
      ↓  deal_lost → отмена planned-платежа
      ↓  deal_stage_changed → обновление/создание по настройке
202 Accepted {accepted, duplicate, eventId, status, scheduledPaymentId, …}
```

Webhook **всегда отвечает `202`** для принятых/повторных/штатно-пропущенных
событий: CRM повторяет доставку, если не получила 2xx, поэтому результат
обработки передаётся в теле (`status`, `message`), а не кодом. Не-202
возвращаются только на ошибки аутентификации/разбора (см. порядок выше).

## Типы событий

| `event_type` | Что делает Finik |
|---|---|
| `deal_won` | Создаёт плановый платёж `in`. Дата = `deal.closes_at` или `сегодня + crm.default_due_days`. Сумма обязательна (`> 0`). Контрагент резолвится по ИНН → email → названию, при отсутствии — создаётся (`isCustomer: true`). |
| `deal_lost` | Ищет `deal_won` той же сделки (`provider` + `externalId`); если платёж ещё `planned` — переводит в `cancelled`. Иначе — `skipped`. |
| `deal_stage_changed` | Обрабатывается только при `handleStageChanged=true`. Иначе — `skipped`. При включении: обновляет `planned`-платёж (срок) или создаёт новый. |

## Статусы журнала

| `status` | Значение |
|---|---|
| `received` | Запись создана, обработка ещё не завершена (транзитный). |
| `processed` | Обработано: платёж создан/отменён. |
| `skipped` | Штатно пропущено: нет суммы, нет связанного платежа, платёж уже не `planned`, событие не по настройке. |
| `failed` | Непредвиденная ошибка (домен пометил и вернул `202` с `status=failed`). |

## Идемпотентность

Повторная доставка события (`provider` + `externalId` + `event_type`) не
создаёт дубль. В ответе `duplicate: true` и те же id, что при первом разборе.

## Настройки

Ключи в таблице `settings` (динамические, не `SettingKey`):

| Ключ | Дефолт | Значение |
|---|---|---|
| `crm.provider.enabled.{amocrm\|bitrix24}` | `false` | Приём webhook'ов провайдера включён |
| `crm.webhook_secret.{provider}` | — | Секрет в URL webhook'а (в БД зашифрован `SecretBox`) |
| `crm.default_due_days` | `0` | Сдвиг срока платежа вперёд от «сегодня», дней (`0..3650`) |
| `crm.default_wallet_id` | — | Кошелёк платежа по умолчанию |
| `crm.handle_stage_changed` | `false` | Обрабатывать `deal_stage_changed` |

`PATCH /crm/settings` меняет только переданные поля. `enabled`,
`webhookSecret`, `generateSecret` требуют `provider`. Пустой `webhookSecret`
удаляет секрет; `generateSecret: true` возвращает новый секрет в ответе
**один раз**.

## Подключение CRM

### amoCRM

1. Сгенерировать секрет: `php ./yii crm:webhook:generate amocrm`
   (покажет готовый URL; секрет можно посмотреть `--show`).
2. Включить провайдер:
   `PATCH /crm/settings {"provider":"amocrm","enabled":true}`.
3. Создать webhook в amoCRM на изменение сделки, URL —
   `https://<finik-host>/crm/webhook/amocrm/{secret}`.
4. (Опционально) задать `defaultWalletId` и `defaultDueDays`.

### Битрикс24

1. Сгенерировать секрет: `php ./yii crm:webhook:generate bitrix24`.
2. Включить провайдер:
   `PATCH /crm/settings {"provider":"bitrix24","enabled":true}`.
3. Настроить исходящий webhook на `ONCRMDEALUPDATE`, URL —
   `https://<finik-host>/crm/webhook/bitrix24/{secret}`.
4. Finik различает выигрыш/проигрыш/стадию по `data.FIELDS.STATUS_ID`
   (`WON` → `deal_won`, `LOSE`/`REFUSE` → `deal_lost`, прочее → стадия).

## Формат payload

### Канонический

```json
{
  "event": "deal_won",
  "deal": { "id": "123", "name": "Сделка", "amount": 1500.50, "currency": "RUB", "closes_at": "2026-11-01" },
  "counterparty": { "name": "ООО Ромашка", "inn": "7701234567", "email": "a@b.ru", "phone": "+79001234567" }
}
```

### amoCRM — синонимы полей

| Поле | Синонимы |
|---|---|
| Тип | `event`, `type`, `webhook_type` (`deal_won` / `lead_won` / `success`, `deal_lost` / `refuse`) |
| Внешний id | `deal.id`, `dealId`, `deal_id`, `id` |
| Сумма | `deal.amount`, `amount`, `price` |
| Валюта | `deal.currency`, `currency` (по умолчанию `RUB`) |
| Дата закрытия | `deal.closes_at`, `closes_at`, `close_date` |
| Контрагент | `counterparty.name\|email\|phone\|inn` (или плоские `name`/`email`/`phone`/`inn`) |

Сумма принимается в рублях с копейками (`1500.50`, `"1 500,50"`) и
приводится в копейки.

### Подпись

Заголовок `X-Signature` — **необязательный**: если передан, проверяется
`hash_hmac('sha256', rawBody, secret)` (hex, регистр не важен). Без заголовка
подпись не проверяется (не все CRM умеют подписывать доставку).

## Эксплуатация

- `php ./yii crm:webhook:generate <provider> [secret] [--show] [--clear]` —
  задать/показать/очистить секрет.
- `php ./yii crm:event:replay <id>` — повторно обработать событие из
  журнала (например, после устранения причины `failed`).

## Ограничения

- SDK CRM в ядро не тянется: интеграция построена на реестре провайдеров и
  нормализации payload, новых внешних зависимостей нет.
- Контактное лицо хранится в карточке контрагента (`email`, `phone`), но
  сопоставление идёт по ИНН → email → названию; по телефону **не
  сопоставляется**.
- Обратные записи в CRM (например, «платёж исполнен») не передаются —
  интеграция односторонняя.
