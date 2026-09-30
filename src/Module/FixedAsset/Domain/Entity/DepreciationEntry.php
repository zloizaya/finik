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

namespace App\Module\FixedAsset\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Одна начисленная порция амортизации за календарный месяц.
 */
#[Entity(table: 'asset_depreciation_entries')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class DepreciationEntry
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[RefersTo(target: FixedAsset::class, nullable: false, innerKey: 'asset_id', fkAction: 'CASCADE')]
    private FixedAsset $asset;

    /** Первый день месяца начисления. */
    #[Column(type: 'date')]
    private DateTimeImmutable $periodStart;

    /** Последний день месяца начисления. */
    #[Column(type: 'date')]
    private DateTimeImmutable $periodEnd;

    /** Сумма амортизации в копейках (всегда положительная). */
    #[Column(type: 'bigInteger')]
    private int $amount;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        FixedAsset $asset,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        int $amount,
    ) {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Depreciation amount must be positive.');
        }
        if ($periodStart > $periodEnd) {
            throw new InvalidArgumentException('Depreciation period start must not be after period end.');
        }

        $this->asset = $asset;
        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->amount = $amount;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAsset(): FixedAsset
    {
        return $this->asset;
    }

    public function getPeriodStart(): DateTimeImmutable
    {
        return $this->periodStart;
    }

    public function getPeriodEnd(): DateTimeImmutable
    {
        return $this->periodEnd;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
