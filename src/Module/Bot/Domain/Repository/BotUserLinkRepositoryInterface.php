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

use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Bot\Domain\Entity\BotUserLink;

/**
 * Хранилище привязок «аккаунт мессенджера → пользователь Finik».
 */
interface BotUserLinkRepositoryInterface
{
    /**
     * @param list<int>|null $userIds ограничить список пользователями
     *
     * @return list<BotUserLink>
     */
    public function findAll(?array $userIds = null): array;

    public function findById(int $id): ?BotUserLink;

    /** @return list<BotUserLink> */
    public function findByProvider(BotProvider $provider): array;

    /** @return list<BotUserLink> */
    public function findByUserId(int $userId): array;

    public function findByExternalUser(BotProvider $provider, string $externalUserId): ?BotUserLink;

    public function findByUserAndProvider(BotProvider $provider, int $userId): ?BotUserLink;

    public function save(BotUserLink $link): void;

    public function delete(BotUserLink $link): void;

    /**
     * Удалить все привязки пользователя (во всех мессенджерах).
     */
    public function deleteByUserId(int $userId): int;

    /** Удалить привязки всех пользователей конкретного мессенджера. */
    public function deleteByProvider(BotProvider $provider): int;
}