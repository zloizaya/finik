<?php

declare(strict_types=1);

namespace App\Module\Alpha\Domain\Service;

use App\Module\Beta\Domain\Entity\Beta;

final class InvalidDomainService
{
    public function __construct(private readonly Beta $beta)
    {
    }
}
