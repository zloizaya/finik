<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Сумма сделки в минорных единицах валюты (целые копейки/центы).
 *
 * Сумма не может быть отрицательной; float в денежных расчётах запрещён.
 */
final readonly class DealAmount
{
    private function __construct(private int $minor)
    {
        if ($minor < 0) {
            throw new InvalidArgumentException('Deal amount must not be negative.');
        }
    }

    public static function fromMinor(int $minor): self
    {
        return new self($minor);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function toMinor(): int
    {
        return $this->minor;
    }

    public function getMinor(): int
    {
        return $this->minor;
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function equals(self $other): bool
    {
        return $this->minor === $other->minor;
    }

    /** @return array{amount: int} */
    public function toArray(): array
    {
        return ['amount' => $this->minor];
    }
}
