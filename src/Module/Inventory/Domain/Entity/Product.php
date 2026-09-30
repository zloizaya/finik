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

namespace App\Module\Inventory\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'products')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Product
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /** Артикул — уникален глобально. */
    #[Column(type: 'string(64)')]
    private string $sku;

    #[Column(type: 'string(255)')]
    private string $name;

    /** Единица измерения: шт, кг, м, л, упак. */
    #[Column(type: 'string(16)', defaultValue: 'шт')]
    private string $unit = 'шт';

    /** Себестоимость в копейках (цена закупки за единицу). */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $costPrice = 0;

    /** Цена продажи в копейках. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $salePrice = 0;

    /** Ставка НДС в процентах (null — без НДС). */
    #[Column(type: 'integer', nullable: true)]
    private ?int $vatRate = null;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $sku,
        string $name,
        string $unit = 'шт',
        int $costPrice = 0,
        int $salePrice = 0,
        ?int $vatRate = null,
    ) {
        $this->sku = self::assertSku($sku);
        $this->name = self::assertName($name);
        $this->createdAt = new DateTimeImmutable();
        $this->changeUnit($unit);
        $this->changeCostPrice($costPrice);
        $this->changeSalePrice($salePrice);
        $this->changeVatRate($vatRate);
    }

    public static function assertSku(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException('SKU must not be empty.');
        }

        return $value;
    }

    public static function assertName(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException('Product name must not be empty.');
        }

        return $value;
    }

    public static function assertUnit(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException('Unit must not be empty.');
        }

        return $value;
    }

    public static function assertPrice(int $value, string $field): int
    {
        if ($value < 0) {
            throw new InvalidArgumentException($field . ' must not be negative.');
        }

        return $value;
    }

    public static function assertVatRate(?int $vatRate): ?int
    {
        if ($vatRate === null) {
            return null;
        }

        if ($vatRate < 0 || $vatRate > 100) {
            throw new InvalidArgumentException('VAT rate must be between 0 and 100.');
        }

        return $vatRate;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getUnit(): string
    {
        return $this->unit;
    }

    public function getCostPrice(): int
    {
        return $this->costPrice;
    }

    public function getSalePrice(): int
    {
        return $this->salePrice;
    }

    public function getVatRate(): ?int
    {
        return $this->vatRate;
    }

    public function isActive(): bool
    {
        return $this->isActive;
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
     * Меняет только переданные поля: null означает «не трогать».
     *
     * Nullable-поля (ставка НДС) и цены меняются отдельными методами —
     * здесь их быть не должно, иначе «vatRate: null» в PATCH невозможно
     * отличить от отсутствующего поля.
     */
    public function changeProfile(
        ?string $sku = null,
        ?string $name = null,
        ?string $unit = null,
    ): void {
        if ($sku !== null) {
            $this->sku = self::assertSku($sku);
        }

        if ($name !== null) {
            $this->name = self::assertName($name);
        }

        if ($unit !== null) {
            $this->changeUnit($unit);
        }
    }

    public function changeUnit(string $unit): void
    {
        $this->unit = self::assertUnit($unit);
    }

    public function changeCostPrice(int $costPrice): void
    {
        $this->costPrice = self::assertPrice($costPrice, 'Cost price');
    }

    public function changeSalePrice(int $salePrice): void
    {
        $this->salePrice = self::assertPrice($salePrice, 'Sale price');
    }

    public function changeVatRate(?int $vatRate): void
    {
        $this->vatRate = self::assertVatRate($vatRate);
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
