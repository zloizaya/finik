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

namespace App\Module\Salebot\Infrastructure\Repository;

use App\Module\Salebot\Domain\Entity\SalebotClient;
use App\Module\Salebot\Domain\Repository\SalebotClientRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select\QueryBuilder;

use function iterator_to_array;
use function trim;

final class CycleSalebotClientRepository extends AbstractCycleRepository implements SalebotClientRepositoryInterface
{
    protected function entityClass(): string
    {
        return SalebotClient::class;
    }

    public function findById(int $id): ?SalebotClient
    {
        $client = $this->repository()->findByPK($id);

        return $client instanceof SalebotClient ? $client : null;
    }

    public function findByExternalId(string $externalClientId): ?SalebotClient
    {
        $client = $this->repository()
            ->select()
            ->where('external_client_id', $externalClientId)
            ->fetchOne();

        return $client instanceof SalebotClient ? $client : null;
    }

    public function findByPhone(?string $phone): ?SalebotClient
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $client = $this->repository()
            ->select()
            ->where('phone', $phone)
            ->orderBy('id', 'ASC')
            ->fetchOne();

        return $client instanceof SalebotClient ? $client : null;
    }

    public function findByEmail(?string $email): ?SalebotClient
    {
        if ($email === null || trim($email) === '') {
            return null;
        }

        $client = $this->repository()
            ->select()
            ->where('email', $email)
            ->orderBy('id', 'ASC')
            ->fetchOne();

        return $client instanceof SalebotClient ? $client : null;
    }

    public function findFirstByCounterpartyOrContact(int $counterpartyId, ?int $contactId): ?SalebotClient
    {
        $select = $this->repository()->select();
        if ($contactId !== null) {
            $select->where('contact_id', $contactId);
        } else {
            $select->where('counterparty_id', $counterpartyId);
        }

        $client = $select->orderBy('id', 'ASC')->fetchOne();
        if ($client instanceof SalebotClient) {
            return $client;
        }

        if ($contactId !== null) {
            $client = $this->repository()
                ->select()
                ->where('counterparty_id', $counterpartyId)
                ->orderBy('id', 'ASC')
                ->fetchOne();
        }

        return $client instanceof SalebotClient ? $client : null;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        /** @var list<SalebotClient> $clients */
        $clients = iterator_to_array(
            $this->repository()
                ->select()
                ->where('counterparty_id', $counterpartyId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $clients;
    }

    public function page(?string $search, ?bool $unmatched, PaginationParams $params): PaginatedResult
    {
        $select = $this->repository()->select();

        if ($unmatched === true) {
            $select->where('counterparty_id', null);
        } elseif ($unmatched === false) {
            $select->where('counterparty_id', '!=', null);
        }

        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $select->where(static function (QueryBuilder $query) use ($like): void {
                $query->where('name', 'LIKE', $like)
                    ->orWhere('phone', 'LIKE', $like)
                    ->orWhere('email', 'LIKE', $like)
                    ->orWhere('external_client_id', 'LIKE', $like);
            });
        }

        /** @var PaginatedResult<SalebotClient> $result */
        $result = $this->paginate($select, ['id' => 'ASC'], $params);

        return $result;
    }

    public function save(SalebotClient $client): void
    {
        $this->persist($client);
    }

    public function countByCounterparty(int $counterpartyId): int
    {
        return $this->repository()
            ->select()
            ->where('counterparty_id', $counterpartyId)
            ->count();
    }
}
