# Дашборд собственника — методология («Сколько я могу вывести»)

Экран отвечает на вопрос собственника: **сколько денег можно безопасно
вывести из бизнеса, не создав кассовый разрыв**. API:
`GET /reports/owner-dashboard` (§40 API.md), печатная форма —
`GET /reports/dividend-decision/pdf`.

Идентификатор методологии в ответе: `methodology = "free_cash_reserves"`
(свободный кэш = остатки − резервы под обязательства).

Все суммы — **целые копейки** в базовой валюте (по умолчанию
`currency.default`, переопределяется `?baseCurrency=`). Нет курса на дату →
сумма в `warnings[]` (`currency_rate_unavailable`), не 422.

## Чистая прибыль (P&L)

- `profit.netProfit` — прибыль за **3 календарных месяца** до `asOf`
  (включительно), метод `cash`.
- `profit.ytdNetProfit` — прибыль с **1 января** года `asOf`.
- Обе величины **с учётом выплаченных дивидендов**: выплата собственнику —
  операция `expense` с категорией типа `dividend`; в P&L она уменьшает
  прибыль, калькулятор добавляет её обратно. Итог — прибыль **до**
  выплаты дивидендов (то, что можно распределять).

## Свободный кэш

```
freeCash = cash.total − cash.reserved.totalReserved
```

`cash.total` — сумма остатков всех кошельков на `asOf` (как в балансовом
отчёте, без ОС), пересчитанная в базовую валюту. Доступ: без
`legalEntityId` — все допущенные юрлица (`LegalEntityScope::effectiveList`).

## Фонды

```
fundsAllocated     = Σ остатков активных фондов (базовая валюта)
freeCashAfterFunds = freeCash − fundsAllocated
```

Фонды не двигают деньги: `cash.total` и `freeCash` не меняются от распределений.
`fundsAllocated` вычитается один раз — только из уже очищенного от резервов
`freeCash`. Отдельная метрика `GET /funds/free-cash` считает
`free = cash.total − fundsAllocated` (без резервов); её нельзя складывать с
`freeCash` и нельзя вычитать фонды из `cash.total` повторно. Подробно —
`docs/funds.md`.

## Резерв под обязательства (горизонт 30 дней)

`cash.reserved` — то, что **нельзя трогать**, чтобы не просрочить
обязательства:

| Статья | Источник | Окно |
|---|---|---|
| `vat` | `report/vat` → `payableVat` (НДС к уплате) | Текущий квартал (календарный), метод `accrual` |
| `payroll` | `report/payroll` → НДФЛ + взносы | Текущий месяц |
| `payrollPayable` | Невыплаченный net ФОТ (`payroll_payments` status `calculated`) | Текущий месяц |
| `scheduled` | `scheduled_payments` status ≠ paid/cancelled, `outstanding > 0` | `asOf` + 30 дней |
| `approvals` | `payment_requests` status `approved` | `asOf` + 30 дней |
| `payables` | Счета `kind=payable` с `outstanding > 0` и `dueAt ≤ asOf + 30` | `asOf` + 30 дней |

**Защита от двойного счёта:**

- Плановый платёж **с привязанным счётом** (`invoiceId !== null`) не
  входит в `scheduled` — его остаток уже в `payables`.
- Одобренная заявка **с linked scheduled payment** не входит в
  `approvals` — платёж уже в `scheduled`/`payables`.

`totalReserved` — сумма шести статей. Если `freeCash < 0` — обязательства
превышают остатки (значение на экране красным).

## Запас прочности

```
safetyMonths = freeCash / (expense_three_months / 3)
```

- `expense_three_months` — операционный расход P&L за те же 3 месяца
  (expense без переводов).
- Округление — half-up до целых месяцев.
- Расходов не было → `safetyMonths = null` (делить не на что).

## Дивидендный потенциал

```
cashShare  = freeCash × safeRatio
potential  = max(0, min(ytdNetProfit − paid, cashShare))
```

- `safeRatio` — настройка `dividend.safe_ratio` (дефолт `0.5`): какую долю
  свободного кэша можно вывести, не угрожая работе.
- `paid` — фактические выплаты YTD (операции `expense` с категорией типа
  `dividend`).
- `declared` = `paid` + открытые плановые дивиденды (scheduled payments с
  категорией типа `dividend`, ещё не оплаченные).

Формула означает: **не больше остатка прибыли года и не больше доли
свободных денег**. Потенциал ≤ 0 → выплачивать нечего.

## Категория «Дивиденды»

`db:seed` создаёт категорию типа `dividend` («Дивиденды»). Выплата —
обычная расходная операция с этой категорией; в форме операции категория
доступна для `expense`. Плановые выплаты — `scheduled_payments` с той же
категорией (попадают в `dividends.declared`).

## Печатная форма «Решение о дивидендах»

`GET /reports/dividend-decision/pdf?asOf=...` отдаёт PDF с итогами
дашборда (свободный кэш, резерв, прибыль, рекомендуемая выплата). Если
загружен активный шаблон вида `dividend-decision` (§30 DocumentTemplate) —
печатается он; встроенной формы больше нет. Без активного шаблона — `422
document_template_missing`, можно передать `?templateId=<id>`. Плейсхолдеры шаблона —
`GET /document-templates/placeholders?documentType=dividend-decision`.

## Доступ

Только роли **admin** и **accountant** (маршрут `report/owner-dashboard`).
Manager — 403: дашборд собственника не является рабочим инструментом
менеджера.

## Смежные разделы

- API-контракт: [API.md §40](../API.md#40-дашборд-собственника-сколько-я-могу-вывести-owner-dashboard)
- Отчёты: P&L (§6), книга НДС (§18), ФОТ (§25), AR/AP (§13)
- Заявки на оплату: §32, плановые платежи: §14
- Шаблоны печатных документов: §30
