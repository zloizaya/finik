<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Application\Service;

use App\Module\Wazzup\Domain\Exception\WazzupApiException;
use App\Module\Wazzup\Domain\Exception\WazzupNotConfiguredException;

interface WazzupClientInterface
{
    /**
     * @return list<array<array-key, mixed>>
     * @throws WazzupApiException
     * @throws WazzupNotConfiguredException
     */
    public function getChannels(): array;

    /**
     * @param array<array-key, mixed> $subscriptions
     * @return array<array-key, mixed>
     */
    public function setWebhooks(string $webhookUri, array $subscriptions = []): array;

    /**
     * @param array<array-key, mixed> $payload
     * @return array<array-key, mixed>
     */
    public function sendMessage(array $payload): array;
}
