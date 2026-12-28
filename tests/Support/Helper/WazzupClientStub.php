<?php

declare(strict_types=1);

namespace App\Tests\Support\Helper;

use App\Module\Wazzup\Application\Service\WazzupClientInterface;
use App\Module\Wazzup\Domain\Exception\WazzupApiException;

use function bin2hex;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_file;
use function json_decode;
use function json_encode;
use function mkdir;
use function random_bytes;
use function unlink;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

final class WazzupClientStub implements WazzupClientInterface
{
    public function __construct(private readonly string $filePath = '')
    {
    }

    public function getChannels(): array
    {
        $config = $this->load();
        if (($config['fail'] ?? false) === true) {
            throw WazzupApiException::forStatus(500, 'stub failure');
        }
        $channels = $config['channels'] ?? [];
        $items = [];
        if (is_array($channels)) {
            foreach ($channels as $channel) {
                if (is_array($channel)) {
                    $items[] = $channel;
                }
            }
        }

        return $items;
    }

    public function setWebhooks(string $webhookUri, array $subscriptions = []): array
    {
        $config = $this->load();
        if (($config['fail'] ?? false) === true) {
            throw WazzupApiException::forStatus(500, 'stub failure');
        }
        $config['lastWebhookUri'] = $webhookUri;
        $config['lastSubscriptions'] = $subscriptions;
        $config['webhookCalls'] = (int) ($config['webhookCalls'] ?? 0) + 1;
        $this->save($config);

        return ['ok' => true];
    }

    public function sendMessage(array $payload): array
    {
        $config = $this->load();
        if (($config['failMessage'] ?? false) === true) {
            throw WazzupApiException::forStatus(400, '{"error":"repeatedCrmMessageId"}', 'repeatedCrmMessageId');
        }
        $config['lastMessagePayload'] = $payload;
        $config['messageCalls'] = (int) ($config['messageCalls'] ?? 0) + 1;
        $response = $config['sendResponse'] ?? null;
        if (!is_array($response)) {
            $response = [
                'messageId' => 'wz-stub-' . bin2hex(random_bytes(4)),
                'chatId' => (string) ($payload['chatId'] ?? ''),
            ];
        }
        $this->save($config);

        return $response;
    }

    /** @param array<string, mixed> $config */
    public static function configure(array $config): void
    {
        $path = (new self())->path();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($path, json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function clear(): void
    {
        $path = (new self())->path();
        if (is_file($path)) {
            unlink($path);
        }
    }

    /** @return array<string, mixed> */
    public static function config(): array
    {
        return (new self())->load();
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        if (!is_file($this->path())) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($this->path()), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string, mixed> $config */
    private function save(array $config): void
    {
        file_put_contents($this->path(), json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function path(): string
    {
        return $this->filePath !== '' ? $this->filePath : dirname(__DIR__, 2) . '/_output/wazzup-stub.json';
    }
}
