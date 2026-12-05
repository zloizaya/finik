# 1С:Бухгалтерия — обмен EnterpriseData (этап P7)

Прямая выгрузка из Finik в формате **EnterpriseData** (подмножество XDTO
`1С:Бухгалтерия предприятия`) + текстовый формат «Клиент-Банк» + заготовка
push-вебхука. Модуль — `src/Module/Job/OneC/` (см. также `API.md` §29).

## Эндпоинты

| Метод | Путь | Ответ |
|---|---|---|
| GET | `/1c/export/enterprise-data?from=&to=&types=` | сырой XML (`application/xml`) |
| GET | `/1c/export/client-bank?from=&to=` | сырой текст (`text/plain`, `1CClientBankExchange` 1.02) |
| POST | `/1c/push/{target}` | JSON; заготовка HTTP-сервиса |

Доступ — admin и accountant (RBAC `onec/*`). `from`/`to` обязательны
(`Y-m-d`, `from > to` → 422).

## Настройка обмена в 1С:Бухгалтерии

1. **EnterpriseData (XML-файл)** — в 1С:Бухгалтерии используется механизм
   *«Обработка.Загрузка данных»* / внешняя обработка загрузки XDTO-файлов:
   скачайте файл выгрузки (`enterprise-data_<from>_<to>.xml`) и загрузите его
   обработкой загрузки. Finik отдаёт файл «как есть» — план обмена и
   подписки в 1С настраиваются на стороне 1С.
2. **Клиент-Банк (текстовый файл)** — в 1С:Бухгалтерии: *Банк и касса →
   Загрузка выписки* («1CClientBankExchange»). Файл
   `client-bank_<from>_<to>.txt`.
3. **Push (HTTP-сервис)** — в 1С опубликуйте HTTP-сервис и укажите его URL в
   настройке Finik: `PATCH /settings/1c.webhook_url`
   (ключ `1c.webhook_url`, пустая строка = выключен). `POST /1c/push/{target}`
   — заготовка: сейчас лишь проверяет настройку и возвращает успех, реальный
   HTTP-POST будет добавлен позже.

## Подмножество XDTO (ограничения)

Выгрузка EnterpriseData — **упрощённое подмножество**, а не полный XDTO:

- корень `<EnterpriseData version="1.0">` + `<ДатаФормирования>`;
- справочник контрагентов — `<Catalog type="Catalog_Контрагенты">`
  (элементы: `Наименование`, `ИНН`, `КПП`);
- документы — `<Documents type="Document_СчетФактураВыданный">` (счета,
  выставленные покупателям) и `<Documents type="Document_ПоступлениеНаРасчетныйСчет">`
  (поступления на расчётный счёт);
- **суммы — в рублях** с двумя знаками (`Сумма`), в отличие от CommerceML
  (`GET /1c/export`), где суммы в целых копейках;
- ссылки на справочники 1С (`<Ref>`) не формируются — только наименования;
- НДС, валюта, договоры, КПП банков и прочие реквизиты в подмножество не
  входят;
- сопоставление контрагентов при загрузке в 1С выполняется по ИНН/наименованию
  на стороне 1С.

## Семантика данных

- `types=counterparties` — все контрагенты, упомянутые в операциях и счетах
  периода (не весь справочник);
- `types=invoices` — счета `kind=receivable` (исходящие, «мы выставили») →
  `Document_СчетФактураВыданный`; при наличии позиций добавляется
  табличная часть `Товары` (`Наименование`, `Количество`, `Единица`, `Цена`,
  `Сумма`, `СтавкаНДС`, `СуммаНДС`);
- `types=payments` — поступления периода: операции `income` + положительная
  нога `transfer` → `Document_ПоступлениеНаРасчетныйСчет`;
- `client-bank` — **все** операции периода (`income`/`expense`/`transfer`)
  как `Платежное поручение`; реквизиты организации-отправителя (р/с, банк,
  БИК, ИНН/КПП) — заглушки: в Finik нет справочника банковских счетов
  юрлиц, значения заданы в `OneCBuhExportService::exportClientBank()`;
- пустой период → валидный файл с пустыми секциями (не ошибка).

## Реализация

- `OneCBuhExportService` (Application) → `GeneratedDocument {fileName,
  content, contentType}`;
- `EnterpriseDataFormatter` (Infrastructure/Format) — сборка DOMDocument,
  `combine()` сливает несколько секций под один корень;
- `OneCClientBankExchangeFormatter` (Infrastructure/File, из P3) — текстовый
  формат «Клиент-Банк»;
- `OneCFormatRegistry` — реестр поддерживаемых форматов
  (`enterprise-data`, `client-bank`, `commerce-ml`).

Тесты: `tests/Unit/OneC/EnterpriseDataFormatterTest.php`,
`tests/Unit/OneC/OneCClientBankExchangeFormatterTest.php`,
`tests/Api/OneCBuhExportCest.php`.
