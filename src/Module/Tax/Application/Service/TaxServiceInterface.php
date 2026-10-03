<?php

declare(strict_types=1);

namespace App\Module\Tax\Application\Service;

interface TaxServiceInterface
{
    public function calculate(string $from, string $to): array;
}
