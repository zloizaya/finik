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

namespace App\Module\Import\Infrastructure\Repository;

use App\Module\Import\Domain\Entity\ImportRowFingerprint;
use App\Module\Import\Domain\Repository\ImportRowFingerprintRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function array_map;
use function iterator_to_array;

final class CycleImportRowFingerprintRepository extends AbstractCycleRepository implements ImportRowFingerprintRepositoryInterface
{
    protected function entityClass(): string
    {
        return ImportRowFingerprint::class;
    }

    public function findExisting(array $fingerprints): array
    {
        if ($fingerprints === []) {
            return [];
        }

        /** @var Select<ImportRowFingerprint> $select */
        $select = $this->repository()->select();
        $select->where('fingerprint', 'in', $fingerprints);

        /** @var list<ImportRowFingerprint> $rows */
        $rows = iterator_to_array($select->fetchAll(), false);

        return array_map(
            static fn (ImportRowFingerprint $row): string => $row->getFingerprint(),
            $rows,
        );
    }

    public function saveMany(array $fingerprints): void
    {
        $this->persistAll($fingerprints);
    }
}
