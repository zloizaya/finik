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

namespace App\Module\Bank\Infrastructure\Repository;

use App\Module\Bank\Domain\Entity\BankStatementImport;
use App\Module\Bank\Domain\Repository\BankStatementImportRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleBankStatementImportRepository extends AbstractCycleRepository implements BankStatementImportRepositoryInterface
{
    protected function entityClass(): string
    {
        return BankStatementImport::class;
    }

    public function findByConnectionAndExternalId(
        int $bankConnectionId,
        string $externalOperationId,
    ): ?BankStatementImport {
        $import = $this->repository()->findOne([
            'bank_connection_id' => $bankConnectionId,
            'external_operation_id' => $externalOperationId,
        ]);

        return $import instanceof BankStatementImport ? $import : null;
    }

    public function exists(int $bankConnectionId, string $externalOperationId): bool
    {
        return $this->findByConnectionAndExternalId($bankConnectionId, $externalOperationId) !== null;
    }

    public function save(BankStatementImport $import): void
    {
        $this->persist($import);
    }
}