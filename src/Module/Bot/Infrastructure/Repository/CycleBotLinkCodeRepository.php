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

namespace App\Module\Bot\Infrastructure\Repository;

use App\Module\Bot\Domain\Entity\BotLinkCode;
use App\Module\Bot\Domain\Repository\BotLinkCodeRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

/**
 * Одноразовые коды привязки аккаунта.
 */
final class CycleBotLinkCodeRepository extends AbstractCycleRepository implements BotLinkCodeRepositoryInterface
{
    protected function entityClass(): string
    {
        return BotLinkCode::class;
    }

    public function findByCode(string $code): ?BotLinkCode
    {
        $entity = $this->repository()
            ->select()
            ->where('code', $code)
            ->fetchOne();

        return $entity instanceof BotLinkCode ? $entity : null;
    }

    public function findActiveByUserId(int $userId): ?BotLinkCode
    {
        $entity = $this->repository()
            ->select()
            ->where('user_id', $userId)
            ->andWhere('expires_at', '>', new DateTimeImmutable())
            ->orderBy('id', 'DESC')
            ->fetchOne();

        return $entity instanceof BotLinkCode ? $entity : null;
    }

    public function save(BotLinkCode $linkCode): void
    {
        $this->persist($linkCode);
    }

    public function delete(BotLinkCode $linkCode): void
    {
        $this->deleteEntity($linkCode);
    }

    public function deleteByUserId(int $userId): int
    {
        /** @var list<BotLinkCode> $codes */
        $codes = iterator_to_array(
            $this->repository()
                ->select()
                ->where('user_id', $userId)
                ->fetchAll(),
            false,
        );

        foreach ($codes as $code) {
            $this->deleteEntity($code);
        }

        return count($codes);
    }

    public function deleteExpired(): int
    {
        /** @var list<BotLinkCode> $codes */
        $codes = iterator_to_array(
            $this->repository()
                ->select()
                ->where('expires_at', '<=', new DateTimeImmutable())
                ->fetchAll(),
            false,
        );

        foreach ($codes as $code) {
            $this->deleteEntity($code);
        }

        return count($codes);
    }
}