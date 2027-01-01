<?php

declare(strict_types=1);

namespace App\Module\LegalEntity\Domain\Exception;

final class LegalEntityRequisiteNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Legal entity requisite {$id} not found.");
    }
}
