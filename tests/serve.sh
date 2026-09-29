#!/bin/sh
# Finik — тестовый HTTP-сервер для Codeception.
#
# Поднимает FrankenPHP в worker-режиме на порту 8080 — тот же сервер и тот же
# режим исполнения, что в docker/dev/Caddyfile (продакшен/дев). Раньше сьют
# поднимал `composer serve` (встроенный PHP-сервер, SAPI CLI, без opcache и с
# xdebug в режиме develop): один запрос занимал ~5 c, полный прогон — около
# 10 часов. С FrankenPHP запрос занимает ~20 мс, тот же прогон — минуты.
#
# Скрипт блокируется до готовности порта и только затем отдаёт управление
# процессу сервера: FrankenPHP стартует ~25 c (обход дерева на `watch`),
# на нагруженном хосте — дольше, поэтому фиксированной паузы не хватает.

set -eu

PORT=8080
CONFIG=/app/tests/Caddyfile
SERVER_NAME=":${PORT}"
export SERVER_NAME

# Каталог ini-override'ов тестового прогона (персистентный кэш opcache).
PHP_INI_SCAN_DIR="/usr/local/etc/php/conf.d:/app/tests/php-conf.d"
export PHP_INI_SCAN_DIR

frankenphp run --config "$CONFIG" --adapter caddyfile &
SERVER_PID=$!

attempt=0
while [ "$attempt" -lt 90 ]; do
    if curl -sf -o /dev/null "http://127.0.0.1:${PORT}/health"; then
        echo "FrankenPHP готов на порту ${PORT} (${attempt} попыток)"
        break
    fi

    if ! kill -0 "$SERVER_PID" 2>/dev/null; then
        echo "FrankenPHP завершился, не успев подняться" >&2
        exit 1
    fi

    attempt=$((attempt + 1))
    sleep 2
done

if [ "$attempt" -ge 90 ]; then
    echo "FrankenPHP не поднялся за 180 c" >&2
    kill "$SERVER_PID" 2>/dev/null || true
    exit 1
fi

wait "$SERVER_PID"
