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
use DateTimeImmutable;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_file;
use function is_int;
use function json_decode;
use function json_encode;
use function mkdir;
use function unlink;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Подменяет состояние подключения amoCRM только для тестов Imbox.
 * Без конфигурации делегирует реальному сервису.
 */
final readonly class ImboxAmoConnectionStub implements AmoConnectionServiceInterface
{
    public function __construct(
        private AmoConnectionServiceInterface $real,
        private string $filePath = '',
    ) {
    }

    public function getState(): AmoConnectionState
    {
        $accountId = $this->accountId();
        if ($accountId === null) {
            return $this->real->getState();
        }

        return new AmoConnectionState(
            configured: true,
            status: AmoConnectionStatus::Connected,
            accountId: $accountId,
            subdomain: 'imbox-test',
            tokenMask: '***',
            lastCheckedAt: new DateTimeImmutable(),
            lastError: null,
        );
    }

    public function connect(string $subdomain, string $token, ?int $userId = null): AmoConnectionState
    {
        return $this->real->connect($subdomain, $token, $userId);
    }

    public function test(string $subdomain, string $token): AmoAccountInfo
    {
        return $this->real->test($subdomain, $token);
    }

    public function testSaved(): AmoAccountInfo
    {
        return $this->real->testSaved();
    }

    public function disconnect(): void
    {
        $this->real->disconnect();
    }

    public function saveOAuthCredentials(
        string $clientId,
        ?string $clientSecret,
        ?int $userId = null,
    ): AmoConnectionState {
        return $this->real->saveOAuthCredentials($clientId, $clientSecret, $userId);
    }

    public function getOAuthCredentials(): ?AmoOAuthCredentials
    {
        return $this->real->getOAuthCredentials();
    }

    public function getAccessToken(): ?string
    {
        return $this->real->getAccessToken();
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function configure(array $config): void
    {
        $path = self::defaultPath();
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents(
            $path,
            json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    public static function clear(): void
    {
        $path = self::defaultPath();
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function accountId(): ?int
    {
        if (!is_file($this->path())) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($this->path()), true);
        if (!is_array($decoded)) {
            return null;
        }

        return is_int($decoded['accountId'] ?? null) ? $decoded['accountId'] : null;
    }

    private function path(): string
    {
        return $this->filePath !== '' ? $this->filePath : self::defaultPath();
    }

    private static function defaultPath(): string
    {
        return dirname(__DIR__, 2) . '/_output/imbox-connection-stub.json';
    }
}
