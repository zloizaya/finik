<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Tests\Support\Helper;

use App\Module\Crm\Domain\Enum\AmoConnectionStatus;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Crm\Domain\ValueObject\AmoAccountInfo;
use App\Module\Crm\Domain\ValueObject\AmoConnectionState;
use App\Module\Crm\Domain\ValueObject\AmoOAuthCredentials;

/**
 * Тестовая реализация подключения amoCRM с настраиваемыми OAuth-кредами.
 *
 * Вынесена из *Test.php: Codeception считает метод `test()` тестом и пытается
 * инстанцировать класс как PHPUnit TestCase.
 */
final class FakeAmoConnectionServiceForOAuth implements AmoConnectionServiceInterface
{
    public ?AmoOAuthCredentials $oauthCredentials = null;

    public function getState(): AmoConnectionState
    {
        return new AmoConnectionState(
            configured: true,
            status: AmoConnectionStatus::Connected,
            accountId: 42,
            subdomain: 'company',
            tokenMask: '***',
            lastCheckedAt: null,
            lastError: null,
            oauthClientId: $this->oauthCredentials?->clientId,
            oauthClientSecretConfigured: $this->oauthCredentials !== null,
        );
    }

    public function connect(string $subdomain, string $token, ?int $userId = null): AmoConnectionState
    {
        return $this->getState();
    }

    public function test(string $subdomain, string $token): AmoAccountInfo
    {
        return new AmoAccountInfo(42, 'Test account', 'company');
    }

    public function testSaved(): AmoAccountInfo
    {
        return new AmoAccountInfo(42, 'Test account', 'company');
    }

    public function disconnect(): void
    {
        $this->oauthCredentials = null;
    }

    public function saveOAuthCredentials(
        string $clientId,
        ?string $clientSecret,
        ?int $userId = null,
    ): AmoConnectionState {
        $this->oauthCredentials = new AmoOAuthCredentials($clientId, (string) $clientSecret);

        return $this->getState();
    }

    public function getOAuthCredentials(): ?AmoOAuthCredentials
    {
        return $this->oauthCredentials;
    }

    public function getAccessToken(): ?string
    {
        return null;
    }
}
