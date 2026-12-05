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

namespace App\Module\Bizon365\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Заказ из Bizon365, привязанный к контрагенту Finik.
 */
#[Entity(table: 'bizon365_orders')]
class Bizon365Order
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 128)]
    private string $externalOrderId;

    #[Column(type: 'bigInteger')]
    private int $amountKopecks = 0;

    #[Column(type: 'string', length: 32)]
    private string $status = '';

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    /** @var array<string, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $rawData = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $syncedAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<string, mixed>|null $rawData
     */
    public function __construct(
        string $externalOrderId,
        int $amountKopecks,
        string $status,
        DateTimeImmutable $createdAt,
        ?array $rawData = null,
    ) {
        $externalOrderId = trim($externalOrderId);
        if ($externalOrderId === '') {
            throw new InvalidArgumentException('Bizon365 order id must not be empty.');
        }

        $this->externalOrderId = $externalOrderId;
        $this->amountKopecks = max(0, $amountKopecks);
        $this->status = trim($status);
        $this->createdAt = $createdAt;
        $this->rawData = $rawData;
        $this->syncedAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExternalOrderId(): string
    {
        return $this->externalOrderId;
    }

    public function getAmountKopecks(): int
    {
        return $this->amountKopecks;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getRawData(): ?array
    {
        return $this->rawData;
    }

    public function getSyncedAt(): DateTimeImmutable
    {
        return $this->syncedAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param array<string, mixed>|null $rawData
     */
    public function refresh(
        int $amountKopecks,
        string $status,
        DateTimeImmutable $createdAt,
        ?array $rawData,
        DateTimeImmutable $syncedAt,
    ): void {
        $this->amountKopecks = max(0, $amountKopecks);
        $this->status = trim($status);
        $this->createdAt = $createdAt;
        $this->rawData = $rawData;
        $this->syncedAt = $syncedAt;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function linkCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
        $this->updatedAt = new DateTimeImmutable();
    }
}
