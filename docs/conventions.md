# Conventions

## Деньги
- Суммы — **целые копейки**, `float` запрещён.
- Округления — только через `src/Shared/Domain/Money/Rounding.php`
  (`halfUp`/`percentOf`/`assertPercent`).
- Форматирование — `MoneyFormatter` (копейки → «1 234,56 ₽»),
  `MoneyInWords` — прописью.
- `Money` VO опционально несёт валюту (`?string $currency`);
  `add`/`subtract` при разных известных валютах — `MoneyCurrencyMismatchException` (422).
- OpenAPI-схема `MoneyMinor` (int64, JS-safe `±2^53−1`) применена к 33
  денежным полям request-body.

## Знаки
- `transactions.amount`: income > 0, expense > 0 (положительный), transfer —
  исходящая нога < 0, входящая > 0.
- Прочие денежные поля (invoices, payroll, fixed assets, budget plans,
  scheduled payments) — **неотрицательные**.
- `currency_rates.rate > 0`; `budget.threshold_percent` — 0..100.
- Конвенция закреплена CHECK-констрейнтами (миграция
  `20261010.100000_default_add_check_constraints`).

## Даты
- Правило валидации — `Yiisoft\Validator\Rule\Date\Date` (подпапка `Date/`),
  `new Date(format: 'php:Y-m-d')`.
- Даты в API — `Y-m-d`; в ответах — `DATE_ATOM` (ISO 8601) где явно указано.
- Расчёт дат в сервисах — через `DateTimeImmutable` (+`modify('+1 month')`),
  не через `strtotime`/`date`.

## Статусы
- **Не использовать `#[Column(type: 'enum')]`** — БД получает varchar,
  Cycle падает на гидратации (`Can't hydrate an entity…`). Паттерн:
  `#[Column(type: 'string', length: N)] private string $status;` +
  конверсия `Enum::from($this->status)` / `$enum->value` в геттере/переходе.
- Enum-ы — string-backed (`BackedEnum`).

## Сортировка
- **Все списки — в стабильном порядке.** `findAll([], ['id' => 'ASC'])`;
  без `ORDER BY` Postgres меняет порядок после `UPDATE` (строка «переезжает»).
- Транзакции/дашборд сортируют на клиенте — их можно не трогать.

## Валидация
- `StringValue` без `max` — длины задаются отдельным `Length`.
- `BooleanValue` принимает только `"1"`/`"0"` (multipart-поля всегда строки).
- `Length` запрещает `min === max` — для фиксированной длины `exactly:`.
- Опциональные поля — `skipOnEmpty: true` **или** правило собирается по
  `array_key_exists` в PATCH (иначе отсутствующее поле валидируется как null
  → 422).
- `null` в PATCH-значении = очистить поле; отсутствующий ключ = не трогать.
- `Integer(min: 1, skipOnEmpty: true)`: пустые query-значения отсекать `''`
  до `(int)` (иначе 422/404).

## Репозитории
- Контракты — в `Domain/Repository`, реализации — `Infrastructure/Repository`.
- `Cycle\ORM\Select::fetchAll()` и `Select\Repository::findAll()` возвращают
  `iterable` — конвертировать `iterator_to_array(..., false)` с
  `/** @var list<T> $var */` (для явного типа элементов коллекции).
- `Cycle\ORM\Select` не имеет `whereNull` — `where('col', null)`.

## Контроллеры
- Базовые презентеры — `src/Api/Shared/`.
- Для списков использовать `CollectionPresenter(new ItemPresenter())`.
- Параметры пути — `#[RouteArgument] int $id`.
- JSON-тело — `getParsedBody()`.
- Публичные эндпоинты — `security: [[]]` в OpenAPI; в `PUBLIC_ROUTES`
  AccessControlMiddleware.

## Именование
- Модули — PascalCase (`Wallet`, `Counterparty`).
- Роуты — `module/action` (`wallet/view`), имя = RBAC-право.
- Таблицы — snake_case (`wallet`, `category`, `transactions`,
  `counterparty`, `contracts`, `invoices`).
- Ключи настроек — `dot.notation` (`vat.rate`, `currency.default`,
  `bot.provider.enabled.telegram`).

