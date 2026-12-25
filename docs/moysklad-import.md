# Импорт из МойСклад (JSON API 1.2)

Консольная команда `import:moysklad` импортирует справочники и документы из
МойСклад в Finik через сервисный слой приложения.

## Запуск

```bash
php yii import:moysklad \
  --entity=counterparties \
  --from=2026-01-01 \
  --to=2026-12-31 \
  --limit=100 \
  --dry-run
```

Доступные опции:

| Опция | Описание |
|---|---|
| `--entity=<entity\|all>` | Сущность импорта: `counterparties`, `organizations`, `stores`, `products`, `employees`, `contracts`, `projects`, `invoices` (`invoices-out`/`invoices-in`), `payments` (`payments-in`/`payments-out`), `demands`, алиасы `invoiceout`/`invoicein`/`paymentin`/`paymentout`/`demand` или `all`. |
| `--from=YYYY-MM-DD` | Начало периода для документов. |
| `--to=YYYY-MM-DD` | Конец периода для документов. |
| `--limit=N` | Ограничить число обрабатываемых записей (для отладки, `N >= 1`). |
| `--dry-run` | Только показать/залогировать действия без записи в Finik. |
| `--force` | Обновлять запись, даже если хеш исходных данных не изменился. |

Итоговая строка в stdout:

```text
Imported: 120, Updated: 15, Skipped: 3, Errors: 2
```

Коды возврата:

- `0` — импорт завершён без ошибок;
- `1` — были ошибки обработки отдельных записей (импорт продолжился);
- `2` — критическая ошибка (нет настроек/токена, недоступен API, неверные опции).

## Настройка доступа

Токен и базовый URL берутся из настроек приложения (`settings`), а если они не
заданы — из переменных окружения:

| Настройка | Переменная окружения | По умолчанию |
|---|---|---|
| `moysklad.token` (хранится через `SecretBox`) | `MOYSKLAD_TOKEN` | — |
| `moysklad.login` | `MOYSKLAD_LOGIN` | — |
| `moysklad.password` (хранится через `SecretBox`) | `MOYSKLAD_PASSWORD` | — |
| `moysklad.base_url` | `MOYSKLAD_BASE_URL` | `https://api.moysklad.ru/api/remap/1.2` |

Поддерживается `Authorization: Bearer <token>` либо Basic Auth (`login` +
`password`), если токен не задан. Пример переменных в `.env`:

```dotenv
MOYSKLAD_TOKEN=
MOYSKLAD_LOGIN=
MOYSKLAD_PASSWORD=
MOYSKLAD_BASE_URL=https://api.moysklad.ru/api/remap/1.2
```

## Особенности клиента

- заголовки `Accept: application/json`, `Accept-Encoding: gzip`; gzip-ответы
  распаковываются автоматически;
- пагинация `limit`/`offset`: до 1000 записей на страницу, при `expand`/`fields`
  лимит автоматически снижается до 100;
- удалённые записи не возвращаются API по умолчанию; для документов период фильтруется по `moment` через `--from`/`--to`;
- `429` повторяется с учётом заголовка `X-Lognex-Retry-After` (мс) и
  экспоненциальной задержкой, `5xx` и транспортные ошибки — до 3 попыток;
- редиректы `301/302/303/307/308` выполняются вручную (до 5 переходов);
- базовый URL и адреса редиректов проверяются через `UrlGuard`.

## Идемпотентность и маппинг

Соответствие «запись МойСклад → запись Finik» хранится в таблице
`moysklad_import_map` (`entity_type`, `moysklad_id`, `finik_id`, `hash`,
`synced_at`). Повторный импорт с тем же хешем данных пропускает запись
(`Skipped`); при изменении данных запись обновляется (`Updated`), при
`--force` — обновляется даже без изменения хеша. Новые записи создаются через
`CounterpartyService`, дубли по e-mail (`409`) обрабатываются как обновление
существующего контрагента.

Лог импорта пишется в `runtime/logs/moysklad-import.log`.

## Текущая область поддержки

Реализованы справочники и документы:

- `counterparties` → `Counterparty` (`CounterpartyService`): `id`, `name`, `inn`,
  `kpp`, `ogrn`, `legalAddress`, `actualAddress`, `director`, `status`, `okved`,
  `isCustomer`/`isSupplier`, `email`, `phone`;
- `organizations` → `LegalEntity` (`LegalEntityService`): `name`, `inn`, `kpp`,
  `ogrn`, валюта (по умолчанию RUB);
- `stores` → только логируются (не создаются в Finik, учитываются как
  `Skipped`);
- `products` → `Product` (`ProductService`): `sku` (`article`/`code`/id),
  `name`, `unit`, закупочная и продажная цены в копейках, ставка НДС,
  активность;
- `employees` → `Employee` (`EmployeeService`): ФИО, должность, телефон
  (нормализуется до `+7XXXXXXXXXX`), email, дата приёма; при отсутствии данных
  используются значения по умолчанию (оклад 1 000 000 копеек, должность
  «Сотрудник»);
- `contracts` → `Contract` (`ContractService`): номер, дата подписания/начала
  действия, сумма в копейках, валюта, предмет, описание; контрагент ищется по
  связи `agent` через `moysklad_import_map`;
- `projects` → `Project` (`ProjectService`): название, код, статус, период,
  бюджет в копейках, валюта, описание, заказчик по связи через
  `moysklad_import_map`; создатель — администратор (`admin@finik.local`) или
  первый пользователь системы.

- `invoices` (`invoices-out`, `invoices-in`) → `Invoice` (`InvoiceService`):
  `invoices-out` создаёт счёт `kind = receivable`, `invoices-in` — `payable`;
  переносятся номер, даты выставления/оплаты, сумма в копейках, валюта
  (пересчитывается в RUB), контрагент, договор, юрлицо и описание;
- `payments` (`payments-in`, `payments-out`) и `demands` → `Transaction`
  (`TransactionService`): `payments-in`/`demands` создают приход, `payments-out`
  — расход; переносятся сумма, дата, описание, контрагент, проект, ставка НДС и
  признак включения НДС; кошелёк подбирается по организации/складу среди
  активных RUB-кошельков (иначе первый активный RUB-кошелёк);
- документы поддерживают фильтр периода `moment >= from 00:00:00` и
  `moment <= to 23:59:59` (по часовому поясу МойСклад); валюта, отличная от
  RUB, пересчитывается через `CurrencyService`, при недоступном курсе
  используется `rate.value` из ответа МойСклад, а при отсутствии обоих —
  пишется `warning` и запись пропускается без падения импорта.


## Денежные единицы МойСклад

В JSON API 1.2 денежные поля МойСклад (`sum`, `salePrices[].value`, `buyPrice.value`,
`budgetAmount`, суммы документов) уже передаются в **копейках** (минорных единицах),
поэтому импорт сохраняет их в Finik без умножения на 100. Курс `rate.value`
передаётся в рублях за единицу валюты и переводится в копейки (×100) для fallback-
конвертации. Курсы Finik (`CurrencyService`) имеют приоритет.

## Служебные команды

```bash
php yii wallet:create "Основной" --currency=RUB
php yii moysklad:clear
php yii import:moysklad --entity=all
```

- `wallet:create <name> [--currency=RUB] [--legal-entity-id=N]` — создать кошелёк
  (например, один дефолтный RUB-кошелёк для импорта платежей).
- `moysklad:clear` — удалить все записи, импортированные из МойСклад (по карте
  `moysklad_import_map`), и очистить саму карту импорта; удобно перед полным
  повторным импортом.

## Тесты

```bash
make codecept -- run tests/Unit/MoyskladImport
```
