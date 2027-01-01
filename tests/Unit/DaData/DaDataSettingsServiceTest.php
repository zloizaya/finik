<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Tests\Unit\DaData;

use App\Module\DaData\Application\Service\DaDataSettingsService;
use App\Module\DaData\Domain\Exception\DaDataApiException;
use App\Module\DaData\Domain\Exception\DaDataNotConfiguredException;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Shared\Security\SecretBox;
use Codeception\Test\Unit;

final class DaDataSettingsServiceTest extends Unit
{
    public function testDefaults(): void
    {
        $service = $this->service();

        $this->assertFalse($service->isEnabled());
        $this->assertFalse($service->isConfigured());
        $this->assertSame(DaDataSettingsService::DEFAULT_SUGGESTIONS_URL, $service->getSuggestionsUrl());
        $this->assertSame(DaDataSettingsService::DEFAULT_CLEANER_URL, $service->getCleanerUrl());
    }

    public function testApiKeyAloneIsConfigured(): void
    {
        $service = $this->service();
        $service->setApiKey('api-key');

        $this->assertTrue($service->isConfigured());
        $this->assertTrue($service->hasApiKey());
        $this->assertFalse($service->hasSecret());
        $this->expectException(DaDataNotConfiguredException::class);
        $service->getSecret();
    }

    public function testClearingApiKeyResetsConfigurationEvenWithSecret(): void
    {
        $service = $this->service();
        $service->setApiKey('api-key');
        $service->setSecret('secret-value');
        $service->setApiKey(null);

        $this->assertFalse($service->isConfigured());
        $this->assertFalse($service->hasApiKey());
        $this->assertTrue($service->hasSecret());
    }

    public function testSecretsAreEncryptedAndDecrypted(): void
    {
        $service = $this->service();
        $service->setApiKey('api-key');
        $service->setSecret('secret-value');

        $this->assertTrue($service->isConfigured());
        $this->assertSame('api-key', $service->getApiKey());
        $this->assertSame('secret-value', $service->getSecret());
    }

    public function testClearingSecretsResetsConfiguration(): void
    {
        $service = $this->service();
        $service->setApiKey('api-key');
        $service->setSecret('secret-value');
        $service->setApiKey(null);
        $service->setSecret('   ');

        $this->assertFalse($service->isConfigured());
        $this->expectException(DaDataNotConfiguredException::class);
        $service->getApiKey();
    }

    public function testCorruptedSecretIsReportedAsNotConfigured(): void
    {
        $service = $this->service(['dadata.api_key' => 'not-a-ciphertext']);

        $this->assertTrue($service->hasApiKey());
        $this->expectException(DaDataNotConfiguredException::class);
        $service->getApiKey();
    }

    public function testEnabledFlagAndUrls(): void
    {
        $service = $this->service();
        $service->setEnabled(true);
        $service->setSuggestionsUrl(DaDataSettingsService::DEFAULT_SUGGESTIONS_URL . '/');
        $service->setCleanerUrl(DaDataSettingsService::DEFAULT_CLEANER_URL);

        $this->assertTrue($service->isEnabled());
        $this->assertSame(DaDataSettingsService::DEFAULT_SUGGESTIONS_URL, $service->getSuggestionsUrl());
        $this->assertSame(DaDataSettingsService::DEFAULT_CLEANER_URL, $service->getCleanerUrl());
    }

    public function testUnsafeUrlIsRejected(): void
    {
        $this->expectException(DaDataApiException::class);
        $this->service()->setSuggestionsUrl('http://127.0.0.1/suggestions');
    }

    /** @param array<string, string> $storage */
    private function service(array $storage = []): DaDataSettingsService
    {
        $box = new SecretBox((new SecretBox())->generateKey());
        $repository = new class ($storage) implements SettingRepositoryInterface {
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

        return new DaDataSettingsService($repository, $box);
    }
}