## Конвенции модулей

### Расчёт и округление
- НДС (Vat): half-up через `VatService::percentage()`, `MINOR_UNITS=100`,
  ставка вне 0..100 → `VatInvalidRateException` (422).
- ФОТ (Payroll): статутный расчёт по эффективной политике (выбирается по
  `periodEnd`) и производственному календарю за год периода. Ставки — в
  базисных пунктах, суммы — в копейках, half-up через `Rounding`. НДФЛ —
  прогрессивный нарастающим итогом с начала года (с ежемесячным вычетом из
  профиля и вычетом ранее удержанного), взносы — нарастающим итогом с
  предельной базой и тарифом; `net = gross − ndfl`. Оклад сотрудника и активных трудовых договоров — гросс до НДФЛ: районный коэффициент и пропорция по рабочим дням применяются к gross, НДФЛ считается с gross; при НДФЛ силами сотрудника удержания нет (`ndfl = 0`, `gross = net`). период внутри одного
  календарного месяца. Нет политики/календаря — `422` с кодами
  `payroll_policy_missing` / `production_calendar_missing`. Не-RUB сотрудники
  идут legacy-путём 13 %/30 % с предупреждением в `breakdown`; старые
  начисления без `breakdown` не пересчитываются автоматически.
- Больничные (Payroll, `sick_leaves`): средний дневной заработок = сумма
  доходов за 2 календарных года до года начала / 730 (авто из неотменённых
  начислений, ручной override на год, лимиты `sickLeaveBaseLimits`), не ниже
  дневного МРОТ (`МРОТ × 24 / 730`); процент по стажу 60/80/100 (≤59 / ≤95 /
  ≥96 мес.) или фиксированный по причине (`sickLeaveCauseRatesBps`). Первые
  `sickLeaveEmployerPaidDays` дней — доля работодателя, остальные —
  информационная доля СФР; при `sickLeaveMonthlyReferenceLimitKopecks` лимит
  месяца делится пропорционально долям. НДФЛ по частям (прогрессия политики
  без вычета), взносы только на долю работодателя с предельной базой; в ФОТ
  включается только доля работодателя, СФР остаётся в `breakdown` как
  `sfrInformational` (`includedInGross: false`). Рабочие дни больничного
  объединяются с отсутствиями (без двойного вычета). Утверждённые больничные
  пересекающиеся с выплаченным начислением не пересчитывают его, а дают
  предупреждение; отмена такого больничного — `409`.
- Амортизация (FixedAsset): `linear` = `(initial − residual) / months`,
  `reducing_balance` = `book × 2 / months`; сумма ограничена остаточной;
  идемпотентно (unique `(asset_id, period_start)`).
- Отпускные (Payroll, `vacation_calculations`): средний заработок за
  `vacationAverageMonths` (12) месяцев, вес полного месяца 29,3 дня
  (`vacationAverageDaysTenths=293`), неполные месяцы — пропорционально дням
  неотменённых начислений; исключения — `vacationExcludedLineCodes`,
  `vacationExcludedPaymentIds`, `vacationExcludedPeriods`; ручные
  `manualEarningsKopecks`/`manualAverageDailyKopecks`. `gross =
  halfUp(avgDaily × days)`, НДФЛ/взносы — `PayrollTaxCalculator`. Пересечение
  активных отпусков → `409` `vacation_overlap`. Утверждённые/выплаченные
  отпуска вычитают рабочие дни оклада без двойного учёта связанного Absence.
- Пособия (Payroll, `employee_benefits`/`benefit_accruals`): режим
  `informational` (по умолчанию; без расходов, НДФЛ, взносов и удержаний) или
  `employer_paid` (налоги по `benefitEmployerNdflTaxable`/
  `benefitEmployerContributionBase`). Беременность/роды: 2 года
  (`benefitBaseLimits`, fallback `sickLeaveBaseLimits`) / `(730 − excludedDays)`,
  100 %, МРОТ-минимум, 140/156/194 дня (`maternityDays*`). Уход до 1,5 лет:
  40 % (`childcareRateBps`), минимумы по `childOrder` и максимум
  (`childcareMin*`/`childcareMaxKopecks`), месячный график. Ручная сумма
  распределяется пропорционально графику.
