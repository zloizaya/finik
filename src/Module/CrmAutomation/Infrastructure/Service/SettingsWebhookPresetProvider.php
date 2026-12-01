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

namespace App\Module\CrmAutomation\Infrastructure\Service;

use App\Module\CrmAutomation\Domain\Service\CrmAutomationWebhookPresetProviderInterface;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;

use function is_array;
use function is_string;
use function json_decode;
use function preg_match;
use function strtoupper;
use function trim;

/**
 * Предустановки webhook из динамических ключей настроек.
 *
 * Ключи не входят в SettingKey (как токены ботов/CRM):
 * `crm.automation.webhook.{preset}.url|method|headers|body_template`.
 */
final readonly class SettingsWebhookPresetProvider implements CrmAutomationWebhookPresetProviderInterface
{
    public function __construct(
        private SettingRepositoryInterface $settings,
    ) {}

    public function resolve(string $preset): ?array
    {
        if (preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $preset) !== 1) {
            return null;
        }

        $prefix = 'crm.automation.webhook.' . $preset . '.';
        $url = $this->value($prefix . 'url');
        if ($url === null || trim($url) === '') {
            return null;
        }

        $headers = [];
        $rawHeaders = $this->value($prefix . 'headers');
        if ($rawHeaders !== null && $rawHeaders !== '') {
            $decoded = json_decode($rawHeaders, true);
            if (is_array($decoded)) {
                foreach ($decoded as $name => $value) {
                    if (is_string($name) && is_scalar($value)) {
                        $headers[$name] = (string) $value;
                    }
                }
            }
        }

        return [
            'url' => $url,
            'method' => strtoupper($this->value($prefix . 'method') ?? 'POST'),
            'headers' => $headers,
            'bodyTemplate' => $this->value($prefix . 'body_template'),
        ];
    }

    private function value(string $key): ?string
    {
        $setting = $this->settings->findByKey($key);

        return $setting?->getValue();
    }
}
