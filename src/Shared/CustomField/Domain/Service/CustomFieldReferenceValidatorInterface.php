<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Service;

use App\Shared\CustomField\Domain\Enum\CustomFieldReferenceTarget;

/**
 * Проверяет существование цели reference-поля в модуле-владельце.
 */
interface CustomFieldReferenceValidatorInterface
{
    public function exists(CustomFieldReferenceTarget $target, int $id): bool;
}
