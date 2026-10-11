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

namespace App\Module\Idempotency\Domain\Service;

use App\Module\Idempotency\Domain\Entity\IdempotencyKey;
use App\Module\Idempotency\Domain\ValueObject\IdempotencyDecision;
use DateTimeImmutable;

interface IdempotencyServiceInterface
{
    /**
     * Зарезервировать ключ под текущий запрос либо вернуть решение о повторе/конфликте.
     *
     * @param string $endpoint `METHOD /path`
     * @param string|null $userId ключ уникален в паре с пользователем
     */
    public function begin(string $key, string $endpoint, string $requestHash, string|null $userId = null): IdempotencyDecision;

    /**
     * Сохранить успешный ответ: последующие повторы с тем же ключом его воспроизведут.
     */
    public function complete(IdempotencyKey $record, int $status, string $body, string|null $contentType = null): void;

    /**
     * Убрать ключ после ошибки: клиент должен иметь возможность повторить запрос.
     */
    public function discard(IdempotencyKey $record): void;

    /**
     * Удалить просроченные ключи (housekeeping).
     */
    public function purgeExpired(DateTimeImmutable $now): int;
}
