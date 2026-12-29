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

use App\Module\Counterparty\Domain\Enum\CounterpartyStatus;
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

    /** ОКВЭД (основной вид деятельности). */
    #[Column(type: 'string(20)', nullable: true)]
    private ?string $okved = null;

    #[Column(type: 'string(500)', nullable: true)]
    private ?string $legalAddress = null;

    #[Column(type: 'string(500)', nullable: true)]
    private ?string $actualAddress = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $directorName = null;

    /** Должность руководителя контрагента (для бланков документов). */
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $directorStatus = null;

    /** Основание полномочий руководителя (устав, доверенность и т. п.). */
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $directorBasis = null;

    /** active|liquidating|liquidated|bankrupt — строка + enum. */
    #[Column(type: 'string(16)', defaultValue: 'active')]
    private string $status = 'active';

    /** Дата последнего успешного обогащения из DaData (не Sber). */
    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $dadataSyncedAt = null;

    /** Сырой ответ DaData (JSON) для аудита и повторного разбора. */
    /** @var array<string, mixed>|null */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $dadataPayload = null;

    /** Канонический контрагент, в которого слита эта запись. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $mergedIntoId = null;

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

    /** @var list<string>|null */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $tags = null;

    /** E-mail контрагента (идентификатор для интеграций CRM; уникален). */
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $email = null;

    /** Телефон контрагента (справочно, для сопоставления не используется). */
    #[Column(type: 'string(32)', nullable: true)]
    private ?string $phone = null;

    /** Справочный id юрлица (группа компаний). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    /** Ответственный пользователь. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $responsibleUserId = null;

    /** Доступен для всех пользователей (иначе — только ответственному). */
    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isAvailableForAll = true;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    /**
     * @param array<string, mixed>|null $dadataPayload
     * @param list<string>|null $tags
     */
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
        ?string $okved = null,
        ?string $legalAddress = null,
        ?string $actualAddress = null,
        ?string $directorName = null,
        ?string $directorStatus = null,
        ?string $directorBasis = null,
        string $status = 'active',
        ?DateTimeImmutable $dadataSyncedAt = null,
        ?array $dadataPayload = null,
        ?int $mergedIntoId = null,
        ?int $responsibleUserId = null,
        bool $isAvailableForAll = true,
        ?array $tags = null,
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
        $this->okved = $okved;
        $this->legalAddress = $legalAddress;
        $this->actualAddress = $actualAddress;
        $this->directorName = $directorName;
        $this->directorStatus = $directorStatus;
        $this->directorBasis = $directorBasis;
        $this->status = $status;
        $this->dadataSyncedAt = $dadataSyncedAt;
        $this->dadataPayload = $dadataPayload;
        $this->mergedIntoId = $mergedIntoId;
        $this->responsibleUserId = $responsibleUserId;
        $this->isAvailableForAll = $isAvailableForAll;
        $this->tags = $tags;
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

    /**
     * @return list<string>
     */
    public function getTags(): array
    {
        return $this->tags ?? [];
    }

    /**
     * @param list<string>|null $tags
     */
    public function changeTags(?array $tags): void
    {
        $this->tags = $tags === [] ? null : $tags;
    }

    public function changeExternalId(?string $externalId): void
    {
        $this->externalId = $externalId;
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

    public function getOkved(): ?string
    {
        return $this->okved;
    }

    public function changeOkved(?string $okved): void
    {
        $this->okved = $okved;
    }

    public function getLegalAddress(): ?string
    {
        return $this->legalAddress;
    }

    public function changeLegalAddress(?string $legalAddress): void
    {
        $this->legalAddress = $legalAddress;
    }

    public function getActualAddress(): ?string
    {
        return $this->actualAddress;
    }

    public function changeActualAddress(?string $actualAddress): void
    {
        $this->actualAddress = $actualAddress;
    }

    public function getDirectorName(): ?string
    {
        return $this->directorName;
    }

    public function changeDirectorName(?string $directorName): void
    {
        $this->directorName = $directorName;
    }

    public function getDirectorStatus(): ?string
    {
        return $this->directorStatus;
    }

    public function changeDirectorStatus(?string $directorStatus): void
    {
        $this->directorStatus = $directorStatus;
    }

    public function getDirectorBasis(): ?string
    {
        return $this->directorBasis;
    }

    public function changeDirectorBasis(?string $directorBasis): void
    {
        $this->directorBasis = $directorBasis;
    }

    public function getStatus(): CounterpartyStatus
    {
        return CounterpartyStatus::fromNullable($this->status);
    }

    public function getStatusValue(): string
    {
        return $this->status;
    }

    public function changeStatus(CounterpartyStatus $status): void
    {
        $this->status = $status->value;
    }

    public function getDadataSyncedAt(): ?DateTimeImmutable
    {
        return $this->dadataSyncedAt;
    }

    public function touchDadataSyncedAt(DateTimeImmutable $at): void
    {
        $this->dadataSyncedAt = $at;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getDadataPayload(): ?array
    {
        return $this->dadataPayload;
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    public function changeDadataPayload(?array $payload): void
    {
        $this->dadataPayload = $payload;
    }

    public function getMergedIntoId(): ?int
    {
        return $this->mergedIntoId;
    }

    public function getResponsibleUserId(): ?int
    {
        return $this->responsibleUserId;
    }

    public function changeResponsibleUser(?int $responsibleUserId): void
    {
        $this->responsibleUserId = $responsibleUserId;
    }

    public function isAvailableForAll(): bool
    {
        return $this->isAvailableForAll;
    }

    public function changeAvailableForAll(bool $isAvailableForAll): void
    {
        $this->isAvailableForAll = $isAvailableForAll;
    }

    public function markMergedInto(int $canonicalId): void
    {
        $this->mergedIntoId = $canonicalId;
    }

    public function isMerged(): bool
    {
        return $this->mergedIntoId !== null;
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

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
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