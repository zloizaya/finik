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

namespace App\Module\CrmAutomation\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

use function trim;

/**
 * Ключ идемпотентности обработки события/ручного запуска.
 *
 * Claim-first: запись создаётся до выполнения, unique-ключ не даёт двум
 * job обработать один и тот же событийный ключ. При ошибке job ключ
 * освобождается, чтобы retry мог повторить обработку.
 */
#[Entity(table: 'crm_automation_idempotency')]
class CrmAutomationIdempotency
{
    #[Column(type: 'string(255)', primary: true)]
    private string $idempotencyKey;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(string $key)
    {
        $key = trim($key);
        if ($key === '') {
            throw new \InvalidArgumentException('Idempotency key must not be empty.');
        }

        $this->idempotencyKey = $key;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getKey(): string
    {
        return $this->idempotencyKey;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
