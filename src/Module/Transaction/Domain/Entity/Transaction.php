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

namespace App\Module\Transaction\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use App\Module\Transaction\Domain\ValueObject\TransactionAnalytics;
use DateTimeImmutable;

#[Entity(table: 'transactions')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Transaction
{
    public const TYPE_INCOME = 'income';
    public const TYPE_EXPENSE = 'expense';
    public const TYPE_TRANSFER = 'transfer';

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(16)')]
    private string $type;

    /** Сумма в копейках. */
    #[Column(type: 'bigInteger')]
    private int $amount;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $date;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $description = null;

    /**
     * Сумма в минорных единицах валюты второй стороны перевода
     * (мультивалютный перевод; `null` — перевод в одной валюте).
     */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $toAmount = null;

    /** Валюта второй стороны перевода (ISO 4217). */
    #[Column(type: 'string(3)', nullable: true)]
    private ?string $toCurrency = null;

    /**
     * Применённый курс перевода: минорные единицы валюты получателя
     * на 1 major-единицу валюты отправителя.
     */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $rate = null;

    /** Ставка НДС в процентах, применима к расходам/доходам. */
    #[Column(type: 'integer', nullable: true)]
    private ?int $vatRate = null;

    /** НДС включён в сумму операции (true) или начислен сверх (false). */
    #[Column(type: 'boolean', defaultValue: true)]
    private bool $vatIncluded = true;

    /** Сумма НДС в копейках, вычисляется сервисом при заданной ставке. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $vatAmount = null;

    #[Column(type: 'bigInteger')]
    private int $walletId;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $categoryId = null;

    /** Связывает две записи перевода между кошельками (двойная запись). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $transferGroupId = null;

    /** Справочный id контрагента (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    /** Справочный id контакта для операций с физическими лицами. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contactId = null;

    /** Справочный id проекта (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;

    /**
     * Справочный id юрлица (группа компаний).
     * Наследуется от кошелька при создании (операция «через кошелёк»).
     */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    /** Подразделение (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $departmentId = null;

    /** Товар/номенклатура (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $productId = null;

    /** Сотрудник (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $employeeId = null;

    /** Источник операции: user, bank или system. */
    #[Column(type: 'string(16)', nullable: true)]
    private ?string $sourceType = null;

    /** Пользователь, создавший операцию (для sourceType = user). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $createdByUserId = null;

    /** Банковское подключение, из которого загружена операция (для sourceType = bank). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $bankConnectionId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        string $type,
        int $amount,
        DateTimeImmutable $date,
        int $walletId,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?int $counterpartyId = null,
        ?int $projectId = null,
        ?int $toAmount = null,
        ?string $toCurrency = null,
        ?int $rate = null,
        ?int $legalEntityId = null,
        ?string $sourceType = null,
        ?int $createdByUserId = null,
        ?int $bankConnectionId = null,
        ?int $contactId = null,
    ) {
        $this->type = $type;
        $this->amount = $amount;
        $this->date = $date;
        $this->walletId = $walletId;
        $this->categoryId = $categoryId;
        $this->description = $description;
        $this->vatRate = $vatRate;
        $this->counterpartyId = $counterpartyId;
        $this->projectId = $projectId;
        $this->toAmount = $toAmount;
        $this->toCurrency = $toCurrency;
        $this->rate = $rate;
        $this->legalEntityId = $legalEntityId;
        $this->sourceType = $sourceType;
        $this->createdByUserId = $createdByUserId;
        $this->bankConnectionId = $bankConnectionId;
        $this->contactId = $contactId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getToAmount(): ?int
    {
        return $this->toAmount;
    }

    public function getToCurrency(): ?string
    {
        return $this->toCurrency;
    }

    public function getRate(): ?int
    {
        return $this->rate;
    }

    public function getDate(): DateTimeImmutable
    {
        return $this->date;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getVatRate(): ?int
    {
        return $this->vatRate;
    }

    public function isVatIncluded(): bool
    {
        return $this->vatIncluded;
    }

    public function getVatAmount(): ?int
    {
        return $this->vatAmount;
    }

    /** Сумма операции без НДС (при включённом НДС — за вычетом vatAmount). */
    public function getNetAmount(): int
    {
        if ($this->vatAmount === null) {
            return $this->amount;
        }

        return $this->vatIncluded ? $this->amount - $this->vatAmount : $this->amount;
    }

    /** Сумма операции с НДС (при невключённом НДС — с добавлением vatAmount). */
    public function getGrossAmount(): int
    {
        if ($this->vatAmount === null) {
            return $this->amount;
        }

        return $this->vatIncluded ? $this->amount : $this->amount + $this->vatAmount;
    }

    public function getWalletId(): int
    {
        return $this->walletId;
    }

    public function getProductId(): ?int
    {
        return $this->productId;
    }

    public function getEmployeeId(): ?int
    {
        return $this->employeeId;
    }

    /** Присваивает аналитику; null очищает обе ссылки. */
    public function assignAnalytics(?TransactionAnalytics $analytics): void
    {
        $this->productId = $analytics?->productId;
        $this->employeeId = $analytics?->employeeId;
    }

    public function getCategoryId(): ?int
    {
        return $this->categoryId;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function changeCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
    }

    public function getContactId(): ?int
    {
        return $this->contactId;
    }

    public function changeContact(?int $contactId): void
    {
        $this->contactId = $contactId;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function changeProject(?int $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
    }

    public function changeCategory(?int $categoryId): void
    {
        $this->categoryId = $categoryId;
    }

    public function setAmount(int $amount): void
    {
        $this->amount = $amount;
    }

    public function setDate(DateTimeImmutable $date): void
    {
        $this->date = $date;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function setVatRate(?int $vatRate): void
    {
        $this->vatRate = $vatRate;
    }

    public function setVat(bool $included, ?int $vatAmount): void
    {
        $this->vatIncluded = $included;
        $this->vatAmount = $vatAmount;
    }

    public function getTransferGroupId(): ?int
    {
        return $this->transferGroupId;
    }

    public function setTransferGroupId(int $transferGroupId): void
    {
        $this->transferGroupId = $transferGroupId;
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
    public function getDepartmentId(): ?int
    {
        return $this->departmentId;
    }

    public function getSourceType(): ?string
    {
        return $this->sourceType;
    }

    public function getCreatedByUserId(): ?int
    {
        return $this->createdByUserId;
    }

    public function getBankConnectionId(): ?int
    {
        return $this->bankConnectionId;
    }

    public function changeDepartment(?int $departmentId): void
    {
        $this->departmentId = $departmentId;
    }

}