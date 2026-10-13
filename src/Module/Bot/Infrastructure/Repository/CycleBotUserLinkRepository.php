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

use App\Module\Bot\Domain\Entity\BotUserLink;
use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Bot\Domain\Repository\BotUserLinkRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

/**
 * Привязки аккаунтов мессенджеров к пользователям Finik.
 *
 * Списки всегда в стабильном порядке `id ASC`: порядок строк в выдаче без
 * ORDER BY в Postgres произволен и меняется после UPDATE (см. правила проекта).
 */
final class CycleBotUserLinkRepository extends AbstractCycleRepository implements BotUserLinkRepositoryInterface
{
    protected function entityClass(): string
    {
        return BotUserLink::class;
    }

    public function findAll(?array $userIds = null): array
    {
        /** @var Select<BotUserLink> $select */
        $select = $this->repository()->select();

        if ($userIds !== null) {
            if ($userIds === []) {
                return [];
            }
            $select->andWhere('user_id', 'IN', $userIds);
        }

        /** @var list<BotUserLink> $entities */
        $entities = iterator_to_array($select->orderBy('id', 'ASC')->fetchAll(), false);

        return $entities;
    }

    public function findById(int $id): ?BotUserLink
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof BotUserLink ? $entity : null;
    }

    public function findByProvider(BotProvider $provider): array
    {
        /** @var list<BotUserLink> $entities */
        $entities = iterator_to_array(
            $this->repository()
                ->select()
                ->where('provider', $provider->value)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $entities;
    }

    public function findByUserId(int $userId): array
    {
        /** @var list<BotUserLink> $entities */
        $entities = iterator_to_array(
            $this->repository()
                ->select()
                ->where('user_id', $userId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $entities;
    }

    public function findByExternalUser(BotProvider $provider, string $externalUserId): ?BotUserLink
    {
        $entity = $this->repository()
            ->select()
            ->where('provider', $provider->value)
            ->andWhere('external_user_id', $externalUserId)
            ->fetchOne();

        return $entity instanceof BotUserLink ? $entity : null;
    }

    public function findByUserAndProvider(BotProvider $provider, int $userId): ?BotUserLink
    {
        $entity = $this->repository()
            ->select()
            ->where('provider', $provider->value)
            ->andWhere('user_id', $userId)
            ->orderBy('id', 'ASC')
            ->fetchOne();

        return $entity instanceof BotUserLink ? $entity : null;
    }

    public function save(BotUserLink $link): void
    {
        $this->persist($link);
    }

    public function delete(BotUserLink $link): void
    {
        $this->deleteEntity($link);
    }

    public function deleteByUserId(int $userId): int
    {
        $links = $this->findByUserId($userId);
        foreach ($links as $link) {
            $this->deleteEntity($link);
        }

        return count($links);
    }

    public function deleteByProvider(BotProvider $provider): int
    {
        $links = $this->findByProvider($provider);
        foreach ($links as $link) {
            $this->deleteEntity($link);
        }

        return count($links);
    }
}