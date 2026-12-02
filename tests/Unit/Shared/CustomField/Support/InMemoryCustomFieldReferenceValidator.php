<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\CustomField\Support;

use App\Shared\CustomField\Domain\Enum\CustomFieldReferenceTarget;
use App\Shared\CustomField\Domain\Service\CustomFieldReferenceValidatorInterface;

final class InMemoryCustomFieldReferenceValidator implements CustomFieldReferenceValidatorInterface
{
    /** @var array<string, array<int, true>> */
    private array $ids = [];

    public function add(CustomFieldReferenceTarget $target, int $id): void
    {
        $this->ids[$target->value][$id] = true;
    }

    public function exists(CustomFieldReferenceTarget $target, int $id): bool
    {
        return isset($this->ids[$target->value][$id]);
    }
}
