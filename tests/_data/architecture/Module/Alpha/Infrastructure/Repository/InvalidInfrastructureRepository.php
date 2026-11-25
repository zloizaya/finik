<?php

declare(strict_types=1);

namespace App\Module\Alpha\Infrastructure\Repository;

use App\Module\Beta\Infrastructure\Repository\BetaRepository;

final class InvalidInfrastructureRepository
{
    public function __construct(private readonly BetaRepository $repository)
    {
    }
}
