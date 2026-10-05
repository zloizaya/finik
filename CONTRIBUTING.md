# Contributing to Finik

Спасибо за интерес к проекту! Мы приветствуем любой вклад — от сообщений об ошибках до pull request'ов с новой функциональностью.

## Содержание

- [Кодекс поведения](#кодекс-поведения)
- [Как я могу помочь?](#как-я-могу-помочь)
- [Настройка окружения](#настройка-окружения)
- [Процесс разработки](#процесс-разработки)
- [Стандарты кода](#стандарты-кода)
- [Тестирование](#тестирование)
- [Процесс pull request](#процесс-pull-request)
- [Лицензирование вклада](#лицензирование-вклада)

## Кодекс поведения

Участвуя в проекте, вы соглашаетесь соблюдать [Кодекс поведения](CODE_OF_CONDUCT.md). Пожалуйста, будьте уважительны к другим участникам.

## Как я могу помочь?

### Сообщение об ошибках

Перед созданием issue проверьте, не была ли ошибка уже описана. При создании issue укажите:

- **Версию Finik** (или commit hash).
- **Версию PHP**, Docker, PostgreSQL.
- **Шаги воспроизведения**.
- **Ожидаемое поведение**.
- **Фактическое поведение**.
- **Логи** (если есть).

### Предложение новой функциональности

Создайте issue с меткой `enhancement`. Опишите:

- **Проблему**, которую решает функция.
- **Предлагаемое решение**.
- **Альтернативы**, которые вы рассматривали.

### Участие в разработке

- Исправление ошибок.
- Написание тестов.
- Улучшение документации.
- Рефакторинг кода.

## Настройка окружения

### Требования

- Docker и Docker Compose
- PHP 8.4+ (для локальной разработки без Docker)
- Composer 2.x
- Node.js 20+ (только если вы планируете работать с фронтендом в будущем)

### Форк и клонирование

1. Форкните репозиторий на GitHub.
2. Клонируйте свой форк:
   ```bash
   git clone https://github.com/your-username/finik.git
   cd finik
   ```
3. Добавьте upstream-репозиторий:
   ```bash
   git remote add upstream https://gitverse.ru/zloizaya/finik.git
   ```

### Установка зависимостей

```bash
composer install
```

### Запуск через Docker

```bash
docker compose up -d
```

### Миграции

```bash
# Схема БД управляется ТОЛЬКО миграциями (SyncTables в schema-providers отключён)
make yii migrate:up --no-interaction
make yii db:seed      # категории, контрагенты, договоры, счета
make yii user:seed    # демо-пользователи: admin@finik.local / manager@finik.local / accountant@finik.local
make yii admin:sync   # генерация прав RBAC из маршрутов (после добавления маршрутов — обязательно)
```

### Проверка установки

```bash
make test -- Unit
make test -- Api
```

> Перед прогоном backend-тестов на слабом хосте (4 vCPU) полезно остановить
> `app` и `frontend`: `docker compose stop app frontend` — тесты поднимают собственный
> `composer serve`, а лишняя нагрузка даёт ложные `cURL error 28/7`.

## Процесс разработки

### Ветвление

Мы используем модель **Git Flow** с упрощениями:

- `main` — стабильная ветка. Только слияния из `dev`.
- `dev` — ветка для разработки. Сюда сливаются feature-ветки.
- `feature/название` — для новой функциональности.
- `bugfix/название` — для исправления ошибок.
- `hotfix/название` — для срочных исправлений в `main`.

### Создание ветки

```bash
git checkout dev
git pull origin dev
git checkout -b feature/my-new-feature
```

### Коммиты

Мы следуем [Conventional Commits](https://www.conventionalcommits.org/):

```
<тип>(<область>): <описание>

[необязательное тело]

[необязательные сноски]
```

**Типы:**

- `feat` — новая функциональность.
- `fix` — исправление ошибки.
- `docs` — изменения в документации.
- `style` — форматирование, пропущенные точки с запятой и т.д.
- `refactor` — рефакторинг кода.
- `test` — добавление или изменение тестов.
- `chore` — обновление зависимостей, конфигураций и т.д.

**Примеры:**

```
feat(wallet): add balance calculation from transactions
fix(transaction): prevent negative amounts for income
docs(readme): update installation instructions
```

### Синхронизация с upstream

Периодически синхронизируйте свою ветку с `dev`:

```bash
git checkout dev
git pull origin dev
git checkout feature/my-new-feature
git rebase dev
```

## Стандарты кода

### Общие принципы

- **PHP 8.4+**, строгая типизация (`declare(strict_types=1)`).
- **PSR-12** для форматирования кода.
- **DDD**, **SOLID**, **MVC**.
- **Raw-SQL запрещён.** Только Cycle ORM.
- **Работа с БД — только в репозиториях.**
- **Модули взаимодействуют через контракты (интерфейсы).**

### Структура модуля

Каждый модуль (Wallet, Transaction и т.д.) имеет следующую структуру:

```
src/Wallet/
├── Entity/          # Сущности (Entities)
├── ValueObject/     # Value Objects
├── Repository/      # Интерфейсы репозиториев
├── Infrastructure/  # Реализации репозиториев (Cycle ORM)
├── Service/         # Сервисы (бизнес-логика)
├── Controller/      # Контроллеры (API)
└── Contract/        # Контракты для других модулей
```

### Value Objects

Деньги представлены как VO в копейках:

```php
final readonly class Money
{
    public function __construct(
        public int $amount,
        public string $currency = 'RUB',
    ) {
    }
}
```

### Репозитории

Интерфейс репозитория находится в домене, реализация — в инфраструктуре:

```php
// src/Wallet/Repository/WalletRepositoryInterface.php
interface WalletRepositoryInterface
{
    public function findById(WalletId $id): ?Wallet;
    public function save(Wallet $wallet): void;
    public function delete(Wallet $wallet): void;
}

// src/Wallet/Infrastructure/CycleWalletRepository.php
final readonly class CycleWalletRepository implements WalletRepositoryInterface
{
    // ...
}
```

### Форматирование

Мы используем **PHP CS Fixer** (конфиг `.php-cs-fixer.php`):

```bash
vendor/bin/php-cs-fixer fix
```

### Статический анализ

Мы используем **Psalm** (`psalm.xml`, `errorLevel=1`) и **PHPStan** (`phpstan.neon`, level 6):

```bash
vendor/bin/psalm --no-cache
vendor/bin/phpstan analyse
```

## Тестирование

### Типы тестов

- **Unit-тесты** (`tests/Unit/`) — Value Objects, калькуляторы, сервисы домена.
- **Api-тесты** (`tests/Api/`) — функциональные HTTP-тесты API (Codeception + REST-модуль):
  сьют сам поднимает `composer serve` на :8080, ходит с Bearer-токеном admin
  (хелпер `tests/Support/Helper/Auth.php`), **делит общую БД** со всеми остальными
  прогонами — тесты обязаны подчищать за собой данные и не рассчитывать на id сидов.
- **Console-тесты** (`tests/Console/`) — консольные команды.
- **Functional-тесты** (`tests/Functional/`) — базовая функциональность приложения.

### Запуск тестов

```bash
# Весь набор (Docker, APP_ENV=test, БД finance_test готовится автоматически)
make test

# Отдельные сьюты / один файл / фильтр по цесту
make test -- Unit
make test -- Api
make test -- Api --filter TaxCest
make test -- Api FixedAssetCest

# Несколько цестов: пайп экранируется, иначе Makefile передаст его в шелл контейнера
make test -- Api "--filter" 'UsersCest\|AuthCest'

# Только прогон codecept без подготовки БД
make codecept -- run Unit
```

`composer test` (=`codecept run`) тоже работает, но требует уже поднятой БД и
настроенного окружения.

### Покрытие

Ориентир — покрытие веток доменной логики тестами, а не измеренный процент: штатного
инструментального отчёта о покрытии в проекте нет (`make test-coverage` требует
Xdebug/`APP_C3` и в основном сценарии не используется). Для проверки покрытия при
желании — отдельный прогон phpunit/Xdebug coverage.

## Процесс pull request

### Перед созданием PR

1. Убедитесь, что ваша ветка синхронизирована с `dev`.
2. Запустите тесты: `make test -- Unit` и `make test -- Api`.
3. Запустите статический анализ: `vendor/bin/psalm --no-cache`, `vendor/bin/phpstan analyse`.
4. Запустите форматирование: `vendor/bin/php-cs-fixer fix`.
5. Обновите документацию, если необходимо.

### Создание PR

1. Заполните шаблон PR.
2. Укажите связанные issue: `Closes #123`.
3. Опишите изменения.
4. Добавьте скриншоты (если применимо).

### Ревью

- PR должен быть одобрен **минимум одним** мейнтейнером.
- Все комментарии должны быть разрешены.
- CI должен пройти успешно.

### Слияние

Мы используем **Squash and Merge** для feature-веток.

## Лицензирование вклада

Проект распространяется под лицензией **AGPL-3.0**.

Отправляя pull request, вы соглашаетесь с тем, что:

1. Ваш вклад лицензируется под **AGPL-3.0**.
2. Вы являетесь автором вклада или имеете право его предоставить.
3. Ваш вклад не нарушает права третьих лиц.

### Подпись коммитов

Мы рекомендуем подписывать коммиты с помощью GPG:

```bash
git commit -S -m "feat(wallet): add balance calculation"
```

### Developer Certificate of Origin (DCO)

Мы используем **DCO** вместо CLA. Это означает, что вы подтверждаете, что имеете право на свой вклад. Добавьте в коммит:

```
Signed-off-by: Your Name <your.email@example.com>
```

Это можно сделать автоматически:

```bash
git commit -s -m "feat(wallet): add balance calculation"
```

## Связь

- **GitHub Issues:** [gitverse.ru/zloizaya/finik/issues](https://gitverse.ru/zloizaya/finik/issues) — для сообщений об ошибках и предложений.
- **GitHub Discussions:** [gitverse.ru/zloizaya/finik/discussions](https://gitverse.ru/zloizaya/finik/discussions) — для общих вопросов.

## Спасибо!

Ваш вклад делает Finik лучше. Спасибо за участие!