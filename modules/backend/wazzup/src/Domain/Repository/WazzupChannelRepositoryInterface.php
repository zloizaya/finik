<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Domain\Repository;

use App\Module\Wazzup\Domain\Entity\WazzupChannel;

interface WazzupChannelRepositoryInterface
{
    /** @return list<WazzupChannel> */
    public function findAllOrdered(): array;

    public function findByChannelId(string $channelId): ?WazzupChannel;

    public function save(WazzupChannel $channel): void;

    public function delete(WazzupChannel $channel): void;
}