- Расчёт при увольнении (Payroll, `severance_calculations`): средний дневной =
  доход 12 месяцев / рабочие дни производственного календаря;
  `severanceAmount = avgDaily × severanceDays × multiplierBps / 10000`;
  освобождено `severanceExemptLimitKopecks` или `avgDaily × days ×
  severanceExemptMonths` (по умолчанию 3), превышение и компенсация отпуска
  облагаются. Неиспользованные дни отпуска — вручную или
  `annualVacationDays − утверждённые/выплаченные отпуска за год`.
- Удержания (Payroll, `enforcement_documents`/`enforcement_withholdings`):
  база — post-NDFL net; `claimed = due + arrearsBefore`; общий кап
  `enforcementMaxWithholdingBps` (5000 = 50 %) или
  `enforcementMaxWithholdingArrearsBps` (7000 = 70 %) при долге; ограничение
  документа `maxWithholdingBps`; приоритеты (меньше — выше) и пропорциональное
  распределение внутри приоритета; остаток — `arrearsAfter`. `netAmount`
  сохраняется (`gross − НДФЛ`), добавляются `deductionAmount` и
  `payableAmount = netAmount − deductionAmount`; выплата создаёт расход на
  `payableAmount`. При выплате удержания `transferred`, при отмене —
  `cancelled`.
- НДФЛ-отчётность (Payroll, `payroll_income_entries`): единый регистр по
  зарплате/отпускным/расчёту при увольнении/пособиям `employer_paid`
  (информационные не входят), коды доходов из `ndflIncomeCodes`; legacy
  начисления выводятся из сохранённых полей с `legacy=true` и предупреждением.
  6-НДФЛ: раздел 1 нарастающим итогом по ставкам, раздел 2 по датам выплат
  квартала; 2-НДФЛ: агрегация по сотруднику/коду дохода. Экспорт — только
  локальный XML через вложение (`payroll-report`) и реестр
  `payroll_report_exports`, без автоматической отправки в ФНС/СФР/банки.
  Обязательные данные 2-НДФЛ (ИНН из активного документа `inn`, `birthDate`,
  `address`, статус, коды), критические пропуски → `422`
  `ndfl_employee_data_incomplete`.
- Идемпотентность: `POST /payroll/vacations|benefits|severance` (calculate,
  create, approve, pay, cancel), `POST /payroll/enforcement-documents`,
  `POST /payroll/enforcement/withholdings/{id}/transfer|mark-transferred`,
  `POST /payroll/tax-reports/6-ndfl|2-ndfl/exports` — `Idempotency-Key`.
- RBAC: все новые маршруты имеют имена `payroll/*` — admin и accountant
  (полный доступ по префиксу `payroll`), manager — `403`; политики остаются
  admin-only на мутации.
- Inventory: единый источник оценки — `InventoryValuationCalculator`.
  `products.cost_price` — учётная себестоимость товара: `NULL` = не задана,
  `0` = явный ноль, отрицательные запрещены CHECK и валидацией API.
  Скользящая средневзвешенная считается **отдельно по паре** «товар + склад»,
  без валютной конвертации; приход с явным `unitCost` сохраняет историческую
  цену, приход без `unitCost` использует учётную себестоимость товара.
  Остатки без движений оцениваются как `количество × себестоимость`
  (`valuationMethod=product_cost`); позиция без себестоимости получает
  `valuationAvailable=false` и учитывается в `missingCostCount`.
  Положительная инвентаризация при нулевом остатке — по `costPrice` товара.
  Пересчёт исторических приходов — только явным идемпотентным
  `POST /stock/recalculate-valuation` (`dryRun` → подтверждение → apply).
  Поиск товаров `/products` — серверные фильтры по реальным полям
  (`search_text` обновляется товаром, мульти-токены через AND, статусные
  токены «активен»/«архив»), сортировка и пагинация; складские агрегаты
  (остаток, «в наличии», диапазоны) считаются через Cycle ORM, а не raw SQL.
  Приёмки (`stock_receipts`/`stock_receipt_items`) — отдельный документ:
  цена позиции вводится и хранится **без НДС**, НДС считается отдельно и в
  себестоимость остатка не входит; проведение идемпотентно создаёт `IN`
  движения через `StockService` с явным `unitCost`, `stockReceiptId`,
  номером и комментарием «Приёмка №…»; повторное проведение возвращает
  существующий результат, проведённый документ read-only. Нумерация SKU
  (`product-sku`) и приёмок (`stock-receipt`) — через `DocumentNumberingService`
  (`preview` не сжигает счётчик; коллизия SKU обходится подбором следующего
  свободного). RBAC: admin/manager мутации по префиксу `stock`, accountant —
  только явные read/export маршруты приёмок; старые ограничения `/stock/*`
  не расширяются. Вложения `stock-receipt`: PDF/JPEG/PNG/XLSX/DOCX ≤10 МБ,
  `meta.documentType=receipt|invoice|upd|other`, защищённая выдача.
