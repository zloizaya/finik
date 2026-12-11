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
 * Связь сделки amoCRM с товаром каталога. В Finik пока нет строк сделки,
 * поэтому связь хранится как архив и выгружается в CSV.
 */
#[Entity(table: 'crm_amocrm_entity_products')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class AmoEntityProduct
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $accountId;

    #[Column(type: 'string', length: 32)]
    private string $amoEntityType;

    #[Column(type: 'string', length: 64)]
    private string $amoEntityId;

    #[Column(type: 'string', length: 64)]
    private string $amoProductId;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $name = null;

    #[Column(type: 'string', length: 32, nullable: true)]
    private ?string $quantity = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $price = null;

    #[Column(type: 'string', length: 3, nullable: true)]
    private ?string $currency = null;

    /** @var array<array-key, mixed> */
    #[Column(type: 'json', typecast: 'json')]
    private array $rawPayload;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<array-key, mixed> $rawPayload
     */
    public function __construct(
        string $accountId,
        string $amoEntityType,
        string $amoEntityId,
        string $amoProductId,
        array $rawPayload,
        ?string $name = null,
        ?string $quantity = null,
        ?int $price = null,
        ?string $currency = null,
    ) {
        $this->accountId = $accountId;
        $this->amoEntityType = $amoEntityType;
        $this->amoEntityId = $amoEntityId;
        $this->amoProductId = $amoProductId;
        $this->rawPayload = $rawPayload;
        $this->name = $name;
        $this->quantity = $quantity;
        $this->price = $price;
        $this->currency = $currency;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getAmoEntityType(): string
    {
        return $this->amoEntityType;
    }

    public function getAmoEntityId(): string
    {
        return $this->amoEntityId;
    }

    public function getAmoProductId(): string
    {
        return $this->amoProductId;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getQuantity(): ?string
    {
        return $this->quantity;
    }

    public function getPrice(): ?int
    {
        return $this->price;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    /**
     * @param array<array-key, mixed> $rawPayload
     */
    public function refresh(array $rawPayload, ?string $name, ?string $quantity, ?int $price, ?string $currency): void
    {
        $this->rawPayload = $rawPayload;
        $this->name = $name;
        $this->quantity = $quantity;
        $this->price = $price;
        $this->currency = $currency;
    }
}
