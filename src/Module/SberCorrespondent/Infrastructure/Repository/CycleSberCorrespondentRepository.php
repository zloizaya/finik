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

namespace App\Module\SberCorrespondent\Infrastructure\Repository;

use App\Module\SberCorrespondent\Domain\Entity\SberCorrespondent;
use App\Module\SberCorrespondent\Domain\Repository\SberCorrespondentRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleSberCorrespondentRepository extends AbstractCycleRepository implements SberCorrespondentRepositoryInterface
{
    protected function entityClass(): string
    {
        return SberCorrespondent::class;
    }

    public function findById(int $id): ?SberCorrespondent
    {
        $correspondent = $this->repository()->findByPK($id);

        return $correspondent instanceof SberCorrespondent ? $correspondent : null;
    }

    public function findByExternalId(?string $externalId): ?SberCorrespondent
    {
        if ($externalId === null) {
            return null;
        }

        $correspondent = $this->repository()->findOne(['external_id' => $externalId]);

        return $correspondent instanceof SberCorrespondent ? $correspondent : null;
    }

    public function findByInn(?string $inn): ?SberCorrespondent
    {
        if ($inn === null) {
            return null;
        }

        $correspondent = $this->repository()->findOne(['inn' => $inn]);

        return $correspondent instanceof SberCorrespondent ? $correspondent : null;
    }

    public function findByName(?string $name): ?SberCorrespondent
    {
        if ($name === null || trim($name) === '') {
            return null;
        }

        $correspondent = $this->repository()->findOne(['name' => $name]);

        return $correspondent instanceof SberCorrespondent ? $correspondent : null;
    }

    public function findByCompositeKey(?string $inn, ?string $accountNumber): ?SberCorrespondent
    {
        if ($inn === null || $accountNumber === null) {
            return null;
        }

        $correspondent = $this->repository()->findOne([
            'inn' => $inn,
            'account_number' => $accountNumber,
        ]);

        return $correspondent instanceof SberCorrespondent ? $correspondent : null;
    }

    public function save(SberCorrespondent $correspondent): void
    {
        $this->persist($correspondent);
    }

    public function search(string $query, int $limit, int $offset): array
    {
        $select = $this->repository()->select()
            ->where('name', 'LIKE', '%' . $query . '%')
            ->orWhere('inn', 'LIKE', '%' . $query . '%')
            ->orWhere('account_number', 'LIKE', '%' . $query . '%')
            ->orderBy('id', 'ASC')
            ->offset($offset)
            ->limit($limit);

        /** @var list<SberCorrespondent> $rows */
        $rows = iterator_to_array($select, false);

        return $rows;
    }

    public function deleteAll(): void
    {
        foreach ($this->repository()->findAll() as $correspondent) {
            if ($correspondent instanceof SberCorrespondent) {
                $this->deleteEntity($correspondent);
            }
        }
    }
}