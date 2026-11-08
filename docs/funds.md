# Фонды

Фонды — управленческая разметка остатка: часть денег на кошельках «закрепляется»
под цель (резерв, развитие, отпускные). Это **не отдельный кошелёк и не перевод**:
транзакции не создаются, остатки кошельков не меняются.

## Модель

- `funds` — фонд: название, цель (`target_amount`, копейки), валюта (из
  привязанного кошелька, иначе базовая), юрлицо, активность.
- `fund_allocations` — движения фонда: `amount > 0` — пополнение, `amount < 0` —
  изъятие. Ноль запрещён CHECK-ограничением. Изъятие не может превысить остаток
  фонда на дату операции.

`balance` фонда на дату — сумма всех распределений с `date <= asOf`.

## Свободные деньги

```
total     = Σ знаковых остатков кошельков на дату (в базовой валюте)
allocated = Σ остатков активных фондов (в базовой валюте)
free      = total − allocated
```

Если валюта фонда отличается от базовой, остаток пересчитывается по курсу на
`asOf`. При отсутствии курса сумма не учитывается и возвращается warning
`currency_rate_unavailable`.

`fund.safety_ratio` — динамическая настройка (не `SettingKey`), читается через
`SettingsServiceInterface::get('fund.safety_ratio')`, по умолчанию `300`
(30%). Она возвращается в `GET /funds/free-cash` как `safetyRatioPermille` и
является справочным ориентиром, а не вычитаемым резервом.

## Дашборд собственника

Дашборд (`GET /reports/owner-dashboard`) считает:

```
freeCash          = cash.total − cash.reserved.totalReserved
fundsAllocated    = Σ остатков активных фондов
freeCashAfterFunds = freeCash − fundsAllocated
```

`fundsAllocated` вычитается **один раз** и только из уже очищенного от резервов
`freeCash`; `cash.total` повторно не уменьшается. В интерфейсе метрики подписаны
явно: «Свободные деньги» (резервы) и «Свободные деньги после фондов».

## API

Полное описание — `API.md` §46. Кратко:

- `GET/POST /funds`, `GET/PATCH/DELETE /funds/{id}`
- `GET /funds/{id}/allocations`, `POST /funds/{id}/allocations`,
  `DELETE /funds/{id}/allocations/{allocationId}`
- `GET /funds/balances?asOf=&baseCurrency=`
- `GET /funds/free-cash?asOf=&baseCurrency=`

Права: admin и manager — все операции; accountant — только чтение.
