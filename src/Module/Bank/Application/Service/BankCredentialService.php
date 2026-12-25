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
use App\Shared\Security\MissingSecretBoxKeyException;
use App\Shared\Security\SecretBox;
use App\Shared\Security\SecretBoxCorruptedException;

/**
 * Шифрование/расшифровка учётных данных банковских подключений.
 *
 * Криптография вынесена в {@see SecretBox} (Shared) — её же использует модуль
 * Bot для токенов мессенджеров. Здесь только маппинг исключений Bank'а и
 * обратная совместимость по env (`CREDENTIALS_MASTER_KEY`, deprecated fallback
 * `BANK_CREDENTIALS_MASTER_KEY`, исторический fallback `APP_MASTER_KEY`).
 */
final class BankCredentialService
{
    private readonly SecretBox $secretBox;

    public function __construct(?string $masterKey = null)
    {
        $this->secretBox = new SecretBox($masterKey, 'CREDENTIALS_MASTER_KEY');
    }

    /**
     * @param array<string, string> $values
     *
     * @throws MissingMasterKeyException
     */
    public function encrypt(array $values): string
    {
        try {
            return $this->secretBox->encrypt($values);
        } catch (MissingSecretBoxKeyException $e) {
            throw MissingMasterKeyException::create();
        }
    }

    /**
     * @return array<string, string>
     *
     * @throws BankCredentialsCorruptedException
     * @throws MissingMasterKeyException
     */
    public function decrypt(string $ciphertext): array
    {
        try {
            return $this->secretBox->decrypt($ciphertext);
        } catch (SecretBoxCorruptedException) {
            throw BankCredentialsCorruptedException::create();
        } catch (MissingSecretBoxKeyException) {
            throw MissingMasterKeyException::create();
        }
    }

    /**
     * Генерирует новый мастер-ключ (base64 32 байт).
     */
    public function generateKey(): string
    {
        return $this->secretBox->generateKey();
    }

    /**
     * Мастер-ключ не настроен — инфраструктурная ошибка Bank'а (500).
     *
     * @throws MissingMasterKeyException
     */
    public function assertConfigured(): void
    {
        try {
            $this->secretBox->encrypt(['probe' => 'probe']);
        } catch (MissingSecretBoxKeyException) {
            throw MissingMasterKeyException::create();
        }
    }
}