<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Application\Service;

use App\Module\Wazzup\Domain\Entity\WazzupChannel;
use DateTimeImmutable;

interface WazzupChannelServiceInterface
{
    /** @return array{items: list<WazzupChannel>, syncedAt: DateTimeImmutable} */
    public function sync(): array;

    /** @return list<WazzupChannel> */
    public function list(): array;

    /** @param array<array-key, mixed> $update */
    public function applyUpdate(array $update): void;

    public function remove(string $channelId): void;
}
