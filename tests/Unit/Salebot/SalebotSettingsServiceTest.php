<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Tests\Unit\Salebot;

use App\Module\Salebot\Application\Service\SalebotSettingsService;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Shared\Security\SecretBox;
use Codeception\Test\Unit;

use function array_values;
use function base64_encode;
use function str_repeat;

final class SalebotSettingsServiceTest extends Unit
{
    public function testApiKeyIsEncryptedAndNotReturnedAsPlainValue(): void
    {
        $repository = new InMemorySettingRepository();
        $service = $this->service($repository);

        $this->assertFalse($service->hasApiKey());
        $service->setApiKey('super-secret-key');

        $this->assertTrue($service->hasApiKey());
        $this->assertSame('super-secret-key', $service->getApiKey());
        $raw = $repository->findByKey(SalebotSettingsService::KEY_API_KEY)?->getValue();
        $this->assertNotNull($raw);
        $this->assertStringNotContainsString('super-secret-key', $raw);
    }

    public function testWebhookTokenIsStableUntilRotated(): void
    {
        $service = $this->service(new InMemorySettingRepository());

        $first = $service->ensureWebhookToken();
        $this->assertSame($first, $service->ensureWebhookToken());

        $second = $service->rotateWebhookToken();
        $this->assertNotSame($first, $second);
        $this->assertSame($second, $service->getWebhookToken());
    }

    public function testTemplatesFallBackToDefaults(): void
    {
        $service = $this->service(new InMemorySettingRepository());

        $this->assertStringContainsString('{title}', $service->getDealCreatedTemplate());
        $this->assertStringContainsString('{stage}', $service->getDealStageTemplate());
        $this->assertStringContainsString('{title}', $service->getTaskCreatedTemplate());
    }

    private function service(InMemorySettingRepository $repository): SalebotSettingsService
    {
        $key = base64_encode(str_repeat('a', SODIUM_CRYPTO_SECRETBOX_KEYBYTES));

        return new SalebotSettingsService($repository, new SecretBox($key));
    }
}

final class InMemorySettingRepository implements SettingRepositoryInterface
{
    /** @var array<string, Setting> */
    private array $items = [];

    public function findByKey(string $key): ?Setting
    {
        return $this->items[$key] ?? null;
    }

    public function findAll(): array
    {
        return array_values($this->items);
    }

    public function save(Setting $setting): void
    {
        $this->items[$setting->getKey()] = $setting;
    }

    public function delete(Setting $setting): void
    {
        unset($this->items[$setting->getKey()]);
    }
}
