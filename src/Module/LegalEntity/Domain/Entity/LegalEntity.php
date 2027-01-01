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

namespace App\Module\LegalEntity\Domain\Entity;

use App\Shared\Domain\Tax\TaxRegime;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'legal_entities')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class LegalEntity
{
    /**
     * Режим хранится строкой (`TaxRegime::value`), а не `#[Column(type: 'enum')]`:
     * `enum`-тип Cycle не гидратирует из varchar (см. Invoice::$status).
     */
    #[Column(type: 'string', length: 20, defaultValue: TaxRegime::USN_INCOME->value)]
    private string $taxRegime = TaxRegime::USN_INCOME->value;

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(12)', nullable: true)]
    private ?string $inn = null;

    #[Column(type: 'string(9)', nullable: true)]
    private ?string $kpp = null;

    #[Column(type: 'string(15)', nullable: true)]
    private ?string $ogrn = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $taxRate = null;

    #[Column(type: 'string(20)', nullable: true)]
    private ?string $region = null;

    #[Column(type: 'string(3)', defaultValue: 'RUB')]
    private string $currency = 'RUB';

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    /**
     * Банковские реквизиты плательщика (этап P3): расчётный счёт, БИК и
     * наименование банка юрлица — подставляются в платёжное поручение при
     * передаче платежа в банк (`PaymentOrder`).
     */
    #[Column(type: 'string(34)', nullable: true)]
    private ?string $bankAccount = null;

    #[Column(type: 'string(9)', nullable: true)]
    private ?string $bankBik = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $bankName = null;

    /** Корреспондентский счёт юрлица (для платёжных реквизитов в бланках). */
    #[Column(type: 'string(34)', nullable: true)]
    private ?string $bankCorrespondentAccount = null;

    /** Руководитель юрлица: ФИО, должность и основание полномочий. */
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $directorName = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $directorStatus = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $directorBasis = null;

    /** Логотип и подпись в виде data:image/...;base64 (для HTML-бланков). */
    #[Column(type: 'text', nullable: true)]
    private ?string $logo = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $signature = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $stamp = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $name,
        ?string $inn = null,
        ?string $kpp = null,
        ?string $ogrn = null,
        string $taxRegime = TaxRegime::USN_INCOME->value,
        ?int $taxRate = null,
        ?string $region = null,
        string $currency = 'RUB',
        bool $isActive = true,
        ?string $bankAccount = null,
        ?string $bankBik = null,
        ?string $bankName = null,
        ?string $bankCorrespondentAccount = null,
        ?string $directorName = null,
        ?string $directorStatus = null,
        ?string $directorBasis = null,
        ?string $logo = null,
        ?string $signature = null,
        ?string $stamp = null,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Legal entity name must not be empty.');
        }
        if ($taxRate !== null && ($taxRate < 0 || $taxRate > 100)) {
            throw new InvalidArgumentException('Legal entity taxRate must be between 0 and 100.');
        }

        $this->name = trim($name);
        $this->inn = self::normalize($inn);
        $this->kpp = self::normalize($kpp);
        $this->ogrn = self::normalize($ogrn);
        $this->taxRegime = TaxRegime::from($taxRegime)->value;
        $this->taxRate = $taxRate;
        $this->region = self::normalize($region);
        $this->currency = strtoupper($currency);
        $this->isActive = $isActive;
        $this->bankAccount = self::normalize($bankAccount);
        $this->bankBik = self::normalize($bankBik);
        $this->bankName = self::normalize($bankName);
        $this->bankCorrespondentAccount = self::normalize($bankCorrespondentAccount);
        $this->directorName = self::normalize($directorName);
        $this->directorStatus = self::normalize($directorStatus);
        $this->directorBasis = self::normalize($directorBasis);
        $this->logo = self::normalize($logo);
        $this->signature = self::normalize($signature);
        $this->stamp = self::normalize($stamp);
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function changeName(string $name): void
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Legal entity name must not be empty.');
        }

        $this->name = trim($name);
    }

    public function getInn(): ?string
    {
        return $this->inn;
    }

    public function changeInn(?string $inn): void
    {
        $this->inn = self::normalize($inn);
    }

    public function getKpp(): ?string
    {
        return $this->kpp;
    }

    public function changeKpp(?string $kpp): void
    {
        $this->kpp = self::normalize($kpp);
    }

    public function getOgrn(): ?string
    {
        return $this->ogrn;
    }

    public function changeOgrn(?string $ogrn): void
    {
        $this->ogrn = self::normalize($ogrn);
    }

    public function getTaxRegime(): TaxRegime
    {
        return TaxRegime::from($this->taxRegime);
    }

    public function getTaxRegimeValue(): string
    {
        return $this->taxRegime;
    }

    public function changeTaxRegime(string $taxRegime): void
    {
        $this->taxRegime = TaxRegime::from($taxRegime)->value;
    }

    public function getTaxRate(): ?int
    {
        return $this->taxRate;
    }

    public function changeTaxRate(?int $taxRate): void
    {
        if ($taxRate !== null && ($taxRate < 0 || $taxRate > 100)) {
            throw new InvalidArgumentException('Legal entity taxRate must be between 0 and 100.');
        }

        $this->taxRate = $taxRate;
    }

    public function getRegion(): ?string
    {
        return $this->region;
    }

    public function changeRegion(?string $region): void
    {
        $this->region = self::normalize($region);
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function changeCurrency(string $currency): void
    {
        if (strlen($currency) !== 3) {
            throw new InvalidArgumentException('Currency must be a 3-letter code.');
        }

        $this->currency = strtoupper($currency);
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setActive(bool $isActive): void
    {
        $this->isActive = $isActive;
    }

    public function getBankAccount(): ?string
    {
        return $this->bankAccount;
    }

    public function changeBankAccount(?string $bankAccount): void
    {
        $this->bankAccount = self::normalize($bankAccount);
    }

    public function getBankBik(): ?string
    {
        return $this->bankBik;
    }

    public function changeBankBik(?string $bankBik): void
    {
        $this->bankBik = self::normalize($bankBik);
    }

    public function getBankName(): ?string
    {
        return $this->bankName;
    }

    public function changeBankName(?string $bankName): void
    {
        $this->bankName = self::normalize($bankName);
    }

    public function getBankCorrespondentAccount(): ?string
    {
        return $this->bankCorrespondentAccount;
    }

    public function changeBankCorrespondentAccount(?string $bankCorrespondentAccount): void
    {
        $this->bankCorrespondentAccount = self::normalize($bankCorrespondentAccount);
    }

    public function getDirectorName(): ?string
    {
        return $this->directorName;
    }

    public function changeDirectorName(?string $directorName): void
    {
        $this->directorName = self::normalize($directorName);
    }

    public function getDirectorStatus(): ?string
    {
        return $this->directorStatus;
    }

    public function changeDirectorStatus(?string $directorStatus): void
    {
        $this->directorStatus = self::normalize($directorStatus);
    }

    public function getDirectorBasis(): ?string
    {
        return $this->directorBasis;
    }

    public function changeDirectorBasis(?string $directorBasis): void
    {
        $this->directorBasis = self::normalize($directorBasis);
    }

    public function getLogo(): ?string
    {
        return $this->logo;
    }

    public function changeLogo(?string $logo): void
    {
        $this->logo = self::normalize($logo);
    }

    public function getSignature(): ?string
    {
        return $this->signature;
    }

    public function changeSignature(?string $signature): void
    {
        $this->signature = self::normalize($signature);
    }

    public function getStamp(): ?string
    {
        return $this->stamp;
    }

    public function changeStamp(?string $stamp): void
    {
        $this->stamp = self::normalize($stamp);
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function normalize(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return trim($value);
    }
}
