<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Wazzup\Application\Service\WazzupChannelServiceInterface;
use App\Module\Wazzup\Application\Service\WazzupSettingsServiceInterface;
use App\Module\Wazzup\Domain\Entity\WazzupChannel;
use App\Module\Wazzup\Domain\Exception\WazzupException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Http\Status;

use function in_array;
use function is_array;
use function is_string;
use function strtolower;
use function trim;

final readonly class WazzupChannelController
{
    public function __construct(
        private WazzupChannelServiceInterface $channels,
        private WazzupSettingsServiceInterface $settings,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/wazzup/channels', summary: 'Каналы Wazzup', tags: ['Wazzup'], responses: [new OA\Response(response: 200, description: 'Список каналов')])]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success([
            'items' => $this->presentMany($this->channels->list()),
            'total' => count($this->channels->list()),
            'lastSyncAt' => $this->settings->getLastSyncAt()?->format(DATE_ATOM),
        ]);
    }

    #[OA\Post(path: '/wazzup/channels/sync', summary: 'Синхронизировать каналы Wazzup', tags: ['Wazzup'], responses: [new OA\Response(response: 200, description: 'Каналы синхронизированы')])]
    public function sync(): ResponseInterface
    {
        try {
            $result = $this->channels->sync();
        } catch (WazzupException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success([
            'items' => $this->presentMany($result['items']),
            'total' => count($result['items']),
            'lastSyncAt' => $result['syncedAt']->format(DATE_ATOM),
        ]);
    }

    /**
     * @param list<WazzupChannel> $channels
     * @return list<array<string, mixed>>
     */
    private function presentMany(array $channels): array
    {
        $items = [];
        foreach ($channels as $channel) {
            $items[] = $this->present($channel);
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function present(WazzupChannel $channel): array
    {
        $status = strtolower(trim($channel->getStatus()));
        $labels = [
            'active' => 'Подключён',
            'qr' => 'Требуется QR-код',
            'unauthorized' => 'Не авторизован',
            'disabled' => 'Отключён',
            'phoneunavailable' => 'Телефон недоступен',
            'openelsewhere' => 'Открыт в другом месте',
            'notenoughmoney' => 'Недостаточно средств',
            'unknown' => 'Неизвестно',
        ];
        $needsAttention = in_array($status, ['qr', 'unauthorized', 'phoneunavailable', 'openelsewhere', 'notenoughmoney', 'disabled'], true);
        $raw = $channel->getRawPayload();
        $hasQr = is_array($raw) && is_string($raw['qr'] ?? null) && trim($raw['qr']) !== '';

        return [
            'id' => $channel->getId(),
            'channelId' => $channel->getChannelId(),
            'transport' => $channel->getTransport(),
            'name' => $channel->getName(),
            'status' => $status,
            'statusLabel' => $labels[$status] ?? $channel->getStatus(),
            'reason' => $channel->getReason(),
            'needsAttention' => $needsAttention,
            'hasQr' => $hasQr,
            'createdAt' => $channel->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $channel->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
