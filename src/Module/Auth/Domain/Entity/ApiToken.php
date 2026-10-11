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

namespace App\Module\Auth\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'api_tokens')]
class ApiToken
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /**
     * sha256-хеш токена (hex, 64 символа). Сам токен в БД не хранится —
     * утечка базы не даёт рабочих сессий.
     */
    #[Column(type: 'string(64)', unique: true)]
    private string $tokenHash;

    #[Column(type: 'integer')]
    private int $userId;

    #[Column(type: 'datetime', nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    public function __construct(string $tokenHash, int $userId, ?\DateTimeImmutable $expiresAt = null)
    {
        $this->tokenHash = $tokenHash;
        $this->userId = $userId;
        $this->expiresAt = $expiresAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function isExpired(?\DateTimeImmutable $now = null): bool
    {
        if ($this->expiresAt === null) {
            return false;
        }
        $now = $now ?? new \DateTimeImmutable();
        return $this->expiresAt < $now;
    }
}