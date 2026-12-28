# Imbox — единая лента диалогов

Imbox повторяет основной сценарий amoCRM imBox внутри Finik. Для amoCRM доступен
**read-only импорт**: Finik забирает беседы и историю сообщений, но ничего не
отправляет и не изменяет в amoCRM. Для Wazzup24 поддержаны входящие webhook-события
и исходящие текстовые сообщения из композера Imbox — см. `docs/wazzup-integration.md`.

Backend-код вынесен в Composer-пакет `finik/module-imbox`
(`modules/backend/imbox`), namespace `App\Module\Imbox`, маршруты `/imbox/*` и
команда `imbox:import-chats` не изменились. Настройка и эксплуатация ниже
описывают актуальное поведение.

## Что переносится

- беседы из `GET /api/v4/talks`;
- история сообщений из `GET /api/v4/talks/{talk_id}/messages`;
- отправитель, текст, время, тип вложения, ссылка на файл, статус доставки;
- участники беседы (клиент, сотрудник, бот);
- связи с контактом, сделкой и контрагентом по данным amoCRM.

Локально в Finik хранятся статус беседы, избранное, прочитанность и привязки к
сущностям. Эти действия не пишутся обратно в amoCRM.

## Требования amoCRM: OAuth и scope `external_chat_history`

Imbox читает API чатов (`GET /api/v4/talks`,
`GET /api/v4/talks/{talk_id}/messages`) по **OAuth 2.0**. Нужен scope
**`external_chat_history`**; вместе с ним запрашиваются `crm`, `files` и
`notifications`.

Долгоживущий токен из `Настройки → CRM → Подключение amoCRM` остаётся только для
одноразовой миграции компаний/контактов/сделок. Он **не может** запросить
scope `external_chat_history`: у долгоживущего токена фиксированный набор
прав, поэтому для чатов используется отдельное OAuth-подключение и отдельная
таблица токенов.

OAuth Client ID и Client Secret задаются **в интерфейсе Finik**:
`Настройки → CRM → Подключение amoCRM → OAuth-приложение amoCRM`. Долгоживущий
токен и субдомен остаются в той же карточке и продолжают работать как раньше.
Секрет OAuth-приложения шифруется `SecretBox` и в API не возвращается.

Redirect URI и URL возврата во frontend **не задаются через env**: backend
вычисляет их из текущего запроса (`Host`/`X-Forwarded-Host`,
`X-Forwarded-Proto`, `Origin`/`Referer` или параметра `returnUrl`) и сохраняет
вместе с OAuth state. В настройках интеграции amoCRM нужно зарегистрировать
redirect URI для того хоста, с которого открывается Finik:

```text
https://<host>/imbox/amocrm/oauth/callback
```

Список scope фиксирован: `external_chat_history crm files notifications`.

После обновления на существующей установке примените миграции и синхронизируйте
права маршрутов: `make yii CLI_ARGS='migrate:up --no-interaction'` и
`make yii CLI_ARGS='admin:sync'`.

Access и refresh токены шифруются общим `SecretBox` (`CREDENTIALS_MASTER_KEY`).
Refresh выполняется автоматически, если access token истёк и refresh token
ещё действителен. Refresh token одноразовый: после обновления сохраняется
новая пара.

**Фактические scope берутся из токена, а не из БД.** Access token amoCRM — JWT,
в claim `scopes` перечислены реально выданные права массивом; поддерживается и
старый claim `scope` со строкой через пробел. При обмене кода, refresh и каждом
`GET /imbox/amocrm/oauth/status` Finik разбирает payload действующего
access-токена (резервный источник — `scope` из ответа OAuth) и обновляет строку
`imbox_amocrm_oauth_tokens`. Запрошенные в authorize URL
scope (`external_chat_history crm files notifications`) сами по себе не
считаются выданными. Если реальный список получить не удалось, scope считается
неизвестным: статус помечается `invalid`, `hasChatHistoryScope=false`,
`reauthRequired=true`.

Если OAuth-приложение не настроено, `GET /imbox/amocrm/oauth/status` вернёт
`configured: false` и список незаполненных полей карточки подключения, а
карточка «Подключение amoCRM» в «Настройки → CRM → Интеграция» покажет
администратору понятное предупреждение.

