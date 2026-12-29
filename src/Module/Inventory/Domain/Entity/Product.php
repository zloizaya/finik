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
use App\Module\Inventory\Domain\Enum\ProductTrackingType;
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

    /** Учётная себестоимость в копейках; null — не задана, 0 — явный ноль. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $costPrice = null;

    /** Цена продажи в копейках. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $salePrice = 0;

    /** Ставка НДС в процентах (null — без НДС). */
    #[Column(type: 'integer', nullable: true)]
    private ?int $vatRate = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $article = null;

    #[Column(type: 'string(64)', nullable: true)]
    private ?string $code = null;

    /** @var list<string> */
    #[Column(type: 'json', typecast: 'json')]
    private array $barcodes = [];

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $isWeighted = false;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $isSerialTrackable = false;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $trackingType = null;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $vatEnabled = true;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $folderId = null;

    /** @var list<array{priceTypeId: ?int, value: int}> */
    #[Column(type: 'json', typecast: 'json')]
    private array $salePrices = [];

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $minStock = null;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $writeOffStock = true;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $sku,
        string $name,
        string $unit = 'шт',
        ?int $costPrice = null,
        int $salePrice = 0,
        ?int $vatRate = null,
        ?string $article = null,
        ?string $code = null,
        array $barcodes = [],
        bool $isWeighted = false,
        bool $isSerialTrackable = false,
        ?string $trackingType = null,
        bool $vatEnabled = true,
        ?int $folderId = null,
        array $salePrices = [],
        ?string $description = null,
        ?int $minStock = null,
        bool $writeOffStock = true,
    ) {
        $this->sku = self::assertSku($sku);
        $this->name = self::assertName($name);
        $this->createdAt = new DateTimeImmutable();
        $this->changeUnit($unit);
        $this->changeCostPrice($costPrice);
        $this->changeSalePrice($salePrice);
        $this->changeVatRate($vatRate);
        $this->changeArticle($article);
        $this->changeCode($code);
        $this->changeBarcodes($barcodes);
        $this->changeWeighted($isWeighted);
        $this->changeSerialTrackable($isSerialTrackable);
        $this->changeTrackingType($trackingType);
        $this->changeVatEnabled($vatEnabled);
        $this->changeFolderId($folderId);
        $this->changeSalePrices($salePrices);
        $this->changeDescription($description);
        $this->changeMinStock($minStock);
        $this->changeWriteOffStock($writeOffStock);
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

    /**
     * Числовая себестоимость для обратной совместимости API (0 при null).
     * Для различения «не задана» и явного нуля используйте getCostPriceOrNull()/hasCostPrice().
     */
    public function getCostPrice(): int
    {
        return $this->costPrice ?? 0;
    }

    public function getCostPriceOrNull(): ?int
    {
        return $this->costPrice;
    }

    public function hasCostPrice(): bool
    {
        return $this->costPrice !== null;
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

    public function changeCostPrice(?int $costPrice): void
    {
        $this->costPrice = $costPrice === null ? null : self::assertPrice($costPrice, 'Cost price');
    }

    public function changeSalePrice(int $salePrice): void
    {
        $this->salePrice = self::assertPrice($salePrice, 'Sale price');
    }

    public function changeVatRate(?int $vatRate): void
    {
        $this->vatRate = self::assertVatRate($vatRate);
    }

    public function getArticle(): ?string
    {
        return $this->article;
    }

    public function changeArticle(?string $article): void
    {
        $article = $article !== null ? trim($article) : null;
        $this->article = $article === '' ? null : $article;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function changeCode(?string $code): void
    {
        $code = $code !== null ? trim($code) : null;
        $this->code = $code === '' ? null : $code;
    }

    /** @return list<string> */
    public function getBarcodes(): array
    {
        return $this->barcodes;
    }

    /** @param array<array-key, mixed>|null $barcodes */
    public function changeBarcodes(?array $barcodes): void
    {
        $result = [];
        foreach ($barcodes ?? [] as $barcode) {
            if (!is_string($barcode)) {
                throw new InvalidArgumentException('Barcode must be a string.');
            }
            $barcode = trim($barcode);
            if ($barcode === '') {
                throw new InvalidArgumentException('Barcode must not be empty.');
            }
            if (!in_array($barcode, $result, true)) {
                $result[] = $barcode;
            }
        }
        $this->barcodes = $result;
    }

    public function isWeighted(): bool
    {
        return $this->isWeighted;
    }

    public function changeWeighted(bool $isWeighted): void
    {
        $this->isWeighted = $isWeighted;
    }

    public function isSerialTrackable(): bool
    {
        return $this->isSerialTrackable;
    }

    public function changeSerialTrackable(bool $isSerialTrackable): void
    {
        $this->isSerialTrackable = $isSerialTrackable;
    }

    public function getTrackingType(): ?string
    {
        return $this->trackingType;
    }

    public function changeTrackingType(?string $trackingType): void
    {
        $this->trackingType = ProductTrackingType::fromNullable($trackingType)?->value;
    }

    public function isVatEnabled(): bool
    {
        return $this->vatEnabled;
    }

    public function changeVatEnabled(bool $vatEnabled): void
    {
        $this->vatEnabled = $vatEnabled;
    }

    public function getFolderId(): ?int
    {
        return $this->folderId;
    }

    public function changeFolderId(?int $folderId): void
    {
        if ($folderId !== null && $folderId <= 0) {
            throw new InvalidArgumentException('Folder ID must be positive.');
        }
        $this->folderId = $folderId;
    }

    /** @return list<array{priceTypeId: ?int, value: int}> */
    public function getSalePrices(): array
    {
        return $this->salePrices;
    }

    /** @param array<array-key, mixed>|null $salePrices */
    public function changeSalePrices(?array $salePrices): void
    {
        $result = [];
        foreach ($salePrices ?? [] as $price) {
            if (is_int($price) || is_float($price)) {
                $value = (int) round($price);
                $priceTypeId = null;
            } elseif (is_array($price)) {
                $rawValue = $price['value'] ?? null;
                if (!is_int($rawValue) && !is_numeric($rawValue)) {
                    throw new InvalidArgumentException('Sale price value must be an integer.');
                }
                $value = (int) round((float) $rawValue);
                $rawType = $price['priceTypeId'] ?? null;
                $priceTypeId = null;
                if ($rawType !== null) {
                    if (!is_int($rawType) || $rawType <= 0) {
                        throw new InvalidArgumentException('Sale price type ID must be positive.');
                    }
                    $priceTypeId = $rawType;
                }
            } else {
                throw new InvalidArgumentException('Sale price must be an array.');
            }
            if ($value < 0) {
                throw new InvalidArgumentException('Sale price must not be negative.');
            }
            $result[] = ['priceTypeId' => $priceTypeId, 'value' => $value];
        }
        $this->salePrices = $result;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function changeDescription(?string $description): void
    {
        $description = $description !== null ? trim($description) : null;
        $this->description = $description === '' ? null : $description;
    }

    public function getMinStock(): ?int
    {
        return $this->minStock;
    }

    public function changeMinStock(?int $minStock): void
    {
        if ($minStock !== null && $minStock < 0) {
            throw new InvalidArgumentException('Minimum stock must not be negative.');
        }
        $this->minStock = $minStock;
    }

    public function isWriteOffStock(): bool
    {
        return $this->writeOffStock;
    }

    public function changeWriteOffStock(bool $writeOffStock): void
    {
        $this->writeOffStock = $writeOffStock;
    }

    public function getUom(): string
    {
        return $this->unit;
    }

    public function changeUom(string $uom): void
    {
        $this->changeUnit($uom);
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
