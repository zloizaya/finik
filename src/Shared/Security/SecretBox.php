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

namespace App\Shared\Security;

use RuntimeException;

use function base64_decode;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function random_bytes;
use function sodium_crypto_secretbox;
use function sodium_crypto_secretbox_open;
use function strlen;
use function substr;
use function trim;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const SODIUM_CRYPTO_SECRETBOX_KEYBYTES;
use const SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;

/**
 * Шифрование секретов при хранении (sodium secretbox, XChaCha20-Poly1305).
 *
 * Общая реализация для всех модулей, которым нужно хранить секреты в БД
 * (учётные данные банков, токены ботов): модули не зависят друг от друга,
 * а криптография живёт в Shared.
 *
 * Формат: `base64(nonce(24 B) + ciphertext)`, plaintext — JSON-объект.
 * Мастер-ключ — base64 ровно 32 байта из переменной окружения
 * (`CREDENTIALS_MASTER_KEY`; deprecated fallback — `BANK_CREDENTIALS_MASTER_KEY`,
 * исторический fallback — `APP_MASTER_KEY`).
 * Случайный nonce означает, что два шифра одинаковых данных различаются.
 */
final class SecretBox
{
    /**
     * @param string|null $masterKey base64 32 байт; null/пусто — ошибка конфигурации при первом использовании
     * @param string $keyName имя переменной окружения (в тексте ошибки)
     */
    public function __construct(
        private readonly ?string $masterKey = null,
        private readonly string $keyName = 'CREDENTIALS_MASTER_KEY',
    ) {
    }

    /**
     * @param array<string, string> $values
     *
     * @throws MissingSecretBoxKeyException
     */
    public function encrypt(array $values): string
    {
        $message = json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($message === false) {
            throw new RuntimeException('Failed to encode secrets.');
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($message, $nonce, $this->key());

        return base64_encode($nonce . $ciphertext);
    }

    /**
     * @return array<string, string>
     *
     * @throws MissingSecretBoxKeyException
     * @throws SecretBoxCorruptedException
     */
    public function decrypt(string $ciphertext): array
    {
        if (trim($ciphertext) === '') {
            return [];
        }

        // Ключ проверяется до разбора payload: без настроенного ключа любые
        // данные «повреждены», но правильная диагностика — «не задан ключ».
        $key = $this->key();

        $payload = base64_decode($ciphertext, true);
        if ($payload === false || strlen($payload) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw SecretBoxCorruptedException::create();
        }

        $nonce = substr($payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box = substr($payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        $decrypted = sodium_crypto_secretbox_open($box, $nonce, $key);
        if ($decrypted === false) {
            throw SecretBoxCorruptedException::create();
        }

        $decoded = json_decode($decrypted, true);
        if (!is_array($decoded)) {
            throw SecretBoxCorruptedException::create();
        }

        $result = [];
        foreach ($decoded as $field => $value) {
            if (is_string($field) && is_string($value)) {
                $result[$field] = $value;
            }
        }

        return $result;
    }

    /** Генерация мастер-ключа (base64 32 байт). */
    public function generateKey(): string
    {
        return base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    /**
     * @return string ключ в бинарном виде
     */
    private function key(): string
    {
        $encoded = $this->masterKey;

        if ($encoded === null || trim($encoded) === '') {
            throw MissingSecretBoxKeyException::forKeyName($this->keyName);
        }

        $decoded = base64_decode($encoded, true);
        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException(
                $this->keyName . ' must be base64-encoded ' . SODIUM_CRYPTO_SECRETBOX_KEYBYTES . ' bytes.',
            );
        }

        return $decoded;
    }
}