Если `POST /imbox/sync` получает от amoCRM **401/403** или в фактических
scope нет `external_chat_history`, API возвращает **403** с
`error_data.code = amocrm_scope_missing`/`amocrm_oauth_required` и ссылкой
`reauthUrl = /imbox/amocrm/oauth/start`. Для 401/403 нужно заново пройти
OAuth-авторизацию. Отдельно обрабатывается **403 `Invalid scope`** от
`GET /api/v4/talks/{id}/messages`: подключение сразу помечается `invalid`,
`external_chat_history` убирается из сохранённых scope, ошибка сохраняется в
`last_error`, а статус в UI перестаёт показывать подключённый доступ. Если
тариф amoCRM не включает историю внешних чатов, возвращается **422**
`amocrm_tariff_scope_unavailable` — это ограничение тарифа, повторная
авторизация не поможет.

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
- запуск доступен только роли `admin`;
- при 401/403 от amoCRM или отсутствии scope `external_chat_history` —
  `403` с инструкцией повторить OAuth; при недоступном по тарифу scope —
  `422`.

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

- `GET /imbox/amocrm/oauth/status` — состояние OAuth-подключения (admin):
  `configured`, `missingConfiguration`, `status`, `scopes`, `reauthRequired`;
- `GET /imbox/amocrm/oauth/start?returnUrl=...` — начать OAuth (admin):
  редирект на amoCRM либо
  `{"authorizeUrl","callbackUri","frontendReturnUrl"}` при
  `Accept: application/json`; callback URI вычисляется из текущего хоста,
  URL возврата сохраняется в state;
- `GET /imbox/amocrm/oauth/callback` — публичный callback amoCRM; проверяет
  одноразовый `state`, обменивает `code` на токены и сохраняет их;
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
- `PATCH /imbox/conversations/{id}/responsible` —
  `{"responsibleUserId":1}` или `{"responsibleUserId":null}` для снятия
  назначения (требуется право `imbox/conversation/responsible`);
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
- справа — единая панель свойств со вкладками «Клиент», «Сделки»,
  «Обращение» и «Заметка»; активная вкладка сохраняется в URL (`?tab=`) и
  localStorage;
- фильтры по статусу, каналу, избранному и поиск;
- массовые действия и polling списка/истории каждые 5 секунд;
- блок «Диалоги» в карточках контрагента, контакта и сделки;
- сообщения виртуализированы и упорядочены по стабильной последовательности
  `id ASC` (независимо от задержки webhook); `createdAt` используется для
  времени и разделителей дат («Сегодня», «Вчера», дата). Дубликаты по `id`
  объединяются, новые сообщения дописываются вниз без перестановки истории;
- сообщения клиента отображаются слева, сотрудника — справа; подряд идущие
  сообщения одного автора объединяются в группу (аватар и полное имя только у
  первого, время и статус — у каждого). У длинных имён нет обрезания, у
  сообщений с ошибкой отправки показывается «Ошибка» и кнопка «Повторить»;
- ссылки кликабельны, при прокрутке вверх доступна кнопка «К последнему
  сообщению», история подгружается порциями по `beforeId` с сохранением
  позиции прокрутки;
- во вкладке «Свойства → Клиент» показываются только данные привязанного
  клиента (с действием «Отвязать»), а при отсутствии клиента — кнопка
  «Добавить» и выбор существующего контакта; блок «Сущность не привязана» /
  «Не привязано» убран;
- offcanvas-форма создания клиента автоматически предзаполняется известными
  данными из участника диалога (`GET /imbox/conversations/{id}/participants`):
  ФИО, телефон, email; при их отсутствии используются безопасные fallback —
  имя из входящего сообщения, телефон из `chatId` и контрагент диалога.
  Введённые пользователем значения не перезаписываются; после создания
  контакт (`POST /contacts`) автоматически привязывается к диалогу через
  `POST /imbox/conversations/{id}/link`;
