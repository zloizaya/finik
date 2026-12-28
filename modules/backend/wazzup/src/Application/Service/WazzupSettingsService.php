<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Application\Service;

use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Shared\Security\SecretBox;
use DateTimeImmutable;
use Throwable;

use function base64_encode;
use function getenv;
use function random_bytes;
use function rtrim;
use function strtr;
use function trim;

final readonly class WazzupSettingsService implements WazzupSettingsServiceInterface
{
    public const KEY_API_KEY = 'wazzup.api_key';
    public const KEY_WEBHOOK_SECRET = 'wazzup.webhook_secret';
    public const KEY_WEBHOOK_URI = 'wazzup.webhook_uri';
    public const KEY_WEBHOOK_REGISTERED_AT = 'wazzup.webhook_registered_at';
    public const KEY_WEBHOOK_ERROR = 'wazzup.webhook_error';
    public const KEY_LAST_SYNC_AT = 'wazzup.last_sync_at';

    public function __construct(
        private SettingRepositoryInterface $settingRepository,
        private SecretBox $secretBox,
    ) {
    }

    public function hasApiKey(): bool
    {
        return $this->getApiKey() !== null;
    }

    public function getApiKey(): ?string
    {
        $raw = $this->rawGet(self::KEY_API_KEY);
        if ($raw !== null && trim($raw) !== '') {
            try {
                $value = $this->secretBox->decrypt($raw)['v'] ?? null;
                if ($value !== null && trim($value) !== '') {
                    return trim($value);
                }
            } catch (Throwable) {
                return null;
            }
        }

        $env = getenv('WAZZUP_API_KEY');
        return is_string($env) && trim($env) !== '' ? trim($env) : null;
    }

    public function setApiKey(?string $apiKey): void
    {
        $apiKey = $apiKey === null ? null : trim($apiKey);
        if ($apiKey === null || $apiKey === '') {
            $this->put(self::KEY_API_KEY, null);
            $this->clearWebhookRegistration();
            return;
        }

        $this->put(self::KEY_API_KEY, $this->secretBox->encrypt(['v' => $apiKey]));
    }

    public function getWebhookSecret(): ?string
    {
        $raw = $this->rawGet(self::KEY_WEBHOOK_SECRET);
        if ($raw !== null && trim($raw) !== '') {
            try {
                $secret = $this->secretBox->decrypt($raw)['v'] ?? null;
                if ($secret !== null && trim($secret) !== '') {
                    return trim($secret);
                }
            } catch (Throwable) {
                return null;
            }
        }

        $env = getenv('WAZZUP_WEBHOOK_SECRET');
        return is_string($env) && trim($env) !== '' ? trim($env) : null;
    }

    public function ensureWebhookSecret(): string
    {
        $existing = $this->getWebhookSecret();
        if ($existing !== null) {
            return $existing;
        }

        $secret = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $this->put(self::KEY_WEBHOOK_SECRET, $this->secretBox->encrypt(['v' => $secret]));

        return $secret;
    }

    public function isWebhookRegistered(): bool
    {
        return $this->rawGet(self::KEY_WEBHOOK_REGISTERED_AT) !== null;
    }

    public function getWebhookUri(): ?string
    {
        $value = $this->rawGet(self::KEY_WEBHOOK_URI);
        return $value === null || trim($value) === '' ? null : $value;
    }

    public function getWebhookRegisteredAt(): ?DateTimeImmutable
    {
        return $this->date(self::KEY_WEBHOOK_REGISTERED_AT);
    }

    public function markWebhookRegistered(string $uri, DateTimeImmutable $at): void
    {
        $this->put(self::KEY_WEBHOOK_URI, trim($uri));
        $this->put(self::KEY_WEBHOOK_REGISTERED_AT, $at->format(DATE_ATOM));
        $this->put(self::KEY_WEBHOOK_ERROR, null);
    }

    public function clearWebhookRegistration(): void
    {
        $this->put(self::KEY_WEBHOOK_URI, null);
        $this->put(self::KEY_WEBHOOK_REGISTERED_AT, null);
        $this->put(self::KEY_WEBHOOK_ERROR, null);
    }

    public function getWebhookError(): ?string
    {
        $value = $this->rawGet(self::KEY_WEBHOOK_ERROR);
        return $value === null || trim($value) === '' ? null : $value;
    }

    public function setWebhookError(?string $error): void
    {
        $error = $error === null ? null : trim($error);
        $this->put(self::KEY_WEBHOOK_ERROR, $error === '' ? null : $error);
    }

    public function getLastSyncAt(): ?DateTimeImmutable
    {
        return $this->date(self::KEY_LAST_SYNC_AT);
    }

    public function markSyncedAt(DateTimeImmutable $at): void
    {
        $this->put(self::KEY_LAST_SYNC_AT, $at->format(DATE_ATOM));
    }

    private function date(string $key): ?DateTimeImmutable
    {
        $value = $this->rawGet($key);
        if ($value === null || trim($value) === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat(DATE_ATOM, $value);

        return $date === false ? null : $date;
    }

    private function rawGet(string $key): ?string
    {
        return $this->settingRepository->findByKey($key)?->getValue();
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
