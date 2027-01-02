<?php

declare(strict_types=1);

namespace App\Module\Counterparty\Domain\Exception;

final class CounterpartyRequisiteNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Counterparty requisite {$id} not found.");
    }
}
