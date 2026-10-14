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

namespace App\Module\Bot\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Одноразовый код привязки аккаунта (`/link 123456`).
 *
 * Живёт 10 минут: сотрудник открыл Finik, попросил код, отправил его боту.
 * Код выдаётся из UI (`POST /bot/link-code`) и сгорает после первого
 * использования или по истечении TTL.
 */
#[Entity(table: 'bot_link_codes')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class BotLinkCode
{
    /** TTL кода привязки. */
    public const TTL_MINUTES = 10;

    #[Column(type: 'primary')]
    private ?int $id = null;

    /** Код из 6 цифр: «0»-лидирующие сохраняются, приводится к строке. */
    #[Column(type: 'string', length: 6)]
    private string $code;

    #[Column(type: 'integer')]
    private int $userId;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $expiresAt;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(string $code, int $userId, DateTimeImmutable $expiresAt)
    {
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            throw new InvalidArgumentException('Link code must be exactly 6 digits.');
        }
        if ($userId <= 0) {
            throw new InvalidArgumentException('User id must be positive.');
        }

        $this->code = $code;
        $this->userId = $userId;
        $this->expiresAt = $expiresAt;
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Генерация нового кода со сроком действия TTL.
     *
     * Диапазон 100000–999999: шесть цифр без ведущих нулей, иначе сотрудник
     * отправляет код с опечаткой (пропущенный ноль).
     */
    public static function generate(int $userId, DateTimeImmutable $now): self
    {
        $code = (string) random_int(100000, 999999);

        return new self($code, $userId, $now->modify('+' . self::TTL_MINUTES . ' minutes'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }

    public function isValidAt(DateTimeImmutable $now): bool
    {
        return !$this->isExpired($now);
    }

    /** Секунд до истечения кода (для ответа API); 0 — код уже просрочен. */
    public function secondsUntilExpiry(DateTimeImmutable $now): int
    {
        return max(0, $this->expiresAt->getTimestamp() - $now->getTimestamp());
    }
}