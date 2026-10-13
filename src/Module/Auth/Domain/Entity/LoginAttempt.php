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
use DateTimeImmutable;

/**
 * Попытка входа для rate limiting (`login_attempts`).
 *
 * E-mail хранится хешем (sha256 hex) — в таблице нет PII, ключ пары
 * «email+ip» используется только для счётчика неудач.
 */
#[Entity(table: 'login_attempts')]
class LoginAttempt
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $emailHash;

    #[Column(type: 'string(45)')]
    private string $ip;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $attemptedAt;

    #[Column(type: 'boolean')]
    private bool $success;

    public function __construct(
        string $emailHash,
        string $ip,
        DateTimeImmutable $attemptedAt,
        bool $success,
    ) {
        $this->emailHash = $emailHash;
        $this->ip = $ip;
        $this->attemptedAt = $attemptedAt;
        $this->success = $success;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmailHash(): string
    {
        return $this->emailHash;
    }

    public function getIp(): string
    {
        return $this->ip;
    }

    public function getAttemptedAt(): DateTimeImmutable
    {
        return $this->attemptedAt;
    }

    public function isSuccess(): bool
    {
        return $this->success;
    }
}
