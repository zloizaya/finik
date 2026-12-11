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

namespace App\Module\Crm\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Архив покупателя amoCRM. Покупатель не всегда соответствует контрагенту
 * Finik, поэтому исходные данные храним отдельно и не теряем.
 */
#[Entity(table: 'crm_customers')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class AmoCustomer
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $accountId;

    #[Column(type: 'string', length: 64)]
    private string $amoCustomerId;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $name = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $counterpartyId = null;

    /** @var array<string, mixed> */
    #[Column(type: 'json', typecast: 'json')]
    private array $rawPayload;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<string, mixed> $rawPayload
     */
    public function __construct(
        string $accountId,
        string $amoCustomerId,
        array $rawPayload,
        ?string $name = null,
        ?int $counterpartyId = null,
    ) {
        $this->accountId = $accountId;
        $this->amoCustomerId = $amoCustomerId;
        $this->rawPayload = $rawPayload;
        $this->name = $name;
        $this->counterpartyId = $counterpartyId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @param array<string, mixed> $rawPayload
     */
    public function refresh(array $rawPayload, ?string $name, ?int $counterpartyId): void
    {
        $this->rawPayload = $rawPayload;
        $this->name = $name;
        $this->counterpartyId = $counterpartyId;
    }
}
