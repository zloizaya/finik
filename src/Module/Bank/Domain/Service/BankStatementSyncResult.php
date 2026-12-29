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

namespace App\Module\Bank\Domain\Service;

/**
 * Статистика синхронизации банковской выписки отдельного подключения.
 */
final readonly class BankStatementSyncResult
{
    /**
     * @param list<string> $errors
     */
    public function __construct(
        private string $status,
        private int $operationsImported,
        private int $operationsSkipped,
        private array $errors = [],
        private int $matchedInvoices = 0,
    ) {
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getOperationsImported(): int
    {
        return $this->operationsImported;
    }

    public function getOperationsSkipped(): int
    {
        return $this->operationsSkipped;
    }

    public function getMatchedInvoices(): int
    {
        return $this->matchedInvoices;
    }

    /**
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @return array{status: string, operationsImported: int, operationsSkipped: int, errors: list<string>, matchedInvoices: int}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'operationsImported' => $this->operationsImported,
            'operationsSkipped' => $this->operationsSkipped,
            'errors' => $this->errors,
            'matchedInvoices' => $this->matchedInvoices,
        ];
    }
}
