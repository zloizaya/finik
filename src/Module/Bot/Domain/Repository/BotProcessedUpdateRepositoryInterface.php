<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Bot\Domain\Repository;

use App\Module\Bot\Domain\Entity\BotProcessedUpdate;
use DateTimeImmutable;

/**
 * Журнал обработанных webhook-updates (ключ идемпотентности).
 *
 * Мессенджер повторяет вызов webhook'а, пока не получил быстрый 200.
 * Без этой таблицы повтор создал бы дубликат транзакции. Строки чистятся
 * командой `bot:updates:purge` — хранить их вечно не нужно: повтор приходит
 * в течение секунд/минут после первого вызова.
 */
interface BotProcessedUpdateRepositoryInterface
{
    public function wasProcessed(string $provider, string $updateId): bool;

    /**
     * Запомнить обработанное обновление.
     *
     * При гонке двух одинаковых повторов второй insert падает на уникальном
     * индексе — исключение подавляется и метод возвращает `false`: с точки
     * зрения обработчика результат тот же (запись уже есть).
     */
    public function markProcessed(string $provider, string $updateId, DateTimeImmutable $processedAt): bool;

    /** Удалить записи старше указанного момента. */
    public function deleteOlderThan(DateTimeImmutable $before): int;
}
