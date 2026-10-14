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

use App\Module\Counterparty\Domain\Service\CounterpartyDto;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'counterparties')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Counterparty
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /**
     * Внешний идентификатор (из SberAPI) либо композитный ключ вида
     * "composite:{inn}:{accountNumber}". Для карточки, созданной вручную — null.
     */
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $externalId = null;

    #[Column(type: 'string(500)', nullable: true)]
    private ?string $name = null;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $inn = null;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $kpp = null;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $ogrn = null;

    /** Расчётный счёт контрагента. */
    #[Column(type: 'string(50)', nullable: true)]
    private ?string $accountNumber = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $bankName = null;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $bik = null;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $correspondentAccount = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $rawPayload = null;

    /** Дата последней синхронизации/обновления реквизитов из Sber. */
    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $syncedAt = null;

    /** Покупатель: от него мы получаем деньги (дебиторка). */
    #[Column(type: 'boolean', defaultValue: false)]
    private bool $isCustomer = false;

    /** Поставщик: ему мы платим (кредиторка). */
    #[Column(type: 'boolean', defaultValue: false)]
    private bool $isSupplier = false;

    /** Кредитный лимит в копейках (отсрочка/предел задолженности). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $creditLimit = null;

    /** Стандартный срок оплаты в днях. */
    #[Column(type: 'integer', nullable: true)]
    private ?int $paymentTermDays = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /** E-mail контрагента (идентификатор для интеграций CRM; уникален). */
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $email = null;

    /** Телефон контрагента (справочно, для сопоставления не используется). */
    #[Column(type: 'string(32)', nullable: true)]
    private ?string $phone = null;

    /** Справочный id юрлица (группа компаний). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        ?string $externalId = null,
        ?string $name = null,
        ?string $inn = null,
        ?string $kpp = null,
        ?string $ogrn = null,
        ?string $accountNumber = null,
        ?string $bankName = null,
        ?string $bik = null,
        ?string $correspondentAccount = null,
        ?string $rawPayload = null,
        ?DateTimeImmutable $syncedAt = null,
        bool $isCustomer = false,
        bool $isSupplier = false,
        ?int $creditLimit = null,
        ?int $paymentTermDays = null,
        ?string $notes = null,
        ?int $legalEntityId = null,
        ?string $email = null,
        ?string $phone = null,
    ) {
        $this->externalId = $externalId;
        $this->name = $name;
        $this->inn = $inn;
        $this->kpp = $kpp;
        $this->ogrn = $ogrn;
        $this->accountNumber = $accountNumber;
        $this->bankName = $bankName;
        $this->bik = $bik;
        $this->correspondentAccount = $correspondentAccount;
        $this->rawPayload = $rawPayload;
        $this->syncedAt = $syncedAt;
        $this->isCustomer = $isCustomer;
        $this->isSupplier = $isSupplier;
        $this->creditLimit = $creditLimit;
        $this->paymentTermDays = $paymentTermDays;
        $this->notes = $notes;
        $this->legalEntityId = $legalEntityId;
        $this->email = $email;
        $this->phone = $phone;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getInn(): ?string
    {
        return $this->inn;
    }

    public function getKpp(): ?string
    {
        return $this->kpp;
    }

    public function getOgrn(): ?string
    {
        return $this->ogrn;
    }

    public function getAccountNumber(): ?string
    {
        return $this->accountNumber;
    }

    public function getBankName(): ?string
    {
        return $this->bankName;
    }

    public function getBik(): ?string
    {
        return $this->bik;
    }

    public function getCorrespondentAccount(): ?string
    {
        return $this->correspondentAccount;
    }

    public function getRawPayload(): ?string
    {
        return $this->rawPayload;
    }

    public function getSyncedAt(): ?DateTimeImmutable
    {
        return $this->syncedAt;
    }

    public function isCustomer(): bool
    {
        return $this->isCustomer;
    }

    public function isSupplier(): bool
    {
        return $this->isSupplier;
    }

    public function getCreditLimit(): ?int
    {
        return $this->creditLimit;
    }

    public function getPaymentTermDays(): ?int
    {
        return $this->paymentTermDays;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function changeRoles(bool $isCustomer, bool $isSupplier): void
    {
        $this->isCustomer = $isCustomer;
        $this->isSupplier = $isSupplier;
    }

    public function changeCreditLimit(?int $creditLimit): void
    {
        $this->creditLimit = $creditLimit;
    }

    public function changePaymentTermDays(?int $paymentTermDays): void
    {
        $this->paymentTermDays = $paymentTermDays;
    }

    public function changeNotes(?string $notes): void
    {
        $this->notes = $notes;
    }

    public function changeEmail(?string $email): void
    {
        $this->email = $email;
    }

    public function changePhone(?string $phone): void
    {
        $this->phone = $phone;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
    }

    public function changeName(?string $name): void
    {
        $this->name = $name;
    }

    public function changeInn(?string $inn): void
    {
        $this->inn = $inn;
    }

    public function changeKpp(?string $kpp): void
    {
        $this->kpp = $kpp;
    }

    public function changeOgrn(?string $ogrn): void
    {
        $this->ogrn = $ogrn;
    }

    public function changeAccountNumber(?string $accountNumber): void
    {
        $this->accountNumber = $accountNumber;
    }

    public function changeBankName(?string $bankName): void
    {
        $this->bankName = $bankName;
    }

    public function changeBik(?string $bik): void
    {
        $this->bik = $bik;
    }

    public function changeCorrespondentAccount(?string $correspondentAccount): void
    {
        $this->correspondentAccount = $correspondentAccount;
    }

    /**
     * Применяет реквизиты из DTO. Возвращает true, если данные изменились
     * (для точного подсчёта updated при идемпотентной синхронизации).
     */
    public function updateFromDto(CounterpartyDto $dto, DateTimeImmutable $syncedAt): bool
    {
        $changed = $this->externalId !== $dto->getExternalId()
            || $this->name !== $dto->getName()
            || $this->inn !== $dto->getInn()
            || $this->kpp !== $dto->getKpp()
            || $this->ogrn !== $dto->getOgrn()
            || $this->accountNumber !== $dto->getAccountNumber()
            || $this->bankName !== $dto->getBankName()
            || $this->bik !== $dto->getBik()
            || $this->correspondentAccount !== $dto->getCorrespondentAccount()
            || $this->rawPayload !== $dto->getRawPayload();

        $this->externalId = $dto->getExternalId();
        $this->name = $dto->getName();
        $this->inn = $dto->getInn();
        $this->kpp = $dto->getKpp();
        $this->ogrn = $dto->getOgrn();
        $this->accountNumber = $dto->getAccountNumber();
        $this->bankName = $dto->getBankName();
        $this->bik = $dto->getBik();
        $this->correspondentAccount = $dto->getCorrespondentAccount();
        $this->rawPayload = $dto->getRawPayload();
        $this->syncedAt = $syncedAt;

        return $changed;
    }

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function markDeleted(): void
    {
        $this->deletedAt = new DateTimeImmutable();
    }

    public function restore(): void
    {
        $this->deletedAt = null;
    }
}