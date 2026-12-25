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

namespace App\Tests\Unit\Shared\Security;

use App\Module\Bank\Application\Service\BankCredentialService;
use App\Shared\Security\MissingSecretBoxKeyException;
use App\Shared\Security\SecretBox;
use App\Shared\Security\SecretBoxCorruptedException;
use Codeception\Test\Unit;

use function dirname;
use function getenv;
use function putenv;

final class SecretBoxMasterKeyTest extends Unit
{
    private const NEW_KEY = 'kZLc9uXZzvIfFQlgcIdezWDYZgcco1L9a0JDPR+LNqU=';
    private const DEPRECATED_KEY = 'AQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQE=';
    private const HISTORICAL_KEY = 'AgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgI=';

    private const LEGACY_CIPHERTEXT = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAGteEwaCSbsNZ6y2Rr4ArKU/xWQjgUVn5l0tTgNzAPtP5WG0SHWMe5ZbsQQ6/6RKKR28muNmNL9ryeAoEXCbM/KNr5Xehcx7YULFoCBMJXFOaPdkXLJxQcfmdPhDFEXz8SIu+AzAGjDbPOt3r+Js=';

    /** @var list<string> */
    private const ENV_KEYS = [
        'CREDENTIALS_MASTER_KEY',
        'BANK_CREDENTIALS_MASTER_KEY',
        'APP_MASTER_KEY',
    ];

    /** @var array<string, string|false> */
    private array $originalEnv = [];

    /** @var array<string, mixed> */
    private array $definitions = [];

    protected function _before(): void
    {
        foreach (self::ENV_KEYS as $key) {
            $this->originalEnv[$key] = getenv($key);
            $this->setEnv($key, null);
        }

        $params = [];
        $this->definitions = require dirname(__DIR__, 4) . '/config/common/di/modules.php';
    }

    protected function _after(): void
    {
        foreach ($this->originalEnv as $key => $value) {
            $this->setEnv($key, $value === false ? null : $value);
        }
    }

    public function testNewEnvIsUsedBySecretBoxFactory(): void
    {
        $this->setEnv('CREDENTIALS_MASTER_KEY', self::NEW_KEY);

        $box = $this->secretBoxFromEnvironment();
        $payload = ['token' => 'new-env'];

        $this->assertSame($payload, (new SecretBox(self::NEW_KEY))->decrypt($box->encrypt($payload)));
    }

    public function testDeprecatedBankEnvFallbackWorks(): void
    {
        $this->setEnv('BANK_CREDENTIALS_MASTER_KEY', self::DEPRECATED_KEY);

        $box = $this->secretBoxFromEnvironment();
        $payload = ['token' => 'deprecated-env'];

        $this->assertSame($payload, (new SecretBox(self::DEPRECATED_KEY))->decrypt($box->encrypt($payload)));
    }

    public function testEmptyNewEnvFallsBackToDeprecatedBankEnv(): void
    {
        $this->setEnv('CREDENTIALS_MASTER_KEY', '   ');
        $this->setEnv('BANK_CREDENTIALS_MASTER_KEY', self::DEPRECATED_KEY);

        $box = $this->secretBoxFromEnvironment();
        $payload = ['token' => 'empty-new-env'];

        $this->assertSame($payload, (new SecretBox(self::DEPRECATED_KEY))->decrypt($box->encrypt($payload)));
    }

    public function testNewEnvTakesPrecedenceWhenBothAreSet(): void
    {
        $this->setEnv('CREDENTIALS_MASTER_KEY', self::NEW_KEY);
        $this->setEnv('BANK_CREDENTIALS_MASTER_KEY', self::DEPRECATED_KEY);

        $box = $this->secretBoxFromEnvironment();
        $ciphertext = $box->encrypt(['token' => 'new-wins']);

        $this->assertSame(['token' => 'new-wins'], (new SecretBox(self::NEW_KEY))->decrypt($ciphertext));

        try {
            (new SecretBox(self::DEPRECATED_KEY))->decrypt($ciphertext);
            $this->fail('Ciphertext must not decrypt with the deprecated key.');
        } catch (SecretBoxCorruptedException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testHistoricalAppMasterKeyFallbackStillWorks(): void
    {
        $this->setEnv('APP_MASTER_KEY', self::HISTORICAL_KEY);

        $box = $this->secretBoxFromEnvironment();
        $payload = ['token' => 'historical-env'];

        $this->assertSame($payload, (new SecretBox(self::HISTORICAL_KEY))->decrypt($box->encrypt($payload)));
    }

    public function testExistingEncryptedPayloadDecryptsWithNewEnv(): void
    {
        $this->setEnv('CREDENTIALS_MASTER_KEY', self::NEW_KEY);

        $box = $this->secretBoxFromEnvironment();

        $this->assertSame([
            'client_id' => 'legacy-client',
            'client_secret' => 'legacy-secret',
            'refresh_token' => 'legacy-refresh',
        ], $box->decrypt(self::LEGACY_CIPHERTEXT));
    }

    public function testMissingKeyErrorReferencesCanonicalEnv(): void
    {
        try {
            $this->secretBoxFromEnvironment()->encrypt(['key' => 'value']);
            $this->fail('Expected MissingSecretBoxKeyException was not thrown.');
        } catch (MissingSecretBoxKeyException $exception) {
            $this->assertStringContainsString('CREDENTIALS_MASTER_KEY', $exception->getMessage());
            $this->assertStringNotContainsString('BANK_CREDENTIALS_MASTER_KEY', $exception->getMessage());
        }
    }

    public function testBankCredentialServiceFactoryUsesNewEnvForLegacyPayload(): void
    {
        $this->setEnv('CREDENTIALS_MASTER_KEY', self::NEW_KEY);

        $service = ($this->bankCredentialServiceFactory())();
        $this->assertInstanceOf(BankCredentialService::class, $service);

        $this->assertSame([
            'client_id' => 'legacy-client',
            'client_secret' => 'legacy-secret',
            'refresh_token' => 'legacy-refresh',
        ], $service->decrypt(self::LEGACY_CIPHERTEXT));
    }

    public function testBankCredentialServiceFactorySupportsDeprecatedFallback(): void
    {
        $this->setEnv('BANK_CREDENTIALS_MASTER_KEY', self::DEPRECATED_KEY);

        $service = ($this->bankCredentialServiceFactory())();
        $this->assertInstanceOf(BankCredentialService::class, $service);

        $payload = ['client_id' => 'bank'];
        $this->assertSame($payload, $service->decrypt($service->encrypt($payload)));
    }

    private function secretBoxFromEnvironment(): SecretBox
    {
        $factory = $this->secretBoxFactory();
        $box = $factory();
        $this->assertInstanceOf(SecretBox::class, $box);

        return $box;
    }

    private function secretBoxFactory(): callable
    {
        $factory = $this->definitions[SecretBox::class] ?? null;
        $this->assertIsCallable($factory);

        return $factory;
    }

    private function bankCredentialServiceFactory(): callable
    {
        $factory = $this->definitions[BankCredentialService::class] ?? null;
        $this->assertIsCallable($factory);

        return $factory;
    }

    private function setEnv(string $key, ?string $value): void
    {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key]);

            return;
        }

        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
    }
}