- Invoice: скидки хранятся в процентах 0..100 (`invoice_items.discount_percent`,
  `invoices.discount_percent`). Единый `InvoiceTotalsCalculator`: база строки =
  `количество × цена`; скидка строки — `Rounding::percentOf(база, процент)`;
  скидка счёта — процент от суммы чистых строк и распределяется по строкам
  пропорционально с largest remainder (остаток в копейках, стабильный индекс),
  после чего НДС считается включённым (`Vat::included`) от итоговой суммы строки.
  `invoices.amount` — итог к оплате; `subtotal`, `line_discount_amount`,
  `invoice_discount_amount`, `vat_amount` — аддитивная расшифровка; нулевые
  скидки дают прежние суммы. Ручной счёт без позиций принимает `amount` как
  сумму до скидки. Уменьшение итога ниже `paid_amount` запрещено (`422`).
  Автооплата по банковской выписке (`BankInvoiceMatcher`): только входящие
  операции, счета `sent|partially_paid|overdue` вида `receivable`, номер счёта
  в назначении платежа, совпадение валюты/контрагента (ИНН при наличии) и
  `amount <= outstanding`; неоднозначные и переплата пропускаются. Однозначное
  совпадение вызывает `InvoiceService::registerPayment` с существующей
  `transaction_id` и `source=bank`; полная оплата → `paid`, частичная →
  `partially_paid`, повторная синхронизация идемпотентна (проверка платежа по
  транзакции). Аудит — `invoice.bank_payment_matched`.
- Deal: скидка позиции сделки хранится в процентах 0..100 в
  `deal_items.discount_percent`. Расчёт строки вынесен в общий
  `Shared\Domain\Money\LineTotals` (целые копейки: база = `количество × цена`,
  скидка строки = процент от базы, итог после скидки, НДС включён в итог через
  `Vat::included`). В `deal_items` сохраняются итоговые `amount` и `vatAmount`
  после скидки; сумма сделки (`deals.amount`) пересчитывается как сумма итогов
  позиций. При создании счёта из сделки скидка позиции переносится в
  `invoice_items.discount_percent` и пересчитывается калькулятором счетов;
  нулевая скидка сохраняет прежние суммы. Валидация API — 0..100 (`422`).
- Аномалии (AnomalyDetector): сравнение `k·σ` **целочисленное**,
  `ROUND(AVG/COALESCE(STDDEV_SAMP,0))::bigint` — float в деньгах запрещён.
  `sampleSize < 5` → группа не проверяется; σ=0 → порог 0.
- Owner dashboard (safeRatio): в пермиллях (не умножать копейки на float).
- Tax: `patent`/`osno` считаются как `usn_income`; база = доходы, для
  `usn_income_expense` — доходы−расходы (не меньше нуля).

### Производственный календарь (Payroll)
- Тип дня — `ProductionCalendarDayType` (`working`/`weekend`/`holiday`/`shortened`),
  часы — `numeric(5,2)` 0..24. Нормативы: `working=8`, `shortened=7`,
  `weekend`/`holiday=0`; явный `hours` переопределяет норматив. `is_working`
  всегда синхронизирован с типом (`working`/`shortened` → true), `note`
  нормализуется (пусто → null). Legacy-вызовы `new ProductionCalendarDay($date,
  $isWorking, $note)` и `PUT {days:[{date,isWorking,note}]}` остаются
  совместимыми.