- во вкладке «Свойства → Обращение» ответственного можно назначить или снять
  через `PATCH /imbox/conversations/{id}/responsible` (селектор пользователей
  и «Не назначен»); неинформативные поля «Категория» и «Приоритет» удалены;
- если ответ из Finik недоступен, вместо формы показывается объяснение причины
  и действия (привязать сделку, добавить заметку, открыть amoCRM);
- во вкладке «Сделки» — сделки контакта и компании, создание новой сделки с
  подтверждением и привязка к беседе, если у неё ещё нет сделки;
- закрытие обращения и создание сделки требуют подтверждения; вкладки
  доступны с клавиатуры, а на мобильных действия имеют touch-target ≥ 44px;
- предупреждение и кнопка повторной авторизации OAuth amoCRM показываются
  только в «Настройки → CRM → Интеграция» (карточка «Подключение amoCRM»);
  на странице Imbox баннера OAuth нет.

## Импорт исторических чатов из CSV

Если история чатов уже выгружена из amoCRM в CSV, её можно загрузить
консольной командой:

```bash
php /app/yii imbox:import-chats \
  --file=/path/chats.csv \
  --dry-run
```

Формат файла — выгрузка со столбцами `Дата`, `Направление`, `Автор`, `Роль`,
`Канал`, `Сущность`, `ID`, `Название`, `Контакт`, `Телефон`, `Ответственный`,
`Этап`, `Текст`, `Медиа`, `Номер беседы`, `Ссылка`. Одна строка — одно
сообщение; беседы группируются по `Номер беседы`.

- `--dry-run` — только разбор и отчёт, без записи;
- `--limit=N` — ограничить число бесед для пилота;
- `--status=closed|auto|open|needs_reply|no_reply_needed` — статус новых
  бесед (по умолчанию `closed`, `auto` — по последнему сообщению);
- `--force-status` — перезаписать статус уже существующих бесед;
- `--include-empty` — импортировать сообщения без текста и медиа;
- `--responsible-map=map.json` — явное сопоставление
  `{"Имя ответственного": finikUserId}`;
- `--backfill-responsible` — только обновить ответственных у уже
  импортированных бесед;
- `--account-id=...` — account_id amoCRM, если его не удаётся определить из
  подключения;
- `--skip-downloads` — не скачивать вложения из amoCRM, сохранить только
  ссылки.

Импорт идемпотентен: повторный запуск обновляет существующие беседы,
сообщения и участников, не создавая дубликатов. Ответственный ищется сначала
среди пользователей Finik по ФИО, затем в `crm_user_mappings`; если не найден,
беседа импортируется без ответственного, а имя сохраняется в `rawData`.
Несопоставленные сделки импортируются как беседы без привязки к сделке.

При обычном импорте (без `--dry-run` и `--skip-downloads`) ссылки из столбца
`Медиа` скачиваются из amoCRM в хранилище Finik (`imbox_attachments`,
`IMBOX_ATTACHMENT_STORAGE_PATH`). Используется OAuth-подключение Imbox со
scope `files`. Ошибка скачивания не откатывает импорт беседы: вложение
получает статус `failed`, а повторный запуск импорта повторяет попытку
(`pending`/`failed`). Успешно скачанные файлы получают статус `downloaded` и
отдаются через защищённый API Imbox.

## Wazzup24

Wazzup подключается отдельным модулем `finik/module-wazzup`: входящие сообщения
и статусы приходят через webhook, каналы синхронизируются через Wazzup API v3,
исходящие текстовые сообщения отправляются из композера Imbox. Настройка —
**Настройки → Wazzup** (только admin). Подробнее: `docs/wazzup-integration.md`.

## Ограничения

- для amoCRM отправка сообщений и шаблонов недоступна — используется read-only
  импорт и polling;
- для Wazzup доступна отправка только текста (без вложений), а контакты и сделки
  автоматически не создаются — только сопоставляются существующие;
- реальные Telegram/MAX/другие каналы без адаптера подключаются отдельными
  адаптерами позже.

## Проверка

```bash
make test -- Api ImboxCest
make codecept -- run Unit --filter Imbox
```

Перед API-тестами остановите `app` и `frontend`, как описано в
`docs/testing.md`.
