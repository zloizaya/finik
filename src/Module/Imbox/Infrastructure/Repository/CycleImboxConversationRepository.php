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

namespace App\Module\Imbox\Infrastructure\Repository;

use App\Module\Imbox\Domain\Entity\ImboxConversation;
use App\Module\Imbox\Domain\Enum\ImboxProvider;
use App\Module\Imbox\Domain\Repository\ImboxConversationRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;
use DateTimeImmutable;

use function in_array;
use function is_string;
use function preg_replace;
use function iterator_to_array;
use function str_ends_with;
use function str_replace;
use function strtolower;
use function trim;

final class CycleImboxConversationRepository extends AbstractCycleRepository implements
    ImboxConversationRepositoryInterface
{
    protected function entityClass(): string
    {
        return ImboxConversation::class;
    }

    public function findById(int $id): ?ImboxConversation
    {
        $conversation = $this->repository()->findByPK($id);

        return $conversation instanceof ImboxConversation ? $conversation : null;
    }

    public function findByExternal(ImboxProvider $provider, string $externalConversationId): ?ImboxConversation
    {
        $conversation = $this->repository()
            ->select()
            ->where('provider', $provider->value)
            ->where('external_conversation_id', $externalConversationId)
            ->fetchOne();

        return $conversation instanceof ImboxConversation ? $conversation : null;
    }

    public function page(array $filters, PaginationParams $params): PaginatedResult
    {
        $select = $this->repository()->select();
        $this->applyFilters($select, $filters);

        /** @var PaginatedResult<ImboxConversation> $result */
        $result = $this->paginate($select, $this->resolveOrder($filters['sort'] ?? null), $params);

        return $result;
    }

    public function findChangedSince(DateTimeImmutable $since, int $limit = 100): array
    {
        /** @var list<ImboxConversation> $conversations */
        $conversations = iterator_to_array(
            $this->repository()
                ->select()
                ->where('updated_at', '>', $since->format('Y-m-d H:i:s'))
                ->orderBy('updated_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->limit($limit)
                ->fetchAll(),
            false,
        );

        return $conversations;
    }

    public function findByCounterparty(int $counterpartyId, int $limit = 5): array
    {
        return $this->findByLink('counterparty_id', $counterpartyId, $limit);
    }

    public function findByContact(int $contactId, int $limit = 5): array
    {
        return $this->findByLink('contact_id', $contactId, $limit);
    }

    public function findByDeal(int $dealId, int $limit = 5): array
    {
        return $this->findByLink('deal_id', $dealId, $limit);
    }

    public function save(ImboxConversation $conversation): void
    {
        $this->persist($conversation);
    }

    /**
     * @return list<ImboxConversation>
     */
    private function findByLink(string $column, int $id, int $limit): array
    {
        /** @var list<ImboxConversation> $conversations */
        $conversations = iterator_to_array(
            $this->repository()
                ->select()
                ->where($column, $id)
                ->orderBy('last_message_at', 'DESC')
                ->orderBy('id', 'DESC')
                ->limit($limit)
                ->fetchAll(),
            false,
        );

        return $conversations;
    }

    /**
     * @param array<array-key, mixed> $filters
     */
    private function applyFilters(Select $select, array $filters): void
    {
        foreach (['provider', 'channel', 'status'] as $field) {
            $value = $filters[$field] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $select->where($field, trim($value));
            }
        }

        foreach (['counterpartyId', 'contactId', 'dealId', 'responsibleUserId'] as $field) {
            $value = $filters[$field] ?? null;
            if (is_int($value) && $value > 0) {
                $select->where($this->snakeCase($field), $value);
            }
        }

        $favorite = $filters['isFavorite'] ?? null;
        if (is_bool($favorite)) {
            $select->where('is_favorite', $favorite);
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $select->where(static function (QueryBuilder $query) use ($like): void {
                $query->where('subject', 'like', $like)
                    ->orWhere('last_message_preview', 'like', $like);
            });
        }

        $dateFrom = $filters['dateFrom'] ?? null;
        if ($dateFrom instanceof DateTimeImmutable) {
            $select->where('last_message_at', '>=', $dateFrom->format('Y-m-d H:i:s'));
        }

        $dateTo = $filters['dateTo'] ?? null;
        if ($dateTo instanceof DateTimeImmutable) {
            $select->where('last_message_at', '<=', $dateTo->format('Y-m-d H:i:s'));
        }

        $canViewDeal = ($filters['canViewDeal'] ?? true) === true;
        $canViewContact = ($filters['canViewContact'] ?? true) === true;
        $canViewCounterparty = ($filters['canViewCounterparty'] ?? true) === true;
        $this->applyAccessFilter($select, $canViewDeal, $canViewContact, $canViewCounterparty);
    }

    private function applyAccessFilter(
        Select $select,
        bool $canViewDeal,
        bool $canViewContact,
        bool $canViewCounterparty,
    ): void {
        if ($canViewDeal && $canViewContact && $canViewCounterparty) {
            return;
        }

        $select->where(static function (QueryBuilder $query) use (
            $canViewDeal,
            $canViewContact,
            $canViewCounterparty,
        ): void {
            if ($canViewDeal) {
                $query->where('deal_id', '!=', null);
                $query->orWhere(static function (QueryBuilder $withoutDeal) use (
                    $canViewContact,
                    $canViewCounterparty,
                ): void {
                    $withoutDeal->where('deal_id', null);
                    self::applyLinkedFilter($withoutDeal, $canViewContact, $canViewCounterparty);
                });

                return;
            }

            $query->where('deal_id', null);
            self::applyLinkedFilter($query, $canViewContact, $canViewCounterparty);
        });
    }

    private static function applyLinkedFilter(
        QueryBuilder $query,
        bool $canViewContact,
        bool $canViewCounterparty,
    ): void {
        if ($canViewContact && $canViewCounterparty) {
            return;
        }

        if ($canViewContact) {
            $query->where(static function (QueryBuilder $linked): void {
                $linked->where(static function (QueryBuilder $withContact): void {
                    $withContact->where('contact_id', '!=', null);
                })->orWhere(static function (QueryBuilder $withoutContact): void {
                    $withoutContact->where('contact_id', null)->where('counterparty_id', null);
                });
            });

            return;
        }

        $query->where('contact_id', null);
        if (!$canViewCounterparty) {
            $query->where('counterparty_id', null);
        }
    }

    /**
     * @return array<string, string>
     */
    /**
     * @return non-empty-array<non-empty-string, 'ASC'|'DESC'>
     */
    private function resolveOrder(mixed $sort): array
    {
        $sort = is_string($sort) ? trim($sort) : '';
        /** @var 'ASC'|'DESC' $direction */
        $direction = str_ends_with($sort, '_asc') ? 'ASC' : 'DESC';
        $column = str_replace('_asc', '', $sort);

        if (!in_array($column, ['last_message_at', 'unread_count', 'created_at'], true)) {
            $column = 'last_message_at';
        }

        /** @var non-empty-array<non-empty-string, 'ASC'|'DESC'> $order */
        $order = [$column => $direction, 'id' => $direction];

        return $order;
    }

    private function snakeCase(string $value): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $value));
    }
}
