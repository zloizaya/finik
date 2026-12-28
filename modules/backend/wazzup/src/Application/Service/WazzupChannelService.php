<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Application\Service;

use App\Module\Wazzup\Domain\Entity\WazzupChannel;
use App\Module\Wazzup\Domain\Repository\WazzupChannelRepositoryInterface;
use DateTimeImmutable;

final readonly class WazzupChannelService implements WazzupChannelServiceInterface
{
    public function __construct(
        private WazzupClientInterface $client,
        private WazzupChannelRepositoryInterface $channels,
        private WazzupSettingsServiceInterface $settings,
    ) {
    }

    public function sync(): array
    {
        $remote = $this->client->getChannels();
        foreach ($remote as $item) {
            if (!is_array($item)) {
                continue;
            }
            $channelId = WazzupMapper::stringOrNull($item['channelId'] ?? $item['channel_id'] ?? null);
            if ($channelId === null) {
                continue;
            }
            $transport = WazzupMapper::stringOrNull($item['transport'] ?? null) ?? '';
            $name = WazzupMapper::stringOrNull($item['name'] ?? $item['plainId'] ?? $item['plain_id'] ?? null);
            $status = WazzupMapper::stringOrNull($item['state'] ?? $item['status'] ?? null) ?? 'active';
            $existing = $this->channels->findByChannelId($channelId);
            if ($existing === null) {
                $this->channels->save(new WazzupChannel($channelId, $transport, $name, $status, null, $item));
            } else {
                $existing->refresh(
                    $transport !== '' ? $transport : $existing->getTransport(),
                    $name ?? $existing->getName(),
                    $status,
                    $existing->getReason(),
                    $item,
                );
                $this->channels->save($existing);
            }
        }

        $syncedAt = new DateTimeImmutable();
        $this->settings->markSyncedAt($syncedAt);

        return ['items' => $this->list(), 'syncedAt' => $syncedAt];
    }

    public function list(): array
    {
        return $this->channels->findAllOrdered();
    }

    public function applyUpdate(array $update): void
    {
        $channelId = WazzupMapper::stringOrNull($update['channelId'] ?? $update['channel_id'] ?? null);
        if ($channelId === null) {
            return;
        }
        $transport = WazzupMapper::stringOrNull($update['transport'] ?? null) ?? '';
        $name = WazzupMapper::stringOrNull($update['name'] ?? $update['plainId'] ?? null);
        $status = strtolower(WazzupMapper::stringOrNull($update['state'] ?? $update['status'] ?? null) ?? 'unknown');
        $reason = WazzupMapper::stringOrNull($update['reason'] ?? $update['error'] ?? null);
        $existing = $this->channels->findByChannelId($channelId);
        if ($existing === null) {
            $this->channels->save(new WazzupChannel($channelId, $transport, $name, $status, $reason, $update));
            return;
        }
        $existing->refresh(
            $transport !== '' ? $transport : $existing->getTransport(),
            $name ?? $existing->getName(),
            $status,
            $reason,
            $update,
        );
        $this->channels->save($existing);
    }

    public function remove(string $channelId): void
    {
        $channel = $this->channels->findByChannelId($channelId);
        if ($channel !== null) {
            $this->channels->delete($channel);
        }
    }
}
