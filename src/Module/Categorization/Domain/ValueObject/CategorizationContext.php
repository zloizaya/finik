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

namespace App\Module\Categorization\Domain\ValueObject;

/**
 * Данные операции, по которым подбирается правило категоризации.
 *
 * Заполняется из импортированной банковской операции (назначение платежа и
 * ИНН контрагента) либо вручную в dry-run запросе `POST /categorization-rules/test`.
 */
final readonly class CategorizationContext
{
    public function __construct(
        private ?string $description = null,
        private ?string $counterpartyInn = null,
        private ?int $counterpartyId = null,
        private ?string $transactionType = null,
    ) {
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getCounterpartyInn(): ?string
    {
        return $this->counterpartyInn;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getTransactionType(): ?string
    {
        return $this->transactionType;
    }
}
