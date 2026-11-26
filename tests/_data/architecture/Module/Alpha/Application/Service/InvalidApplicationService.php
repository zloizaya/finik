<?php

declare(strict_types=1);

namespace App\Module\Alpha\Application\Service;

use App\Module\Beta\Infrastructure\Repository\BetaRepository;

final class InvalidApplicationService
{
    public function __construct(private readonly BetaRepository $repository)
    {
    }
}
