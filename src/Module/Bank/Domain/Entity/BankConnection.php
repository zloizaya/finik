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

namespace App\Module\Bank\Domain\Entity;

use App\Module\Wallet\Domain\Entity\Wallet;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Подключение кошелька к счёту банковского провайдера.
 *
 * Учётные данные хранятся только в зашифрованном виде (sodium secretbox,
 * мастер-ключ — BANK_CREDENTIALS_MASTER_KEY).
 */
#[Entity(table: 'bank_connections')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class BankConnection
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /** Код провайдера (см. BankProviderCode/BankProviderInterface::getCode()). */
    #[Column(type: 'string(32)')]
    private string $providerCode;

    #[BelongsTo(target: Wallet::class, nullable: false, innerKey: 'wallet_id')]
    private Wallet $wallet;

    /** Номер банковского счёта (например, 20 цифр для СберБизнес). */
    #[Column(type: 'string(32)')]
    private string $externalAccountNumber;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $displayName = null;

    #[Column(type: 'boolean')]
    private bool $isActive;

    /** Зашифрованные учётные данные (JSON → sodium secretbox → base64). */
    #[Column(type: 'text', nullable: true)]
    private ?string $credentialsEncrypted = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $providerCode,
        Wallet $wallet,
        string $externalAccountNumber,
        ?string $displayName = null,
        bool $isActive = true,
        ?string $credentialsEncrypted = null,
    ) {
        $this->providerCode = $providerCode;
        $this->wallet = $wallet;
        $this->externalAccountNumber = $externalAccountNumber;
        $this->displayName = $displayName;
        $this->isActive = $isActive;
        $this->credentialsEncrypted = $credentialsEncrypted;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProviderCode(): string
    {
        return $this->providerCode;
    }

    public function getWallet(): Wallet
    {
        return $this->wallet;
    }

    public function getExternalAccountNumber(): string
    {
        return $this->externalAccountNumber;
    }

    public function getDisplayName(): ?string
    {
        return $this->displayName;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getCredentialsEncrypted(): ?string
    {
        return $this->credentialsEncrypted;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setCredentialsEncrypted(?string $credentialsEncrypted): void
    {
        $this->credentialsEncrypted = $credentialsEncrypted;
    }

    public function changeDisplayName(?string $displayName): void
    {
        $this->displayName = $displayName;
    }

    public function changeAccountNumber(string $externalAccountNumber): void
    {
        $this->externalAccountNumber = $externalAccountNumber;
    }

    public function activate(): void
    {
        $this->isActive = true;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }
}