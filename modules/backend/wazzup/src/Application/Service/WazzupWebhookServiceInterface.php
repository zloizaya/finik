<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Application\Service;

interface WazzupWebhookServiceInterface
{
    /**
     * @param array<array-key, mixed> $payload
     * @return array<string, int|bool>
     */
    public function handle(array $payload): array;
}
