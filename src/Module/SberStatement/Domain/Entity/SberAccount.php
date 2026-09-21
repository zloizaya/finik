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

namespace App\Module\SberStatement\Domain\Entity;

use App\Module\Wallet\Domain\Entity\Wallet;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'sber_accounts')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class SberAccount
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[BelongsTo(target: Wallet::class, nullable: false, innerKey: 'wallet_id')]
    private Wallet $wallet;

    /** Номер счёта в Sber (20 цифр). */
    #[Column(type: 'string(20)')]
    private string $accountNumber;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $bankName = null;

    #[Column(type: 'boolean')]
    private bool $isActive;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        Wallet $wallet,
        string $accountNumber,
        ?string $bankName = null,
        bool $isActive = true,
    ) {
        $this->wallet = $wallet;
        $this->accountNumber = $accountNumber;
        $this->bankName = $bankName;
        $this->isActive = $isActive;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWallet(): Wallet
    {
        return $this->wallet;
    }

    public function getAccountNumber(): string
    {
        return $this->accountNumber;
    }

    public function getBankName(): ?string
    {
        return $this->bankName;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function changeBankName(?string $bankName): void
    {
        $this->bankName = $bankName;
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