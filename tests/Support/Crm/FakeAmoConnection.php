<?php

declare(strict_types=1);

namespace App\Tests\Support\Crm;

use App\Module\Crm\Domain\Enum\AmoConnectionStatus;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Crm\Domain\ValueObject\AmoAccountInfo;
use App\Module\Crm\Domain\ValueObject\AmoConnectionState;
use App\Module\Crm\Domain\ValueObject\AmoOAuthCredentials;
use RuntimeException;

final class FakeAmoConnection implements AmoConnectionServiceInterface
{
    public function __construct(private readonly ?int $accountId = 42)
    {
    }

    public function getState(): AmoConnectionState
    {
        return new AmoConnectionState(
            $this->accountId !== null,
            AmoConnectionStatus::Connected,
            $this->accountId,
            'test',
            'tok***',
            null,
            null,
        );
    }

    public function connect(string $subdomain, string $token, ?int $userId = null): AmoConnectionState
    {
        throw new RuntimeException('not used');
    }

    public function test(string $subdomain, string $token): AmoAccountInfo
    {
        throw new RuntimeException('not used');
    }

    public function testSaved(): AmoAccountInfo
    {
        throw new RuntimeException('not used');
    }

    public function disconnect(): void {}

    public function saveOAuthCredentials(
        string $clientId,
        ?string $clientSecret,
        ?int $userId = null,
    ): AmoConnectionState {
        throw new RuntimeException('not used');
    }

    public function getOAuthCredentials(): ?AmoOAuthCredentials
    {
        return null;
    }

    public function getAccessToken(): ?string
    {
        return 'long-lived-token';
    }
}
