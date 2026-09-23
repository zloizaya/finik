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

namespace App\Module\Bank\Application\Service;

use App\Module\Bank\Domain\Exception\BankCredentialsCorruptedException;
use App\Module\Bank\Domain\Exception\MissingMasterKeyException;
use RuntimeException;

use function base64_decode;
use function base64_encode;
use function is_string;
use function random_bytes;
use function sodium_crypto_secretbox;
use function sodium_crypto_secretbox_open;
use function strlen;
use function substr;
use function trim;

use const SODIUM_CRYPTO_SECRETBOX_KEYBYTES;
use const SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;

/**
 * Шифрование/расшифровка учётных данных банковских подключений.
 *
 * Используется symmetric sodium secretbox: nonce (24 байта) + шифртекст,
 * упакованные в base64. Мастер-ключ — BANK_CREDENTIALS_MASTER_KEY
 * (base64 32-байтовой последовательности; генерируется `bank:credentials:generate-key`).
 */
final class BankCredentialService
{
    public function __construct(
        private readonly ?string $masterKey = null,
    ) {
    }

    /**
     * @param array<string, string> $values
     */
    public function encrypt(array $values): string
    {
        $key = $this->key();
        $message = json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($message === false) {
            throw new RuntimeException('Failed to encode bank credentials.');
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($message, $nonce, $key);

        return base64_encode($nonce . $ciphertext);
    }

    /**
     * @return array<string, string>
     */
    public function decrypt(string $ciphertext): array
    {
        if ($ciphertext === '') {
            return [];
        }

        $key = $this->key();

        $payload = base64_decode($ciphertext, true);
        if ($payload === false || strlen($payload) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw BankCredentialsCorruptedException::create();
        }

        $nonce = substr($payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box = substr($payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        $decrypted = sodium_crypto_secretbox_open($box, $nonce, $key);
        if ($decrypted === false) {
            throw BankCredentialsCorruptedException::create();
        }

        $decoded = json_decode($decrypted, true);
        if (!is_array($decoded)) {
            throw BankCredentialsCorruptedException::create();
        }

        $result = [];
        foreach ($decoded as $field => $value) {
            if (is_string($field) && is_string($value)) {
                $result[$field] = $value;
            }
        }

        return $result;
    }

    /**
     * Генерирует новый мастер-ключ (base64 32 байт).
     */
    public function generateKey(): string
    {
        return base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    /**
     * @return string Ключ в бинарном виде
     */
    private function key(): string
    {
        $encoded = $this->masterKey;

        if ($encoded === null || trim($encoded) === '') {
            throw MissingMasterKeyException::create();
        }

        $decoded = base64_decode($encoded, true);
        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException(
                'BANK_CREDENTIALS_MASTER_KEY must be base64-encoded ' . SODIUM_CRYPTO_SECRETBOX_KEYBYTES . ' bytes.',
            );
        }

        return $decoded;
    }
}