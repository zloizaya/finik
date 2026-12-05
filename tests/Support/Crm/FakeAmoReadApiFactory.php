<?php

declare(strict_types=1);

namespace App\Tests\Support\Crm;

use App\Module\Crm\Domain\Service\AmoReadApiFactoryInterface;
use App\Module\Crm\Domain\Service\AmoReadApiInterface;

final class FakeAmoReadApiFactory implements AmoReadApiFactoryInterface
{
    public function __construct(private readonly AmoReadApiInterface $api) {}

    public function create(): AmoReadApiInterface
    {
        return $this->api;
    }
}
