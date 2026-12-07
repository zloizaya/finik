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
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Сопоставление пользователя amoCRM с сотрудником Finik.
 *
 * Строка уникальна по `(account_id, amo_user_id)`. `finik_user_id = null`
 * означает явное «не сопоставлен»: загрузчик сделок не трогает ответственного,
 * а UI показывает пользователя amoCRM без выбранного сотрудника.
 */
#[Entity(table: 'crm_user_mappings')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class CrmUserMapping
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $accountId;

    #[Column(type: 'bigInteger')]
    private int $amoUserId;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $finikUserId = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $amoName = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $amoEmail = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $accountId,
        int $amoUserId,
        ?string $amoName = null,
        ?string $amoEmail = null,
        ?int $finikUserId = null,
    ) {
        $accountId = trim($accountId);
        if ($accountId === '') {
            throw new InvalidArgumentException('amoCRM account id must not be empty.');
        }
        if ($amoUserId < 1) {
            throw new InvalidArgumentException('amoCRM user id must be positive.');
        }
        if ($finikUserId !== null && $finikUserId < 1) {
            throw new InvalidArgumentException('Finik user id must be positive.');
        }

        $this->accountId = $accountId;
        $this->amoUserId = $amoUserId;
        $this->amoName = self::normalizeText($amoName);
        $this->amoEmail = self::normalizeText($amoEmail);
        $this->finikUserId = $finikUserId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccountId(): string
    {
        return $this->accountId;
    }

    public function getAmoUserId(): int
    {
        return $this->amoUserId;
    }

    public function getFinikUserId(): ?int
    {
        return $this->finikUserId;
    }

    public function getAmoName(): ?string
    {
        return $this->amoName;
    }

    public function getAmoEmail(): ?string
    {
        return $this->amoEmail;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Обновляет имя/email из сырого архива amoCRM.
     */
    public function changeAmoIdentity(?string $amoName, ?string $amoEmail): void
    {
        $name = self::normalizeText($amoName);
        $email = self::normalizeText($amoEmail);
        if ($this->amoName === $name && $this->amoEmail === $email) {
            return;
        }

        $this->amoName = $name;
        $this->amoEmail = $email;
        $this->touch();
    }

    /**
     * Назначает сотрудника Finik. `null` очищает сопоставление, сохраняя
     * строку явного «не сопоставлен».
     */
    public function assign(?int $finikUserId): void
    {
        if ($finikUserId !== null && $finikUserId < 1) {
            throw new InvalidArgumentException('Finik user id must be positive.');
        }

        if ($this->finikUserId === $finikUserId) {
            return;
        }

        $this->finikUserId = $finikUserId;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private static function normalizeText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