- Эталон для сброса — `production_calendar_base_days`; миграция копирует туда
  существующие настроенные годы и идемпотентно создаёт базу для текущего и
  следующего года, `db:seed` повторно досоздаёт её без дублей. Сброс без базы
  → `422` с `error_data.code = calendar_base_missing`.
- Источник дня — `ProductionCalendarSource` (`base`/`manual`/`external`/
  `forecast`), признак ручной правки — `is_override`. `PUT` помечает
  отличающиеся от эталона дни `manual/is_override=true`; `bulk` всегда
  помечает затронутые дни ручными правками; `reset` возвращает
  `base/is_override=false`. Legacy-конструктор без source даёт `base`.
- Массовые операции — `POST /payroll/calendars/{year}/bulk` и `/reset` с
  `Idempotency-Key`; имена маршрутов `payroll-calendar/*`: чтение доступно
  admin/accountant/manager, мутации (`update/bulk/reset/sync`) — admin и
  manager; accountant остаётся read-only. Manager получает только календарные
  маршруты (без остального `payroll/*`), а `source-preview` проверяется по
  праву `payroll-calendar/sync` через `AccessControlMiddleware`.
- Внешние источники: адаптеры реализуют `ProductionCalendarSourceInterface`
  и вызываются `ProductionCalendarImportService` по приоритету
  `xmlcalendar.ru` → `isdayoff.ru` → `production-calendar.ru` (только при
  токене); сбой логируется через `LoggerInterface` и передаёт управление
  следующему. Для будущего года при недоступности всех источников
  генерируется прогноз по ТК РФ без переносов (`forecast=true` + warning);
  для остальных лет — `503 calendar_source_unavailable`. Кеш —
  `payroll_calendar_external_cache` (TTL: прошлые годы бессрочно, текущий/
  будущие 30 дней, прогноз 7 дней; `force` обходит кеш). Sync идемпотентно
  upsert-ит дни по дате, сохраняет ручные правки без `overwriteOverrides=true`
  и пишет Audit с `AuditAction::Sync`.
- Все изменения календаря пишутся в Audit (`entityType=payroll_calendar`) и
  возвращают обновлённый календарь вместе с `affectedCount`.

### Идемпотентность
- Webhook'и Bot: claim-first по `bot_processed_updates` unique `(provider, update_id)`.
- CRM: unique `(provider, external_id, event_type)` в `crm_events`.
- Bank: unique `(bank_connection_id, external_operation_id)`.
- `POST /bank/statements/sync` `async: true` — существование подключения и
  период **проверяются до** постановки задачи (404/422), иначе задача падала
  в воркере.
- `POST /payroll/calculate` идемпотентен (у кого есть — `skipped`).
- `POST /payroll/sick-leaves/calculate`, `POST /payroll/sick-leaves` и
  `POST /payroll/sick-leaves/{id}/approve|cancel` — `Idempotency-Key`.
- `POST /recurring-rules/{id}/run-now` — идемпотентен по периоду.
- `asset:depreciate` — идемпотентно (existsForPeriod).
- `POST /imports/commit` — поддерживает `Idempotency-Key`.

### Парсеры и валидация форматов
- MIME — по содержимому (`finfo`), не по расширению.
- Office (DocumentTemplate): ZIP-сигнатура `PK\x03\x04` + обязательные
  OOXML-части (`[Content_Types].xml`, `_rels/.rels`, `word/document.xml`
  / `xl/workbook.xml`).
- HTML (DocumentTemplate): по содержимому начинается с разметки (`<...`), затем
  проверяется `HtmlTemplateSanitizer` (белый список тегов, запрет script/iframe/
  object/embed, inline-обработчиков, `javascript:`, внешних http(s)-ресурсов;
  inline-CSS и `data:image/...;base64` разрешены).
- CSV: автоопределение разделителя `; , | \t` и кодировки UTF-8/Windows-1251,
  срез BOM.
