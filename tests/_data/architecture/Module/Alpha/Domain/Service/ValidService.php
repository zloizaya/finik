<?php

declare(strict_types=1);

namespace App\Module\Alpha\Domain\Service;

use App\Module\Alpha\Domain\Entity\Alpha;
use App\Shared\Module\ModuleRegistryInterface;

final class ValidService
{
    public function __construct(
        private readonly Alpha $alpha,
        private readonly ModuleRegistryInterface $registry,
    ) {
    }
}
