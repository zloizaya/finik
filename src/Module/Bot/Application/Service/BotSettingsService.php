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

namespace App\Module\Bot\Application\Service;

use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Bot\Domain\Exception\BotInvalidSettingException;
use App\Module\Bot\Domain\Service\BotSettingsServiceInterface;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Security\SecretBox;

use function array_values;
use function base64_encode;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function random_bytes;
use function trim;

use const JSON_THROW_ON_ERROR;

/**
 * Настройки ботов мессенджеров поверх таблицы `settings`.
 *
 * В отличие от `SettingsServiceInterface`, ключи динамические (зависят от
 * провайдера), а секреты (токен бота, секрет webhook'а) шифруются
 * {@see SecretBox} и никогда не отдаются в API — только признак наличия.
 *
 * Как и в модуле Settings, в БД хранятся только оверрайды: отсутствие строки
 * означает «дефолт» (бот выключен, направление expense, кошелёк — первый активный).
 */
final readonly class BotSettingsService implements BotSettingsServiceInterface
{
    public const KEY_ENABLED = 'bot.provider.enabled.%s';
    public const KEY_TOKEN = 'bot.bot_token.%s';
    public const KEY_WEBHOOK_SECRET = 'bot.webhook_secret.%s';
    public const KEY_DEFAULT_WALLET = 'bot.default_wallet_id';
    public const KEY_DEFAULT_DIRECTION = 'bot.default_direction';
    public const KEY_ALLOWED_CHATS = 'bot.allowed_chat_ids';

    public const DIRECTION_EXPENSE = 'expense';
    public const DIRECTION_INCOME = 'income';

    public function __construct(
        private SettingRepositoryInterface $settingRepository,
        private WalletRepositoryInterface $walletRepository,
        private SecretBox $secretBox,
    ) {
    }

    public function isEnabled(BotProvider $provider): bool
    {
        return $this->rawGet(sprintf(self::KEY_ENABLED, $provider->value)) === '1';
    }

    public function setEnabled(BotProvider $provider, bool $enabled): void
    {
        $this->put(sprintf(self::KEY_ENABLED, $provider->value), $enabled ? '1' : '0');
    }

    public function getToken(BotProvider $provider): ?string
    {
        return $this->readSecret(sprintf(self::KEY_TOKEN, $provider->value));
    }

    public function hasToken(BotProvider $provider): bool
    {
        return $this->hasRawSecret(sprintf(self::KEY_TOKEN, $provider->value));
    }

    public function setToken(BotProvider $provider, ?string $token): void
    {
        $this->writeSecret(sprintf(self::KEY_TOKEN, $provider->value), $token);
    }

    public function getWebhookSecret(BotProvider $provider): ?string
    {
        return $this->readSecret(sprintf(self::KEY_WEBHOOK_SECRET, $provider->value));
    }

    public function hasWebhookSecret(BotProvider $provider): bool
    {
        return $this->hasRawSecret(sprintf(self::KEY_WEBHOOK_SECRET, $provider->value));
    }

    public function generateWebhookSecret(BotProvider $provider): string
    {
        // 32 байта — как рекомендует Telegram для secret_token (1..256 символов).
        $secret = base64_encode(random_bytes(24));
        $this->setWebhookSecret($provider, $secret);

        return $secret;
    }

    public function setWebhookSecret(BotProvider $provider, ?string $secret): void
    {
        $this->writeSecret(sprintf(self::KEY_WEBHOOK_SECRET, $provider->value), $secret);
    }

    public function getDefaultWalletId(): ?int
    {
        $value = $this->rawGet(self::KEY_DEFAULT_WALLET);

        return $value === null || trim($value) === '' ? null : (int) $value;
    }

    public function setDefaultWalletId(?int $walletId): void
    {
        if ($walletId !== null && $this->walletRepository->findById($walletId) === null) {
            throw BotInvalidSettingException::forWalletId($walletId);
        }

        $this->put(self::KEY_DEFAULT_WALLET, $walletId === null ? null : (string) $walletId);
    }

    public function getDefaultDirection(): string
    {
        $value = $this->rawGet(self::KEY_DEFAULT_DIRECTION);

        return $value === self::DIRECTION_INCOME ? self::DIRECTION_INCOME : self::DIRECTION_EXPENSE;
    }

    public function setDefaultDirection(string $direction): void
    {
        if ($direction !== self::DIRECTION_EXPENSE && $direction !== self::DIRECTION_INCOME) {
            throw BotInvalidSettingException::forDirection($direction);
        }

        $this->put(self::KEY_DEFAULT_DIRECTION, $direction);
    }

    public function getAllowedChatIds(): array
    {
        $raw = $this->rawGet(self::KEY_ALLOWED_CHATS);
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $result = [];
        foreach ($decoded as $chatId) {
            if (is_string($chatId) && trim($chatId) !== '') {
                $result[] = trim($chatId);
            }
        }

        return array_values(array_unique($result));
    }

    public function setAllowedChatIds(array $chatIds): void
    {
        $clean = [];
        foreach ($chatIds as $chatId) {
            $value = trim($chatId);
            if ($value !== '' && !in_array($value, $clean, true)) {
                $clean[] = $value;
            }
        }

        $this->put(
            self::KEY_ALLOWED_CHATS,
            $clean === [] ? null : json_encode($clean, JSON_THROW_ON_ERROR),
        );
    }

    public function isChatAllowed(string $chatId): bool
    {
        $allowed = $this->getAllowedChatIds();

        return $allowed === [] || in_array(trim($chatId), $allowed, true);
    }

    /**
     * Есть ли непустое значение по ключу — БЕЗ расшифровки.
     *
     * Отдельно от {@see self::readSecret()}: признак наличия не должен падать,
     * даже если blob записан другим мастер-ключом (смена ключа, наследие
     * тестового окружения на общей БД).
     */
    private function hasRawSecret(string $key): bool
    {
        $raw = $this->rawGet($key);

        return $raw !== null && trim($raw) !== '';
    }

    private function readSecret(string $key): ?string
    {
        $raw = $this->rawGet($key);
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $values = $this->secretBox->decrypt($raw);

        $value = $values['v'] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function writeSecret(string $key, ?string $value): void
    {
        if ($value === null || trim($value) === '') {
            $this->put($key, null);

            return;
        }

        $this->put($key, $this->secretBox->encrypt(['v' => trim($value)]));
    }

    private function rawGet(string $key): ?string
    {
        $setting = $this->settingRepository->findByKey($key);

        return $setting?->getValue();
    }

    private function put(string $key, ?string $value): void
    {
        $setting = $this->settingRepository->findByKey($key);

        if ($value === null) {
            if ($setting !== null) {
                $this->settingRepository->delete($setting);
            }

            return;
        }

        if ($setting === null) {
            $this->settingRepository->save(new Setting($key, $value));

            return;
        }

        $setting->changeValue($value);
        $this->settingRepository->save($setting);
    }
}