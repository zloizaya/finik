<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Infrastructure\Client;

use App\Module\Wazzup\Application\Service\WazzupClientInterface;
use App\Module\Wazzup\Application\Service\WazzupSettingsServiceInterface;
use App\Module\Wazzup\Domain\Exception\WazzupApiException;
use App\Module\Wazzup\Domain\Exception\WazzupNotConfiguredException;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

use function is_array;
use function is_string;
use function json_decode;
use function json_encode;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

final readonly class WazzupApiClient implements WazzupClientInterface
{
    private const BASE_URL = 'https://api.wazzup24.com/v3';

    public function __construct(
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private WazzupSettingsServiceInterface $settings,
    ) {
    }

    public function getChannels(): array
    {
        $decoded = $this->request('GET', '/channels');
        $items = is_array($decoded['data'] ?? null) ? $decoded['data'] : $decoded;
        $result = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $result[] = $item;
            }
        }

        return $result;
    }

    public function setWebhooks(string $webhookUri, array $subscriptions = []): array
    {
        $body = [
            'webhooksUri' => $webhookUri,
            'subscriptions' => [
                'messagesAndStatuses' => true,
                'contactsAndDealsCreation' => false,
                'channelsUpdates' => true,
                'templateStatus' => false,
            ] + $subscriptions,
        ];

        return $this->request('PATCH', '/webhooks', $body);
    }

    public function sendMessage(array $payload): array
    {
        return $this->request('POST', '/message', $payload);
    }

    /**
     * @param array<array-key, mixed>|null $body
     * @return array<array-key, mixed>
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $apiKey = $this->settings->getApiKey();
        if ($apiKey === null) {
            throw WazzupNotConfiguredException::apiKey();
        }

        $request = $this->requestFactory
            ->createRequest($method, self::BASE_URL . $path)
            ->withHeader('Authorization', 'Bearer ' . $apiKey)
            ->withHeader('Accept', 'application/json');
        if ($body !== null) {
            $request = $request->withHeader('Content-Type', 'application/json');
            $request->getBody()->write(json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $response = $this->send($request);

        return $this->decode($response);
    }

    private function send(RequestInterface $request): ResponseInterface
    {
        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            throw WazzupApiException::transport($exception->getMessage());
        }

        return $response;
    }

    /** @return array<array-key, mixed> */
    private function decode(ResponseInterface $response): array
    {
        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();
        $decoded = null;
        if ($raw !== '') {
            try {
                $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $decoded = null;
            }
        }

        if ($status === 401 || $status === 403) {
            throw WazzupApiException::forStatus($status, 'Неверный API-ключ Wazzup.', 'unauthorized');
        }
        if ($status < 200 || $status >= 300) {
            $errorCode = null;
            if (is_array($decoded)) {
                $error = $decoded['error'] ?? null;
                if (is_string($error)) {
                    $errorCode = $error;
                } elseif (is_array($error) && is_string($error['code'] ?? null)) {
                    $errorCode = $error['code'];
                }
            }
            throw WazzupApiException::forStatus($status, $raw !== '' ? $raw : 'HTTP ' . $status, $errorCode);
        }

        if ($decoded === null) {
            return [];
        }
        if (!is_array($decoded)) {
            throw WazzupApiException::malformedResponse();
        }

        return $decoded;
    }
}
