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

use App\Module\Bot\Domain\Entity\BotLinkCode;

/**
 * Хранилище одноразовых кодов привязки аккаунта (`/link <код>`).
 *
 * Отдельная таблица вместо `settings`: коды живут 10 минут, их много
 * (по одному на каждого сотрудника) и удалять их нужно массово — засорять
 * справочник настроек нельзя.
 */
interface BotLinkCodeRepositoryInterface
{
    public function findByCode(string $code): ?BotLinkCode;

    /** Найти действующий (не истёкший) код пользователя. */
    public function findActiveByUserId(int $userId): ?BotLinkCode;

    public function save(BotLinkCode $linkCode): void;

    public function delete(BotLinkCode $linkCode): void;

    /** Удалить код пользователя (все провайдеры). */
    public function deleteByUserId(int $userId): int;

    /** Удалить просроченные коды. */
    public function deleteExpired(): int;
}