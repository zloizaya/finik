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

namespace App\Module\Notification\Infrastructure\Repository;

use App\Module\Notification\Domain\Entity\Notification;
use App\Module\Notification\Domain\Enum\NotificationChannel;
use App\Module\Notification\Domain\Enum\NotificationStatus;
use App\Module\Notification\Domain\Repository\NotificationReadRepositoryInterface;
use App\Module\Notification\Domain\Repository\NotificationRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleNotificationRepository extends AbstractCycleRepository implements NotificationRepositoryInterface
{
    public function __construct(
        private readonly ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly NotificationReadRepositoryInterface $reads,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return Notification::class;
    }

    /**
     * Сбрасывает identity map (ORM heap) перед чтением.
     *
     * В режиме воркера FrankenPHP контейнер и ORM живут между запросами, а
     * `persist()` чистит только UnitOfWork, но не heap. Поэтому inbox отдавал бы
     * статус уведомления, какой он был в момент загрузки сущности в воркер, —
     * консольный `notification:process` (другой процесс) такие изменения не видны.
     */
    private function refreshHeap(): void
    {
        $this->orm->getHeap()->clean();
    }

    public function findById(int $id): ?Notification
    {
        $this->refreshHeap();

        /** @var Notification|null $notification */
        $notification = $this->repository()->findOne(['id' => $id]);

        return $notification;
    }

    /**
     * @param list<string> $statuses пустой список — без фильтра
     * @param list<string> $channels пустой список — без фильтра
     * @return PaginatedResult<Notification>
     */
    public function findForUser(
        int $userId,
        array $statuses = [],
        array $channels = [],
        ?bool $unreadOnly = null,
        ?string $event = null,
        PaginationParams $params = new PaginationParams(1, PaginationParams::DEFAULT_PER_PAGE),
    ): PaginatedResult {
        $this->refreshHeap();

        /** @var Select<Notification> $query */
        $query = $this->repository()
            ->select()
            ->where($this->inboxScope($userId));

        if ($statuses !== []) {
            $query = $query->where('status', 'IN', $statuses);
        }
        if ($channels !== []) {
            $query = $query->where('channel', 'IN', $channels);
        }
        if ($unreadOnly === true) {
            $query = $this->applyUnreadFilter($query, $userId);
        }

        if ($event !== null && $event !== '') {
            $query = $query->where('event', $event);
        }

        return $this->paginate($query, ['created_at' => 'DESC', 'id' => 'DESC'], $params);
    }

    public function findPending(int $limit): array
    {
        /** @var Select $query */
        $query = $this->repository()
            ->select()
            ->where('status', NotificationStatus::PENDING->value)
            ->orderBy('id', 'ASC')
            ->limit($limit);

        /** @var list<Notification> $result */
        $result = iterator_to_array($query->fetchAll(), false);

        return $result;
    }

    public function findByDedupeKeySince(string $dedupeKey, DateTimeImmutable $since): ?Notification
    {
        /** @var Notification|null $notification */
        $notification = $this->repository()
            ->select()
            ->where('dedupe_key', $dedupeKey)
            ->where('created_at', '>=', $since)
            ->orderBy('id', 'DESC')
            ->fetchOne();

        return $notification;
    }

    public function countUnread(int $userId): int
    {
        /** @var Select<Notification> $query */
        $query = $this->repository()
            ->select()
            ->where($this->inboxScope($userId))
            ->where('channel', NotificationChannel::IN_APP->value);

        return $this->applyUnreadFilter($query, $userId)->count();
    }

    /**
     * Inbox-записи пользователя в канале in_app, ещё не отмеченные им как
     * прочитанные (собственные строки и broadcast).
     *
     * @return list<Notification>
     */
    public function findInboxUnreadForUser(int $userId, int $limit = 10000): array
    {
        /** @var Select<Notification> $query */
        $query = $this->repository()
            ->select()
            ->where($this->inboxScope($userId))
            ->where('channel', NotificationChannel::IN_APP->value)
            ->orderBy('id', 'ASC')
            ->limit($limit);

        /** @var list<Notification> $items */
        $items = iterator_to_array($this->applyUnreadFilter($query, $userId)->fetchAll(), false);

        return $items;
    }

    /** Фильтрует запрос inbox-запрос: исключает отмеченные пользователем прочитанными. */
    /**
     * @param Select<Notification> $query
     * @return Select<Notification>
     */
    private function applyUnreadFilter(Select $query, int $userId): Select
    {
        $ids = $this->reads->findNotificationIdsByUser($userId);

        if ($ids === []) {
            return $query;
        }

        return $query->andWhere('id', 'NOT IN', $ids);
    }

    public function save(Notification $notification): void
    {
        $this->persist($notification);
    }

    public function delete(Notification $notification): void
    {
        $this->deleteEntity($notification);
    }

    /**
     * Inbox пользователя: собственные записи плюс broadcast (`user_id IS NULL`).
     */
    private function inboxScope(int $userId): callable
    {
        return static fn (QueryBuilder $q): QueryBuilder => $q
            ->where('user_id', $userId)
            ->orWhere('user_id', null);
    }
}
