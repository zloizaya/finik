<?php

declare(strict_types=1);

namespace Tests\Unit\Inventory;

use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Entity\StockMovement;
use App\Module\Inventory\Domain\Entity\Warehouse;
use App\Module\Inventory\Domain\Enum\StockMovementType;
use App\Module\Inventory\Domain\Service\StockCalculator;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

final class StockCalculatorTest extends Unit
{
    public function testSumsSignedMovementsAndMoveLegs(): void
    {
        $product = new Product('SKU-CALC', 'Товар');
        $source = new Warehouse('Источник');
        $destination = new Warehouse('Получатель');
        $this->setId($source, 1);
        $this->setId($destination, 2);

        $movements = [
            new StockMovement($product, $source, StockMovementType::SUPPLY, 10, new DateTimeImmutable('2027-01-01'), 100),
            new StockMovement($product, $source, StockMovementType::DEMAND, 3, new DateTimeImmutable('2027-01-02')),
            new StockMovement($product, $source, StockMovementType::MOVE, 4, new DateTimeImmutable('2027-01-03'), null, null, null, 2),
            new StockMovement($product, $source, StockMovementType::INVENTORY, -1, new DateTimeImmutable('2027-01-04')),
        ];

        $calculator = new StockCalculator();

        $this->assertSame(2, $calculator->calculateQuantity($movements, 1));
        $this->assertSame(4, $calculator->calculateQuantity($movements, 2));
    }

    private function setId(object $entity, int $id): void
    {
        (new ReflectionProperty($entity, 'id'))->setValue($entity, $id);
    }
}
