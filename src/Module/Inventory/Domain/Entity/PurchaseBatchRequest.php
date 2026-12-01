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

namespace App\Module\Inventory\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Связь партии закупки с заявкой — история: из каких заявок она собрана.
 */
#[Entity(table: 'purchase_batch_requests')]
#[Index(['purchase_batch_id'], name: 'purchase_batch_requests_index_batch_id')]
#[Index(['purchase_request_id'], name: 'purchase_batch_requests_index_request_id')]
#[Index(['purchase_batch_id', 'purchase_request_id'], unique: true, name: 'u_purchase_batch_requests_batch_request')]
class PurchaseBatchRequest
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $purchaseBatchId;

    #[Column(type: 'bigInteger')]
    private int $purchaseRequestId;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $includedAt;

    public function __construct(
        int $purchaseBatchId,
        int $purchaseRequestId,
        DateTimeImmutable $includedAt,
    ) {
        if ($purchaseBatchId < 1) {
            throw new InvalidArgumentException('Purchase batch id must be positive.');
        }
        if ($purchaseRequestId < 1) {
            throw new InvalidArgumentException('Purchase request id must be positive.');
        }

        $this->purchaseBatchId = $purchaseBatchId;
        $this->purchaseRequestId = $purchaseRequestId;
        $this->includedAt = $includedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPurchaseBatchId(): int
    {
        return $this->purchaseBatchId;
    }

    public function getPurchaseRequestId(): int
    {
        return $this->purchaseRequestId;
    }

    public function getIncludedAt(): DateTimeImmutable
    {
        return $this->includedAt;
    }
}