- OneC: маркер `1CClientBankExchange` в первой строке (ClientBank).

### Soft delete
- `VatInvoice`: soft delete `deleted_at`; `existsNumber()` **включает**
  soft-deleted (иначе 500 от unique).
- `Invoice`/`Contract`/`Counterparty`/`VatInvoice`: удаление через `DELETE`
  всегда удаляет вложения (не восстанавливаются через `restore`).
- `FixedAsset`: soft delete + `restore`; удаление только если нет начислений.
- `Project`: soft delete, restore-эндпоинт есть, но не достижим из UI
  (`GET /projects` всегда исключает).
- `PayrollPayment`: выплаченное начисление нельзя отменить (409) или удалить
  (409); сотрудника с начислениями удалить нельзя.
- `Inventory`: удаление товара/склада с движениями — ограничение.

### Статусы (терминальные)
- `ApprovalRequest`: повторное решение → 409 (state-проверка в `decide()`).
- `VatInvoice`: `issue` draft→issued, `pay` issued→paid, `cancel`
  draft|issued→cancelled; всё остальное → 409.
- `Invoice`: `pay` только для `sent`/`partially_paid`; повторная оплата
  оплаченного → 409; отмена оплаченного → 409.
- `ScheduledPayment`: `markPaid` при paid/cancelled → 422.
- `PayrollPayment`: `pay` при paid/cancelled → 409; `cancel` выплаченного → 409.
- `SickLeave`: черновик `draft` → `approved` (пересечение с утверждённым — 409,
  дубль номера — 409) → `cancelled`; `PATCH`/`DELETE` только для `draft`;
  повторная отмена и отмена утверждённого из выплаченного начисления — 409.
- `Contract`: расторгнуть `draft` нельзя → 409.

### Динамические ключи в `settings` (не в `SettingKey`)
`bot.provider.enabled.{provider}`, `bot.bot_token.{provider}`,
`bot.webhook_secret.{provider}`, `bot.default_wallet_id`, `bot.default_direction`,
`bot.allowed_chat_ids`, `crm.webhook_secret.{provider}`,
`bank.webhook_secret.{provider}`, `payment.execution.default_channel`,
`dividend.safe_ratio`.

Статические (в `SettingKey`): `vat.rate`, `currency.default`, `export.format`,
`vat.retro_rules`.

### Секреты (SecretBox)
Единый `App\Shared\Security\SecretBox` (sodium secretbox, XChaCha20-Poly1305),
master key — `CREDENTIALS_MASTER_KEY` (deprecated fallback — `BANK_CREDENTIALS_MASTER_KEY`). Payload =
`base64(nonce(24B) + sealedbox)`, случайный nonce → каждый `encrypt()` даёт
разный ciphertext. Признак наличия секрета проверять **без расшифровки**
(`hasToken()`/`hasWebhookSecret()`), расшифровывать только при использовании.

### URL-безопасность
- `UrlGuard::assertSafeExternalUrl` — схема http/https + запрет приватных/
  резервных/CGNAT/link-local IPv4/IPv6 (loopback, 10/8, 172.16/12, 192.168/16,
  169.254/16, 100.64/10, ::1, fc00::/7, fe80::/10, TEST-NET, 240/4).
- Применяется к webhook-получателям правил уведомлений (create/update → 422),
  `WebhookChannel::send`, `TYPE_URL` в банковских credentials.

### Методы учёта (cash/accrual)
- Query-параметр `method` (`cash`|`accrual`, иначе 422) в семи отчётах:
  income-statement, cash-flow, balance-sheet, receivables, payables, aging, vat.
- Все семь возвращают эхо `data.method`.
- P&L `accrual`: операции **без привязки к счетам** с выставленными счетами
  периода (`invoices.issued_at`, статусы кроме `draft`/`cancelled`;
  `receivable` → доход, `payable` → расход, строка «Без категории»).
- Баланс `accrual`: дебиторка в активы, кредиторка в обязательства;
  `liabilities = payables`, `equity = assets − liabilities`.
- Книга НДС: `accrual` — по `vat_invoices.issued_at` (issued/paid),
  `cash` — по операциям с НДС; `byTransactions` есть в обоих режимах.