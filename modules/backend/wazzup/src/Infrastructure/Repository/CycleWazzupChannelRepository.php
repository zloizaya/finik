<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Infrastructure\Repository;

use App\Module\Wazzup\Domain\Entity\WazzupChannel;
use App\Module\Wazzup\Domain\Repository\WazzupChannelRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleWazzupChannelRepository extends AbstractCycleRepository implements WazzupChannelRepositoryInterface
{
    protected function entityClass(): string
    {
        return WazzupChannel::class;
    }

    public function findAllOrdered(): array
    {
        /** @var list<WazzupChannel> $channels */
        $channels = iterator_to_array($this->repository()->select()->orderBy('id', 'ASC')->fetchAll(), false);

        return $channels;
    }

    public function findByChannelId(string $channelId): ?WazzupChannel
    {
        $channel = $this->repository()->select()->where('channel_id', $channelId)->fetchOne();

        return $channel instanceof WazzupChannel ? $channel : null;
    }

    public function save(WazzupChannel $channel): void
    {
        $this->persist($channel);
    }

    public function delete(WazzupChannel $channel): void
    {
        $this->deleteEntity($channel);
    }
}
