# HTML-шаблоны печатных документов

Модуль `DocumentTemplate` поддерживает пользовательские шаблоны `.docx`,
`.xlsx` и `.html`/`.htm` (`text/html`). HTML-шаблоны рендерятся в HTML и затем
в PDF через mPDF (модуль `Pdf`), без изменения поведения загрузки, списка,
скачивания, удаления, прав и инварианта «один активный шаблон на вид
документа».

## Синтаксис HTML-шаблона

- Плоские плейсхолдеры: `{{document.number}}`, `{{amount.total}}` и т. п.
  Значения **HTML-экранируются** (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE)`),
  кроме доверенных серверных фрагментов (`TrustedHtml` / сентинелы таблиц).
- Условные блоки:
  - `{{#key}}...{{/key}}` — содержимое выводится, если значение истинно;
  - `{{^key}}...{{/key}}` — обратное условие (если ложно/пусто).
  Поддерживается вложенность; несбалансированные/несовпадающие блоки
  отклоняются при загрузке (и при рендере — `DocumentTemplateRenderFailedException`).
- Режимные булевы переменные: `forPDF` и `forPRINT`. При генерации PDF
  передаётся `forPDF = true`, `forPRINT = false`; их можно использовать в
  условиях, например `{{#forPDF}}...{{/forPDF}}`.
- Ключи — `[A-Za-z0-9_.]+` (как у DOCX/XLSX). Неизвестные ключи возвращаются
  в `unknownPlaceholders` при загрузке/замене файла; режимные `forPDF`/`forPRINT`
  считаются допустимыми и в предупреждения не попадают.
- Доступные ключи и примеры: `GET /document-templates/placeholders`.
- Серверные HTML-фрагменты (таблицы позиций) подставляются после рендера
  через сентинелы `PlaceholderValuesBuilder`; `invoice.items_table` и
  `invoice.items_table_extended` вставляются как готовая HTML-разметка.

## Безопасность HTML при загрузке

HTML проверяется `HtmlTemplateSanitizer` (повторно — при рендере). Опасная
разметка отклоняется (`422`), а не «подчищается» молча:

Запрещено:
- `<script>`, `<iframe>`, `<object>`, `<embed>`, `<applet>`, `<frame>`,
  `<form>`, `<input>`, `<button>`, `<textarea>`, `<select>`, `<svg>`, `<math>`,
  `<link>`, `<base>`, `<video>`, `<audio>`, `<source>`, PHP/XML инструкции
  (`<?php`, `<?xml`);
- inline-обработчики событий (`onclick`, `onerror`, `onload` и любые `on*`);
- `javascript:` / `vbscript:` URL;
- внешние `http://` / `https://` ссылки и ресурсы (атрибуты `src`, `href`,
  `background`, `poster`, `action`, `formaction`, `cite`, `data`, `srcset`,
  `xlink:href`, CSS `url(...)`, `@import`, `https?://` в CSS);
- `meta http-equiv` (разрешён только `meta charset`), `style` с `expression()`,
  `behavior`, `-moz-binding`, `data:image/svg+xml`.

Разрешено:
- таблицы, базовые блочные/строчные теги и форматирование (`div`, `span`, `p`,
  `table`, `thead`, `tbody`, `tr`, `th`, `td`, `h1`–`h6`, списки, `strong`, `em`,
  `img`, `a`, `font` и др. из белого списка);
- безопасный inline-CSS (`<style>` и атрибут `style`) без внешних ресурсов;
- изображения `data:image/(png|jpeg|jpg|gif|webp|bmp);base64,...` и
  плейсхолдеры в `src`/`href` (например `src="{{legal_entity.logo}}"`);
- локальные якоря `href="#..."`.

## Встроенные бланки по умолчанию

Ресурсы лежат в `src/Module/DocumentTemplate/Resources/defaults/`:

- `invoice-qr.html` — счёт на оплату в эталонной форме: шапка с логотипом,
  образец платёжного поручения с QR-кодом и банковскими реквизитами, блок
  «Поставщик/Покупатель», таблица «Товары (работы, услуги)», итоги/НДС, сумма
  прописью и подписи с расшифровкой;
- `act.html` — акт приёма-передачи услуг в эталонной форме: шапка, стороны
  договора, пункты 1–4, таблица услуг, итоги/НДС и блоки подписей
  Исполнителя/Заказчика (без QR).
Подпись и печать не входят в состав ресурсов: их загружают в карточке юрлица
(`/legal-entities`), они хранятся в `legal_entities.signature` и `stamp` и
подставляются в счёт/акт при включённой настройке `documents.stamp_signature`.

Записи шаблонов ссылаются на `builtin://invoice-qr.html` и
`builtin://act.html`; `LocalTemplateStorage` резолвит схему `builtin://` в
каталог ресурсов (чтение/`exists`), запись в builtin запрещена, удаление
записи шаблона не удаляет файл ресурса.

Установка встроенных шаблонов идемпотентна:

- аддитивная миграция `20270123.120200_0_default_seed_html_document_templates`
  создаёт записи (если их ещё нет), активирует их и **деактивирует** прежние
  активные шаблоны типов `invoice`/`act` (не удаляя пользовательские);
- сервис `DefaultDocumentTemplateInstaller` и команда
  `make yii document-template:install-defaults` (повторный запуск не создаёт
  дубликатов и восстанавливает активность builtin-шаблонов);
- `db:seed` (dev/test) также вызывает установщик вместо генерации старых
  DOCX-шаблонов.

## Плейсхолдеры счёта/акта (добавлены аддитивно)

Существующие ключи и значения не менялись.

| Ключ | Значение |
|------|----------|
| `document.number` | Номер для бланка: у счёта/акта связанного документа вида «Счёт» — актуальный номер счёта, у акта и остальных документов — собственный номер документа |
| `document.issued_at` | Дата документа `дд.мм.гггг`; для связанных документов синхронизируется при изменении даты счёта, но ручное редактирование даты документа имеет приоритет |
| `document.issued_at_label` | «Дата счёта» / «Дата акта» |
| `generated_at` | Момент выгрузки PDF `дд.мм.гггг чч:мм` (не дата документа; не подменяет `document.issued_at`) |
| `legal_entity.name`, `.inn`, `.kpp`, `.ogrn` | реквизиты юрлица документа (при отсутствии `legalEntityId` — первое активное юрлицо) |
| `legal_entity.bank_name`, `.bank_bik`, `.bank_account`, `.bank_correspondent_account` | банковские реквизиты выбранного реквизита юрлица; при отсутствии выбора — реквизит по умолчанию, затем legacy-поля юрлица |
| `legal_entity.director_name`, `.director_status`, `.director_basis` | руководитель юрлица (ФИО/должность/основание) |
| `legal_entity.logo` | `data:image/...;base64` (иное значение не подставляется) |
| `legal_entity.signature`, `.stamp` | загруженные подпись/печать юрлица в `data:image/...;base64` (пусто при выключенной `documents.stamp_signature` или отсутствии загрузки) |
| `counterparty.inn`, `.kpp` | реквизиты контрагента |
| `counterparty.director_name`, `.director_status`, `.director_basis` | руководитель контрагента |
| `counterparty.bank_name`, `.bank_bik`, `.bank_account`, `.bank_correspondent_account` | банковские реквизиты контрагента (явный выбор → default → legacy) |
| `amount.vat`, `amount.vat_raw` | сумма НДС счёта/акта |
| `tax.vat_title`, `tax.vat_label` | «НДС», «В том числе НДС» |
| `invoice.items_table_extended` | HTML-таблица в стиле эталона: № / Товары (работы, услуги) / Кол. / Ед. / Цена / НДС / Сумма; артикул выводится рядом с наименованием (без Comments/Доп) |
| `invoice.qr_code` | `data:image/png;base64,...` QR с реквизитами счёта (только для `invoice`) |
| `document.signature` | `data:image/png;base64,...` подпись выбранного юрлица из `signature` (пусто при отсутствии загрузки или выключенной `documents.stamp_signature`) |
| `document.stamp` | `data:image/png;base64,...` печать выбранного юрлица из `stamp` (пусто при отсутствии загрузки или выключенной `documents.stamp_signature`) |

Новые nullable-поля БД (аддитивные миграции):
- `legal_entities`: `bank_correspondent_account`, `director_name`,
  `director_status`, `director_basis`, `logo`, `signature`, `stamp`;
- `counterparties`: `director_status`, `director_basis`.

Они доступны в API (`/legal-entities`, `/counterparties`) под camelCase
именами (`bankCorrespondentAccount`, `directorName`, `directorStatus`,
`directorBasis`, `logo`, `signature`, `stamp`).

QR-код генерируется на сервере (`QrCodeGenerator`, PNG data URI, ECC M) в
`PlaceholderValuesBuilder` и содержит: номер и дату счёта, наименование/ИНН/КПП
юрлица, наименование/ИНН/КПП контрагента, итоговую сумму и валюту, банковские
реквизиты юрлица (банк, БИК, р/с, к/с).

## Даты документов и синхронизация со счётом

- `document.issued_at` — дата документа (счёта, акта, сформированного документа
  реестра); именно её используют в шапке бланка встроенные `invoice-qr.html` и
  `act.html` (`{{document.issued_at}}`).
- `generated_at` — момент выгрузки в PDF (дата и время формирования файла), а
  не дата документа. Для реквизитов документа в шаблоне следует использовать
  `document.issued_at`; `generated_at` подходит только для служебных отметок о
  выгрузке.
- При inline-редактировании даты счёта backend синхронизирует `issued_at` всех
  связанных не удалённых сформированных документов (виды «Счёт», «Акт», «УПД»,
  «Договор», «ТОРГ-12», «ТТН», «Другой»). Номер, заголовок, статус, подписи,
  вложения и остальные поля документов не меняются; `generated_at` при каждом
  скачивании PDF вычисляется заново и не сохраняется в документе.
- Для связанных документов видов «Счёт» и «Акт» `GET /documents/{id}/pdf`
  использует бланки счёта/акта с реквизитами, позициями, подписями/печатью и
  QR-кодом счёта, но дату берёт из `documents.issued_at` (ручное изменение даты
  документа имеет приоритет над датой счёта). Номер: для вида «Счёт» — актуальный
  номер счёта (например, 132 при внутреннем номере документа 136), для вида
  «Акт» — собственный номер документа (например, 110), остальных — их номер.
  Так же формируются имя файла и `Content-Disposition`. Отдельные действия
  `/invoices/{id}/pdf` и `/invoices/{id}/act/pdf` по-прежнему печатают бланк по
  данным счёта (его актуальные номер и дату). Остальные виды документов
  рендерятся шаблоном своего вида с `documents.issued_at`.
- Уже существующие документы с устаревшей датой приводит к дате счёта
  идемпотентная миграция `20270129.120000_0_default_sync_document_dates_with_invoice`.
- Счета-фактуры (`vat_invoices`) — самостоятельные документы со своей датой:
  изменение даты счёта их не переписывает; при создании из счёта без явной даты
  дата по умолчанию берётся из счёта.

## Соответствие старых тегов проекта

Старые теги не поддерживаются как runtime-алиасы — используйте ключи проекта:

| Старый тег | Ключ проекта |
|------------|--------------|
| `compUrName`, `compUrInn`, `compUrKpp` | `legal_entity.name`, `legal_entity.inn`, `legal_entity.kpp` |
| `compBankName`, `compBankBik`, `compBankKs`, `compBankRs` | `legal_entity.bank_name`, `legal_entity.bank_bik`, `legal_entity.bank_correspondent_account`, `legal_entity.bank_account` |
| `compDirName`, `compDirStatus`, `compDirOsnovanie` | `legal_entity.director_name`, `legal_entity.director_status`, `legal_entity.director_basis` |
| `compDirSignature` (текст расшифровки), `signature` (изображение) | `legal_entity.director_name`, `legal_entity.signature` |
| `castUrName`, `castUrInn`, `castUrKpp` | `counterparty.name`, `counterparty.inn`, `counterparty.kpp` |
| `castDirName`, `castDirStatus`, `castDirOsnovanie` | `counterparty.director_name`, `counterparty.director_status`, `counterparty.director_basis` |
| `InvoiceNumber`, `AktNumber` | `document.number` |
| `InvoiceDate`, `AktDate` | `document.issued_at` (подпись — `document.issued_at_label`; не путать с `generated_at` — моментом выгрузки PDF) |
| `InvoiceSumma`, `AktSumma` | `amount.total` |
| `InvoiceSummaPropis` | `amount.total_in_words` |
| `AktComment` | `document.description` |
| `nalogTitle`, `nalogName`, `nalogSumma` | `tax.vat_title`, `tax.vat_label`, `amount.vat` |
| `speka`, `Number`, `Title`, `Kol`, `Edizm`, `Price`, `Nalog`, `Summa`, `Artikul` | `invoice.items_table_extended` (строки генерируются сервером из позиций счёта) |
| `qrcode`, `logo` | `invoice.qr_code`, `legal_entity.logo` |
| `offer`, `suffix`, `dopName`, `Dop`, `Comments`, `noSignature`, `material` | аналогов в проекте нет: в эталонных бланках удалены/заменены доступными полями |


## Реквизиты контрагента в шаблонах

Для банка контрагента используется отдельная цепочка выбора: явно выбранный
`counterpartyRequisiteId` документа → реквизит контрагента по умолчанию →
legacy-поля контрагента (`accountNumber`/`bankName`/`bik`/`correspondentAccount`).
Для банка юрлица цепочка независимая: `legalEntityRequisiteId` → реквизит
юрлица по умолчанию → legacy-поля юрлица. Если сохранённый explicit ID
устарел или не принадлежит стороне, используется default соответствующей
стороны. Плейсхолдеры `counterparty.bank_*` заполняются в счетах, актах,
счетах-фактурах, договорах и документах; встроенные `act.html` и
`invoice-qr.html` выводят банк контрагента в блоке покупателя/заказчика.
QR-код `invoice.qr_code` не меняется: он содержит банк поставщика (юрлица),
а не покупателя. Поля `counterparty.director_status` и
`counterparty.director_basis` продолжают подставляться из карточки
контрагента и сохраняются при обогащении/импорте.
