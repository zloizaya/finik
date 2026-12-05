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

namespace App\Module\Deal\Domain\Entity;

use App\Module\Deal\Domain\Enum\DealItemSource;
use App\Shared\Domain\Money\Vat;
use App\Shared\Domain\Quantity\Quantity;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Строка сделки. `amount` и `vatAmount` — копейки; НДС включён в amount.
 */
#[Entity(table: 'deal_items')]
class DealItem
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $dealId;

    #[Column(type: 'integer', nullable: true)]
    private ?int $productId = null;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(16)', defaultValue: 'шт')]
    private string $unit = 'шт';

    #[Column(type: 'decimal(15,4)')]
    private string|float|int $quantity;

    #[Column(type: 'bigInteger')]
    private int $price;

    #[Column(type: 'bigInteger')]
    private int $amount;

    #[Column(type: 'integer', nullable: true)]
    private ?int $vatRate = null;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $vatAmount = 0;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $sortOrder = 0;

    #[Column(type: 'string(16)', defaultValue: 'manual')]
    private string $source = 'manual';

    #[Column(type: 'string(64)', nullable: true)]
    private ?string $externalId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $dealId,
        string $name,
        string $quantity,
        int $price,
        ?int $productId = null,
        string $unit = 'шт',
        ?int $vatRate = null,
        int $sortOrder = 0,
        DealItemSource $source = DealItemSource::Manual,
        ?string $externalId = null,
    ) {
        if ($dealId < 1) {
            throw new InvalidArgumentException('Deal item deal id must be positive.');
        }

        $this->dealId = $dealId;
        $this->productId = $productId;
        $this->name = self::assertName($name);
        $this->unit = self::assertUnit($unit);
        $this->price = self::assertPrice($price);
        $this->vatRate = self::assertVatRate($vatRate);
        $this->sortOrder = max(0, $sortOrder);
        $this->source = $source->value;
        $this->externalId = self::nullableString($externalId);
        $this->createdAt = new DateTimeImmutable();

        $this->applyQuantity($quantity);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDealId(): int
    {
        return $this->dealId;
    }

    public function getProductId(): ?int
    {
        return $this->productId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getUnit(): string
    {
        return $this->unit;
    }

    public function getQuantity(): string
    {
        return Quantity::fromString((string) $this->quantity)->toString();
    }

    public function getPrice(): int
    {
        return $this->price;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getVatRate(): ?int
    {
        return $this->vatRate;
    }

    public function getVatAmount(): int
    {
        return $this->vatAmount;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function getSourceValue(): string
    {
        return $this->source;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeName(string $name): void
    {
        $this->name = self::assertName($name);
        $this->touch();
    }

    public function changeUnit(string $unit): void
    {
        $this->unit = self::assertUnit($unit);
        $this->touch();
    }

    public function changeQuantity(string $quantity): void
    {
        $this->applyQuantity($quantity);
        $this->touch();
    }

    public function changePrice(int $price): void
    {
        $this->price = self::assertPrice($price);
        $this->recalculate();
        $this->touch();
    }

    public function changeVatRate(?int $vatRate): void
    {
        $this->vatRate = self::assertVatRate($vatRate);
        $this->recalculate();
        $this->touch();
    }

    public function changeProductId(?int $productId): void
    {
        $this->productId = $productId;
        $this->touch();
    }

    public function changeSortOrder(int $sortOrder): void
    {
        $this->sortOrder = max(0, $sortOrder);
        $this->touch();
    }

    private function applyQuantity(string $quantity): void
    {
        $value = Quantity::fromString($quantity);
        $this->quantity = $value->toString();
        $this->amount = $value->multiplyKopecks($this->price);
        $this->vatAmount = Vat::included($this->amount, $this->vatRate);
    }

    private function recalculate(): void
    {
        $value = Quantity::fromString((string) $this->quantity);
        $this->amount = $value->multiplyKopecks($this->price);
        $this->vatAmount = Vat::included($this->amount, $this->vatRate);
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private static function assertName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new InvalidArgumentException('Deal item name must be 1..255 characters.');
        }

        return $name;
    }

    private static function assertUnit(string $unit): string
    {
        $unit = trim($unit);
        if ($unit === '' || mb_strlen($unit) > 16) {
            throw new InvalidArgumentException('Deal item unit must be 1..16 characters.');
        }

        return $unit;
    }

    private static function assertPrice(int $price): int
    {
        if ($price < 0) {
            throw new InvalidArgumentException('Deal item price must not be negative.');
        }

        return $price;
    }

    private static function assertVatRate(?int $vatRate): ?int
    {
        if ($vatRate !== null && ($vatRate < 0 || $vatRate > 100)) {
            throw new InvalidArgumentException('Deal item VAT rate must be between 0 and 100.');
        }

        return $vatRate;
    }

    private static function nullableString(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
