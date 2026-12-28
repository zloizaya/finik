<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Application\Service;

use DateTimeImmutable;

interface WazzupSettingsServiceInterface
{
    public function hasApiKey(): bool;

    public function getApiKey(): ?string;

    public function setApiKey(?string $apiKey): void;

    public function getWebhookSecret(): ?string;

    public function ensureWebhookSecret(): string;

    public function isWebhookRegistered(): bool;

    public function getWebhookUri(): ?string;

    public function getWebhookRegisteredAt(): ?DateTimeImmutable;

    public function markWebhookRegistered(string $uri, DateTimeImmutable $at): void;

    public function clearWebhookRegistration(): void;

    public function getWebhookError(): ?string;

    public function setWebhookError(?string $error): void;

    public function getLastSyncAt(): ?DateTimeImmutable;

    public function markSyncedAt(DateTimeImmutable $at): void;
}
