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

namespace App\Tests\Unit\Bot;

use App\Module\Bot\Application\Service\BotSettingsService;
use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Security\SecretBox;
use App\Shared\Security\SecretBoxCorruptedException;
use Codeception\Test\Unit;
use RuntimeException;

use function base64_encode;
use function random_bytes;
use function str_replace;

/**
 * Настройки ботов: признак наличия секрета не должен зависеть от расшифровки.
 *
 * Регрессия: карточка «Мессенджеры» на `#/settings` падала с
 * `Encrypted data is corrupted.` (500), если blob был записан другим
 * мастер-ключом — например, наследие тестового окружения на общей dev-БД.
 * `hasToken()`/`hasWebhookSecret()` проверяют только наличие строки,
 * `getToken()`/`getWebhookSecret()` по-прежнему расшифровывают и падают
 * громко (webhook обязан отличать «не настроен» от «ключ сменился»).
 */
final class BotSettingsServiceTest extends Unit
{
    private const KEY_A = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=';
    private const KEY_B = 'BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB=';

    /** @var array<string, string> */
    private array $storage = [];

    private SecretBox $boxA;

    protected function _before(): void
    {
        $this->storage = [];
        $this->boxA = new SecretBox(self::KEY_A, 'TEST_MASTER_KEY');
    }

    public function testTokenAbsentMeansNotConfigured(): void
    {
        $service = $this->service($this->boxA);

        $this->assertFalse($service->hasToken(BotProvider::TELEGRAM));
        $this->assertNull($service->getToken(BotProvider::TELEGRAM));
    }

    public function testRoundtripTokenIsDetectedAsConfigured(): void
    {
        $service = $this->service($this->boxA);
        $service->setToken(BotProvider::TELEGRAM, '123456:ABC-DEF');

        $this->assertTrue($service->hasToken(BotProvider::TELEGRAM));
        $this->assertSame('123456:ABC-DEF', $service->getToken(BotProvider::TELEGRAM));
    }

    public function testHasTokenSurvivesBlobEncryptedWithAnotherKey(): void
    {
        $service = $this->service($this->boxA, corruptBlobFor: BotProvider::TELEGRAM);

        $this->assertTrue($service->hasToken(BotProvider::TELEGRAM));
    }

    public function testGetTokenStillFailsLoudlyOnBlobEncryptedWithAnotherKey(): void
    {
        $service = $this->service($this->boxA, corruptBlobFor: BotProvider::TELEGRAM);

        $this->expectException(SecretBoxCorruptedException::class);
        $service->getToken(BotProvider::TELEGRAM);
    }

    public function testHasWebhookSecretFollowsSameSemantics(): void
    {
        $service = $this->service($this->boxA, corruptBlobFor: BotProvider::MAX);

        $this->assertTrue($service->hasWebhookSecret(BotProvider::MAX));
        $this->assertFalse($service->hasWebhookSecret(BotProvider::TELEGRAM));
    }

    public function testGibberishValueCountsAsConfiguredButDoesNotDecrypt(): void
    {
        $this->storage['bot.bot_token.telegram'] = 'not-base64-at-all';
        $service = $this->service($this->boxA);

        $this->assertTrue($service->hasToken(BotProvider::TELEGRAM));

        $this->expectException(SecretBoxCorruptedException::class);
        $service->getToken(BotProvider::TELEGRAM);
    }

    public function testEmptyValueIsNotConfigured(): void
    {
        $this->storage['bot.bot_token.telegram'] = '   ';
        $service = $this->service($this->boxA);

        $this->assertFalse($service->hasToken(BotProvider::TELEGRAM));
    }

    public function testProvidersAreIsolated(): void
    {
        $service = $this->service($this->boxA);
        $service->setToken(BotProvider::TELEGRAM, 'tg-token');

        $this->assertTrue($service->hasToken(BotProvider::TELEGRAM));
        $this->assertFalse($service->hasToken(BotProvider::MAX));
    }

    public function testMissingMasterKeyStillFailsOnEncrypt(): void
    {
        // Признак наличия без расшифровки работает и без ключа — карточка
        // открывается даже при полностью сбитой конфигурации.
        $this->storage['bot.bot_token.telegram'] = 'whatever';
        $service = $this->service(new SecretBox(null, 'TEST_MASTER_KEY'));

        $this->assertTrue($service->hasToken(BotProvider::TELEGRAM));

        $this->expectException(RuntimeException::class);
        $service->setToken(BotProvider::TELEGRAM, 'new-token');
    }

    private function service(SecretBox $box, ?BotProvider $corruptBlobFor = null): BotSettingsService
    {
        if ($corruptBlobFor !== null) {
            // Шифруем ДРУГИМ ключом — ровно то, что случается при смене
            // мастер-ключа или наследии тестового окружения.
            $other = new SecretBox(self::KEY_B, 'TEST_MASTER_KEY');
            $this->storage[str_replace('%s', $corruptBlobFor->value, 'bot.bot_token.%s')]
                = $other->encrypt(['v' => 'written-by-another-key']);
            $this->storage[str_replace('%s', $corruptBlobFor->value, 'bot.webhook_secret.%s')]
                = $other->encrypt(['v' => 'written-by-another-key']);
        }

        $settings = new class ($this->storage) implements SettingRepositoryInterface {
            /** @param array<string, string> $storage */
            public function __construct(private array $storage)
            {
            }

            public function findByKey(string $key): ?Setting
            {
                return isset($this->storage[$key]) ? new Setting($key, $this->storage[$key]) : null;
            }

            /** @return list<Setting> */
            public function findAll(?int $departmentId = null): array
            {
                $result = [];
                foreach ($this->storage as $key => $value) {
                    $result[] = new Setting($key, $value);
                }

                return $result;
            }

            public function save(Setting $setting): void
            {
                $this->storage[$setting->getKey()] = $setting->getValue();
            }

            public function delete(Setting $setting): void
            {
                unset($this->storage[$setting->getKey()]);
            }
        };

        return new BotSettingsService(
            $settings,
            $this->createStub(WalletRepositoryInterface::class),
            $box,
        );
    }
}
