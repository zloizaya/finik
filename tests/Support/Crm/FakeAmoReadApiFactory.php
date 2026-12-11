<?php

declare(strict_types=1);

namespace App\Tests\Support\Crm;

use App\Shared\Amo\Domain\Service\AmoReadApiFactoryInterface;
use App\Shared\Amo\Domain\Service\AmoReadApiInterface;

final class FakeAmoReadApiFactory implements AmoReadApiFactoryInterface
{
    public function __construct(private readonly AmoReadApiInterface $api) {}

    public function create(): AmoReadApiInterface
    {
        return $this->api;
    }

    public function createFor(string $subdomain, string $accessToken): AmoReadApiInterface
    {
        return $this->api;
    }
}
