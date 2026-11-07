# Postman коллекции

## Файлы

- `Finance-Management-API.postman_collection.json` — коллекция со всеми эндпоинтами API (48 папок: Auth, System, Swagger, Wallet, Category, Transaction, Budget, Report, Export, Settings, Rbac, **Users**, Bank, Counterparty, Contract, Payment Schedule, Recurring, Invoice, Currency, VAT, Attachment, Notification, Job Queue, Categorization, Idempotency, FixedAsset, Payroll, Inventory, Tax, Approval, OneC, **Document Templates**, **Projects**, **Payment Requests**, **Funds** и др.)
- `Finance-API-Local.postman_environment.json` — окружение для локальной разработки

## Установка

1. Postman → **Import** → выбрать `Finance-Management-API.postman_collection.json`
2. Postman → **Import** → выбрать `Finance-API-Local.postman_environment.json`
3. В правом верхнем углу выбрать окружение **Finance API - Local**

## Использование

### Аутентификация

Все защищённые эндпоинты используют переменную `{{token}}`. Перед работой выполните:

1. Папка **Auth** → запрос **Login: получить Bearer-токен**
2. Токен автоматически сохранится в переменную коллекции `token`

Email/пароль по умолчанию: `admin@finik.local` / `secret123` (переменные `emailAdmin`/`passwordAdmin`).

### Порядок зависимостей

Запросы, помеченные `{{walletId}}`, `{{categoryId}}`, `{{transactionId}}`, `{{budgetId}}`,
`{{counterpartyId}}`, `{{contractId}}`, `{{invoiceId}}`, `{{scheduledPaymentId}}`,
`{{recurringRuleId}}`, `{{userId}}`, `{{projectId}}`, `{{paymentRequestId}}`,
`{{approvalRouteId}}`, `{{fundId}}`, `{{fundAllocationId}}` используют id, сохранённые
в переменные коллекции тест-скриптами запросов Create. Выполняйте эндпоинты в
порядке внутри папки (List → Create → View/Update → …), иначе `{{…}}` уйдёт в
запрос как есть.

Например, для полного цикла:

```
Auth → Login
Wallet → Create wallet        => {{walletId}}
Category → Create category (expense)  => {{categoryId}}
Category → Create category (income)   => {{incomeCategoryId}}
Transaction → Create transaction (income)
Transaction → Create transaction (expense)
Report → Income statement / Cash flow / Balance sheet
Export → Export
```

### Вложения и печатные формы

Папка **Attachment**: `List attachments` (фильтры `entityType`/`entityId`),
`Upload attachment` (multipart: `file`, `entityType`, `entityId` — id владельца
сохраняется в `attachmentId`), `Download attachment` (отдаёт сам файл),
`Delete attachment`. Тип файла определяется по содержимому, лимит — 10 МБ.

PDF-запросы добавлены в соответствующие папки: **Contract → Contract PDF**,
**Invoice → Invoice PDF / Invoice act PDF**, **VAT → VAT invoice PDF**
(зависимы от `contractId`/`invoiceId`/`vatInvoiceId`).

### Шаблоны печатных документов

Папка **Document Templates**: `List templates` (фильтры `documentType`/`isActive`),
`Placeholders` (справочник ключей `{{…}}` по видам документов),
`Upload template` (multipart: `file` — `.docx`/`.xlsx` до 10 МБ, `name`,
`documentType`, `isActive`; id сохраняется в `documentTemplateId`),
`View template`, `Rename template`, `Activate template` / `Deactivate template`,
`Replace template file` (multipart; отдельный эндпоинт, потому что PHP не разбирает
multipart в `PATCH`), `Download template` (отдаёт сам файл), `Delete template` и
`Patch without fields (422)` — намеренная ошибка.

Тип файла определяется **по содержимому**, расширение не учитывается; активный
шаблон на каждый вид документа один (активация гасит прежний), и именно он
используется при генерации PDF счёта/акта. Права: admin и manager — CRUD,
accountant — только чтение. Подробности — `API.md` §30.

### Пользователи RBAC

| Роль | Email | Пароль |
|---|---|---|
| admin | admin@finik.local | secret123 |
| accountant | accountant@finik.local | acc123 |
| manager | manager@finik.local | mng123 |

Папка **Users**: `List users` (список **не постраничный** — `data` это массив; включает
`email`, `phone`, `roles`), `Create user` (201, тело `{email, password, firstName?, lastName?,
middleName?, phone?, role?}`; id сохраняется в `userId`), `View user`,
`Update user` (частичное обновление профиля/пароля/роли) и `Delete user`.
Управление учётными записями доступно только роли **admin**; самоудаление — `409`,
повторный email — `409`. Идентификатор пользователя в API — **строка**. Подробности —
`API.md` (раздел Users) и OpenAPI `/swagger`.

### Заявки на оплату (Payment Requests)

Папка **Payment Requests**: `Create payment request` (тело
`{amount, currency, dueDate, projectId?, budgetId?, ...}`; id сохраняется в
`paymentRequestId`), `List / Get / Update (draft) / Delete`, `Submit`
(`draft → pending`), `Approve` / `Reject` (тело `{comment}`), `Pay`
(`mode: immediate` — расходная операция, `mode: schedule` — плановый платёж),
`Payment request traffic light` и `Traffic light preview`
(`?amount=&budgetId=&dueDate=` — живое превью для формы создания).
Маршруты согласования: `Create approval route` (условие по сумме/проекту/
категории + шаги `{order, mode: all|any, role|userId}`; id сохраняется в
`approvalRouteId`), `List / Get / Update (isActive toggle) / Delete`.
Светофор учитывает **committed** — согласованные, но не оплаченные заявки
(запас > 30 % — green, <= 30 % — yellow, превышен — red). Подробности — API.md §32.

### Swagger

Интерактивная документация OpenAPI доступна (публично) по адресу:
`{{baseUrl}}/swagger` (JSON: `/swagger/json-url`).

### Замечание

Тестовые пользователи создаются консольной командой `user:seed` (или
`user:create <email> <password> [role]` вручную). Сиды и стандартные категории
загружаются командой `db:seed`.