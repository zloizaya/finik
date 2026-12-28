<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Application\Service;

interface WazzupMessageServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    public function send(int $conversationId, string $text, ?string $crmMessageId = null): array;
}
