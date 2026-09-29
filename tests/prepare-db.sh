#!/bin/sh

# Подготовка тестовой БД перед прогоном Codeception.
#
# Тесты используют ОТДЕЛЬНУЮ базу (POSTGRES_DB=finance_test), общую с dev-БД:
# прогон начинается с чистого состояния, иначе остатки прошлых прогонов
# (сироты от упавших сценариев) ломают агрегаты отчётов и проверки курсов.
#
# Порядок — как при первичном развёртывании (см. AGENTS.md):
# миграции → сиды категорий/контрагентов → RBAC-права → демо-пользователи.

set -eu

DB_NAME="${POSTGRES_DB:-finance_test}"
DB_HOST="${DB_HOST:-db}"
DB_PORT="${DB_PORT:-5432}"
DB_USER="${POSTGRES_USER:-finance}"
DB_PASSWORD="${POSTGRES_PASSWORD:-finance}"

# Имя БД подставляется в SQL — допускаем только безопасный идентификатор.
case "$DB_NAME" in
    *[!A-Za-z0-9_]*)
        echo "prepare-db: недопустимое имя БД: $DB_NAME" >&2
        exit 1
        ;;
esac

DB_NAME="$DB_NAME" DB_HOST="$DB_HOST" DB_PORT="$DB_PORT" DB_USER="$DB_USER" DB_PASSWORD="$DB_PASSWORD" php -r '
$name = (string) getenv("DB_NAME");
$dsn = sprintf(
    "pgsql:host=%s;port=%s;dbname=postgres",
    (string) getenv("DB_HOST"),
    (string) getenv("DB_PORT"),
);
$pdo = new PDO($dsn, (string) getenv("DB_USER"), (string) getenv("DB_PASSWORD"));
// WITH (FORCE) рвёт оставшиеся подключения (например, от прошлого прогона).
$pdo->exec("DROP DATABASE IF EXISTS " . $name . " WITH (FORCE)");
$pdo->exec("CREATE DATABASE " . $name);
echo "prepare-db: база " . $name . " пересоздана" . PHP_EOL;
'

php ./yii migrate:up --no-interaction
php ./yii db:seed
php ./yii admin:sync
php ./yii user:seed

echo "prepare-db: тестовая БД готова"
