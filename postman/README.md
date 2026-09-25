# Postman коллекции

## Файлы

- `Finance-Management-API.postman_collection.json` — коллекция со всеми эндпоинтами API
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

Запросы, помеченные `{{walletId}}`, `{{categoryId}}`, `{{transactionId}}`, `{{budgetId}}`
используют id, сохранённые в переменные коллекции при создании соответствующих сущностей.
Выполняйте эндпоинты в порядке внутри папки (List → Create → View/Update → …).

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

### Пользователи RBAC

| Роль | Email | Пароль |
|---|---|---|
| admin | admin@finik.local | secret123 |
| accountant | accountant@finik.local | acc123 |
| manager | manager@finik.local | mng123 |

Управление учётными записями (`POST /users`, `GET/PATCH/DELETE /users/{id}`, а также
расширенный `GET /users` с `email`/`phone`/`roles`) доступно только роли **admin** и
документировано в `API.md` (раздел Auth) и OpenAPI `/swagger`; в коллекцию эти
эндпоинты (этап 22) пока не добавлены.

### Swagger

Интерактивная документация OpenAPI доступна (публично) по адресу:
`{{baseUrl}}/swagger` (JSON: `/swagger/json-url`).

### Замечание

Тестовые пользователи создаются консольной командой `user:seed` (или
`user:create <email> <password> [role]` вручную). Сиды и стандартные категории
загружаются командой `db:seed`.