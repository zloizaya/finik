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

namespace App\Tests\Unit\Bank;

use App\Module\Bank\Application\Service\BankCredentialService;
use App\Module\Bank\Domain\Exception\BankCredentialsCorruptedException;
use App\Module\Bank\Domain\Exception\MissingMasterKeyException;
use Codeception\Test\Unit;
use RuntimeException;

use function base64_decode;
use function base64_encode;
use function random_bytes;
use function strlen;
use function substr;

use const SODIUM_CRYPTO_SECRETBOX_KEYBYTES;

final class BankCredentialServiceTest extends Unit
{
    private const MASTER_KEY = 'kZLc9uXZzvIfFQlgcIdezWDYZgcco1L9a0JDPR+LNqU=';

    private const LEGACY_CIPHERTEXT = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAGteEwaCSbsNZ6y2Rr4ArKU/xWQjgUVn5l0tTgNzAPtP5WG0SHWMe5ZbsQQ6/6RKKR28muNmNL9ryeAoEXCbM/KNr5Xehcx7YULFoCBMJXFOaPdkXLJxQcfmdPhDFEXz8SIu+AzAGjDbPOt3r+Js=';

    private function service(?string $key = self::MASTER_KEY): BankCredentialService
    {
        return new BankCredentialService($key);
    }

    public function testEncryptDecryptRoundtrip(): void
    {
        $service = $this->service();
        $values = ['client_id' => 'abc', 'client_secret' => 'secret-123', 'refresh_token' => 'tok'];

        $ciphertext = $service->encrypt($values);

        $this->assertIsString($ciphertext);
        $this->assertNotSame(serialize($values), (string) $ciphertext);

        $this->assertSame($values, $service->decrypt($ciphertext));
    }

    public function testEncryptProducesDifferentCiphertexts(): void
    {
        $service = $this->service();
        $values = ['k' => 'v'];

        $first = $service->encrypt($values);
        $second = $service->encrypt($values);

        $this->assertNotSame($first, $second);
    }

    public function testDecryptCorruptedPayloadThrows(): void
    {
        $service = $this->service();

        $this->expectException(BankCredentialsCorruptedException::class);
        $service->decrypt('not-a-base64-payload');
    }

    public function testDecryptTamperedPayloadThrows(): void
    {
        $service = $this->service();
        $ciphertext = $service->encrypt(['k' => 'v']);

        // Переворачиваем последний символ шифртекста (base64) — ключ изменится.
        $tampered = substr($ciphertext, 0, -1) . ('A' === substr($ciphertext, -1) ? 'B' : 'A');

        $this->expectException(BankCredentialsCorruptedException::class);
        $service->decrypt($tampered);
    }

    public function testEncryptWithoutMasterKeyThrows(): void
    {
        $this->expectException(MissingMasterKeyException::class);
        $this->service(null)->encrypt(['k' => 'v']);
    }

    public function testMissingMasterKeyMessageReferencesCanonicalEnvVariable(): void
    {
        try {
            $this->service(null)->encrypt(['k' => 'v']);
            $this->fail('Expected MissingMasterKeyException was not thrown.');
        } catch (MissingMasterKeyException $exception) {
            $this->assertStringContainsString('CREDENTIALS_MASTER_KEY', $exception->getMessage());
        }
    }

    public function testDecryptsLegacyCiphertextAfterEnvRename(): void
    {
        $this->assertSame([
            'client_id' => 'legacy-client',
            'client_secret' => 'legacy-secret',
            'refresh_token' => 'legacy-refresh',
        ], $this->service()->decrypt(self::LEGACY_CIPHERTEXT));
    }

    public function testDecryptWithoutMasterKeyThrows(): void
    {
        $this->expectException(MissingMasterKeyException::class);
        $this->service(null)->decrypt('abc');
    }

    public function testInvalidMasterKeyThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->service('tooshort')->encrypt(['k' => 'v']);
    }

    public function testGeneratedKeyIsValidBase64Key(): void
    {
        $service = $this->service();
        $key = $service->generateKey();

        $decoded = base64_decode($key, true);

        $this->assertNotFalse($decoded);
        if (is_string($decoded)) {
            $this->assertSame(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, strlen($decoded));
        }
        $this->assertSame(44, strlen($key));
    }

    public function testEncryptedPayloadContainsNoncePrefix(): void
    {
        $service = $this->service();
        $ciphertext = $service->encrypt(['k' => 'v']);

        $payload = base64_decode($ciphertext, true);

        $this->assertNotFalse($payload);
        if (is_string($payload)) {
            $this->assertGreaterThan(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, strlen($payload));
        }
    }

    public function testCyrillicValuesSurviveRoundtrip(): void
    {
        $service = $this->service();
        $values = ['name' => 'ООО Ромашка', 'note' => 'ñ € 😀'];

        $this->assertSame($values, $service->decrypt($service->encrypt($values)));
    }

    public function testUniqueKeyPerCall(): void
    {
        $service = $this->service();

        $this->assertNotSame($service->generateKey(), $service->generateKey());
    }

    public function testDecryptEmptyStringReturnsEmptyArray(): void
    {
        $this->assertSame([], $this->service()->decrypt(''));
    }
}