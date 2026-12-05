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

namespace App\Module\Counterparty\Infrastructure\Repository;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;

use function iterator_to_array;
use function preg_replace;
use function strlen;
use function substr;
use function trim;

final class CycleCounterpartyRepository extends AbstractCycleRepository implements CounterpartyRepositoryInterface
{
    protected function entityClass(): string
    {
        return Counterparty::class;
    }

    public function findById(int $id): ?Counterparty
    {
        $counterparty = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $counterparty instanceof Counterparty ? $counterparty : null;
    }

    public function findWithDeleted(int $id): ?Counterparty
    {
        $counterparty = $this->repository()->findByPK($id);

        return $counterparty instanceof Counterparty ? $counterparty : null;
    }

    public function findByExternalId(?string $externalId): ?Counterparty
    {
        if ($externalId === null) {
            return null;
        }

        $counterparty = $this->repository()
            ->select()
            ->where('external_id', $externalId)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $counterparty instanceof Counterparty ? $counterparty : null;
    }

    public function findByInn(?string $inn): ?Counterparty
    {
        if ($inn === null) {
            return null;
        }

        $counterparty = $this->repository()
            ->select()
            ->where('inn', $inn)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $counterparty instanceof Counterparty ? $counterparty : null;
    }

    public function findByOgrn(?string $ogrn): ?Counterparty
    {
        if ($ogrn === null) {
            return null;
        }

        $counterparty = $this->repository()
            ->select()
            ->where('ogrn', $ogrn)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $counterparty instanceof Counterparty ? $counterparty : null;
    }

    public function findMergeCandidates(?string $inn, ?string $ogrn, ?string $name): array
    {
        $select = $this->repository()
            ->select()
            ->where('deleted_at', null)
            ->andWhere('merged_into_id', null);

        $hasFilter = false;
        $select->where(static function (QueryBuilder $q) use ($inn, $ogrn, $name, &$hasFilter): void {
            if ($inn !== null && trim($inn) !== '') {
                $q->orWhere('inn', $inn);
                $hasFilter = true;
            }

            if ($ogrn !== null && trim($ogrn) !== '') {
                $q->orWhere('ogrn', $ogrn);
                $hasFilter = true;
            }

            if ($name !== null && trim($name) !== '') {
                $q->orWhere('name', 'ILIKE', trim($name));
                $hasFilter = true;
            }
        });

        if (!$hasFilter) {
            return [];
        }

        /** @var list<Counterparty> $result */
        $result = iterator_to_array($select->orderBy('id', 'ASC')->fetchAll(), false);

        return $result;
    }

    public function findAllActive(): array
    {
        /** @var list<Counterparty> $result */
        $result = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deleted_at', null)
                ->andWhere('merged_into_id', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $result;
    }

    public function findByMergedInto(int $canonicalId): array
    {
        /** @var list<Counterparty> $result */
        $result = iterator_to_array(
            $this->repository()
                ->select()
                ->where('merged_into_id', $canonicalId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $result;
    }

    public function isMerged(int $id): bool
    {
        $counterparty = $this->repository()->findByPK($id);

        return $counterparty instanceof Counterparty && $counterparty->isMerged();
    }

    public function findByName(?string $name): ?Counterparty
    {
        if ($name === null || trim($name) === '') {
            return null;
        }

        $counterparty = $this->repository()
            ->select()
            ->where('name', $name)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $counterparty instanceof Counterparty ? $counterparty : null;
    }

    public function findByEmail(?string $email): ?Counterparty
    {
        if ($email === null || trim($email) === '') {
            return null;
        }

        $counterparty = $this->repository()
            ->select()
            ->where('email', $email)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $counterparty instanceof Counterparty ? $counterparty : null;
    }

    public function findByPhone(?string $phone): ?Counterparty
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 10) {
            return null;
        }

        $lastTen = substr($digits, -10);
        $candidates = $this->repository()
            ->select()
            ->where('phone', 'LIKE', '%' . $lastTen . '%')
            ->andWhere('deleted_at', null)
            ->orderBy('id', 'ASC')
            ->fetchAll();

        foreach ($candidates as $candidate) {
            if (!$candidate instanceof Counterparty) {
                continue;
            }
            $candidatePhone = $candidate->getPhone();
            if ($candidatePhone === null) {
                continue;
            }
            $candidateDigits = preg_replace('/\D+/', '', $candidatePhone) ?? '';
            if (strlen($candidateDigits) >= 10 && substr($candidateDigits, -10) === $lastTen) {
                return $candidate;
            }
        }

        return null;
    }

    public function existsEmail(string $email, ?int $exceptId = null): bool    {
        $select = $this->repository()
            ->select()
            ->where('email', $email)
            ->andWhere('deleted_at', null);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->limit(1)->fetchOne() instanceof Counterparty;
    }

    public function findByCompositeKey(?string $inn, ?string $accountNumber): ?Counterparty
    {
        if ($inn === null || $accountNumber === null) {
            return null;
        }

        $counterparty = $this->repository()
            ->select()
            ->where('inn', $inn)
            ->andWhere('account_number', $accountNumber)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $counterparty instanceof Counterparty ? $counterparty : null;
    }

    public function save(Counterparty $counterparty): void
    {
        $this->persist($counterparty);
    }

    public function delete(Counterparty $counterparty): void
    {
        $counterparty->markDeleted();
        $this->persist($counterparty);
    }

    public function restore(Counterparty $counterparty): void
    {
        $counterparty->restore();
        $this->persist($counterparty);
    }

    public function searchPage(
        PaginationParams $params,
        string $query,
        ?string $role = null,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
    ): PaginatedResult {
        /** @var Select<Counterparty> $select */
        $select = $this->repository()->select();

        if (!$includeDeleted) {
            $select->where('deleted_at', null);
        }

        if ($role === 'customer') {
            $select->where('is_customer', true);
        } elseif ($role === 'supplier') {
            $select->where('is_supplier', true);
        }

        if ($legalEntityId !== null) {
            $select->where(static function (QueryBuilder $q) use ($legalEntityId): void {
                $q->where('legal_entity_id', $legalEntityId)->orWhere('legal_entity_id', null);
            });
        }

        if ($query !== '') {
            $select->where(static function (QueryBuilder $q) use ($query): void {
                $q->where('name', 'LIKE', '%' . $query . '%')
                    ->orWhere('inn', 'LIKE', '%' . $query . '%')
                    ->orWhere('account_number', 'LIKE', '%' . $query . '%');
            });
        }

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function resolveForOperation(
        ?string $inn,
        ?string $name,
        ?string $email = null,
        ?string $ogrn = null,
    ): ?Counterparty {
        if ($inn !== null && trim($inn) !== '') {
            $found = $this->findByInn($inn);
            if ($found !== null) {
                return $found;
            }
        }

        if ($ogrn !== null && trim($ogrn) !== '') {
            $found = $this->findByOgrn($ogrn);
            if ($found !== null) {
                return $found;
            }
        }

        if ($email !== null && trim($email) !== '') {
            $found = $this->findByEmail($email);
            if ($found !== null) {
                return $found;
            }
        }

        return $this->findByName($name);
    }

    public function deleteAll(): void
    {
        foreach ($this->repository()->findAll() as $counterparty) {
            if ($counterparty instanceof Counterparty) {
                $this->deleteEntity($counterparty);
            }
        }
    }
}