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

namespace App\Module\Counterparty\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

#[Entity(table: 'counterparty_merge_log')]
class CounterpartyMergeLog
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $canonicalId;

    #[Column(type: 'bigInteger')]
    private int $mergedId;

    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $mergedPayload = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $mergedBy = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        int $canonicalId,
        int $mergedId,
        ?array $mergedPayload = null,
        ?int $mergedBy = null,
    ) {
        $this->canonicalId = $canonicalId;
        $this->mergedId = $mergedId;
        $this->mergedPayload = $mergedPayload;
        $this->mergedBy = $mergedBy;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCanonicalId(): int
    {
        return $this->canonicalId;
    }

    public function getMergedId(): int
    {
        return $this->mergedId;
    }

    public function getMergedPayload(): ?array
    {
        return $this->mergedPayload;
    }

    public function getMergedBy(): ?int
    {
        return $this->mergedBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
