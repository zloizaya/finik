# Changelog

Все значимые изменения проекта Finik. Формат — [Keep a Changelog](https://keepachangelog.com/ru/1.1.0/).
Версии следуют [SemVer](https://semver.org/lang/ru/).

## [Unreleased]

### Добавлено
- Файлы open-source-ready: `SECURITY.md`, `CHANGELOG.md`.
- Тесты бюджета больше не зависят от id категорий из сидов: категории
  создаются и подчищаются через API (`tests/Api/BudgetCest.php`).
- Функциональный тест главной страницы актуализирован под имя приложения
  "Finance API" (`tests/Functional/HomePageCest.php`).
- Модуль `SberStatement`: импорт выписок SberAPI в транзакции Finik
  (дедупликация по внешнему id операции, постраничная пагинация, лимит 5 лет,
  логи синхронизации) с API `POST /sber/sync`, CRUD аккаунтов
  `GET|POST /sber/accounts`, `DELETE /sber/accounts/{id}` и консольными
  командами `sber:sync`, `sber:correspondents:sync`, `sber:correspondents:clear`.
- Модуль `SberCorrespondent`: справочник контрагентов SberAPI (`GET /sber/correspondents`,
  `GET /sber/correspondents/{id}`, `POST /sber/correspondents/sync`, dry-run),
  подстановка контрагента на основе ИНН/имени при импорте выписок.
- Общий клиент SberAPI (`src/Shared/Infrastructure/Http/SberApiClient`):
  PSR-18 cURL + mTLS, OAuth refresh, rate-limit backoff.
- Колонка `transaction.sber_correspondent_id` (nullable).
- Sber-заглушка и конфиги для функциональных тестов (`runtime/sber-stub.json`,
  подмена DI в `APP_ENV=test`).
- Модуль `Bank` (заменил Sber-модуль): подключения к банкам
  (`GET|POST /bank/connections`, `PATCH|DELETE /bank/connections/{id}`),
  проверка подключения `POST /bank/connections/{id}/test`, синхронизация
  выписок `POST /bank/statements/sync` и контрагентов
  `POST /bank/correspondents/sync` (с dry-run), справочник провайдеров
  `GET /bank/providers`. Учётные данные провайдеров хранятся зашифрованными
  (sodium secretbox, master key из `BANK_CREDENTIALS_MASTER_KEY`). См. этап 27.

### Изменено
- Сброс истории миграций, единая начальная миграция (проект до 1.0):
  `0_default_create_initial_schema` + `0_default_create_rbac_tables` вместо
  накопленных diff-миграций. Схема БД не изменилась.
- Таймаут старта `composer serve` в `tests/Api.suite.yml` увеличен
  (3с → 10с): исключена гонка, когда тесты стартуют раньше, чем dev-сервер
  успевает забиндить порт 8080 (падал весь Api-сьют на медленных машинах/CI).
- Права RBAC: роль `accountant` получила доступ к Sber-контрагентам
  (`sber/correspondents`, `sber/correspondents/view`).

### Исправлено
- `POST /rbac/roles/{name}/assign` назначал роль, не снимая прежних
  (пользователь копил роли). Теперь assign ставит роль **единственной**:
  `RbacService::assignRole` снимает все прочие назначения перед присваиванием;
  `UserManagementService::replaceRoles` упрощён до делегирования. Модель
  системы — «одна роль на пользователя» (см. этап 21).
- Правки по аудиту модуля Bank: транзакционная обёртка импорта выписки,
  токен доступа передаётся в fetch-методы провайдера, пустой шифрованный
  payload декриптится в пустой массив, учётные данные при PATCH не затираются
  пустыми значениями и валидируются с учётом уже сохранённых, граница периода
  синхронизации — 5 лет (не календарный год), повтор 5xx/429 в HTTP-клиенте,
  изоляция сбоев по подключениям в `syncAllActive`, `WalletNotFoundException`
  при создании подключения → 404, проверка подключения через live-запрос.
- `make test` / `make codecept` падали с `unknown shorthand flag: 'e'`:
  флаги `-e APP_ENV/APP_DEBUG/APP_C3` передавались в `docker compose`, а не в
  `docker compose run` (см. «Изменено» — фикс гонки RunProcess).

## [0.1.0] — 2026-09-21

### Первый публичный набросок
- REST API (Yii3 + Cycle ORM + PostgreSQL): кошельки, категории, транзакции
  (включая переводы), бюджеты, отчёты (P&L, Cash Flow, Balance Sheet),
  экспорт для 1С (CSV/JSON), настройки, RBAC, auth по Bearer-токенам.
- SPA-фронтенд (Next.js 16, React 19, Gravity UI, TanStack Query, Zustand).
- Swagger UI на входном порту, Postman-коллекции в `postman/`.
- Docker Compose (FrankenPHP + PostgreSQL + Next.js), Makefile-обёртки.

[Unreleased]: https://gitverse.ru/zloizaya/finik/compare/0.1.0...HEAD
[0.1.0]: https://gitverse.ru/zloizaya/finik/releases/tag/0.1.0