<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Salebot\Infrastructure\Client;

use App\Module\Salebot\Domain\Exception\SalebotApiException;
use App\Module\Salebot\Domain\Exception\SalebotException;
use App\Module\Salebot\Domain\Exception\SalebotNotConfiguredException;
use App\Module\Salebot\Domain\Service\SalebotClientInterface;
use App\Module\Salebot\Domain\Service\SalebotSettingsServiceInterface;
use App\Module\Salebot\Domain\ValueObject\SalebotClientPage;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;

use function array_values;
use function http_build_query;
use function is_array;
use function is_numeric;
use function is_string;
use function json_decode;
use function json_encode;
use function rawurlencode;
use function rtrim;
use function trim;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_QUERY_RFC3986;

/**
 * HTTP-клиент Salebot API.
 *
 * Ключ передаётся в URL, поэтому в логи и исключения он не попадает:
 * наружу отдаются только action и HTTP-статус.
 */
final readonly class SalebotApiClient implements SalebotClientInterface
{
    private const BASE_URL = 'https://chatter.salebot.pro/api';

    public function __construct(
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private SalebotSettingsServiceInterface $settings,
    ) {
    }

    public function sendMessage(string $clientId, string $text, ?int $messageId = null, ?int $timeShift = null): array
    {
        $payload = [
            'client_id' => $clientId,
            'message' => $text,
        ];
        if ($messageId !== null) {
            $payload['message_id'] = $messageId;
        }
        if ($timeShift !== null) {
            $payload['time_shift'] = $timeShift;
        }

        return $this->post('message', $payload);
    }

    public function sendPlatformMessage(string $platformId, string $text, ?string $groupId = null): array
    {
        $clientId = $this->findClientIdByPlatformId($platformId, $groupId);
        if ($clientId === null) {
            throw new SalebotException('Клиент Salebot с platform_id ' . $platformId . ' не найден.');
        }

        return $this->sendMessage($clientId, $text);
    }

    public function saveVariables(string $clientId, array $variables): array
    {
        return $this->post('save_variables', [
            'client_id' => $clientId,
            'variables' => $variables,
        ]);
    }

    public function saveVariable(string $clientId, string $variableName, string $value): array
    {
        return $this->saveVariables($clientId, [$variableName => $value]);
    }

    public function getVariables(string $clientId): array
    {
        return $this->get('get_variables', ['client_id' => $clientId]);
    }

    public function getHistory(string $clientId, int $limit = 200): array
    {
        $payload = $this->get('get_history', [
            'client_id' => $clientId,
            'limit' => max(1, min(2000, $limit)),
        ]);

        $result = $payload['result'] ?? $payload['messages'] ?? [];
        if (!is_array($result)) {
            return [];
        }

        $messages = [];
        foreach (array_values($result) as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $messages[] = $item;
            }
        }

        return $messages;
    }

    public function getClientsPage(?string $afterId = null, int $limit = 500): SalebotClientPage
    {
        $query = [
            'limit' => max(1, min(500, $limit)),
        ];
        if ($afterId !== null && trim($afterId) !== '') {
            $query['after_id'] = $afterId;
        }

        return SalebotClientPage::fromPayload($this->get('get_clients', $query));
    }

    public function findClientIdByPhone(string $phone): ?string
    {
        return $this->clientIdFromPayload($this->get('find_client_id_by_phone', ['phone' => $phone]));
    }

    public function findClientIdByEmail(string $email): ?string
    {
        return $this->clientIdFromPayload($this->get('find_client_id_by_email', ['email' => $email]));
    }

    public function findClientIdByPlatformId(string $platformId, ?string $groupId = null): ?string
    {
        $payload = [
            'platform_ids' => [$platformId],
        ];
        if ($groupId !== null && trim($groupId) !== '') {
            $payload['group_id'] = $groupId;
        }

        $response = $this->post('find_client_id_by_platform_id', $payload);
        $items = $response['clients'] ?? $response['result'] ?? $response;
        if (is_array($items)) {
            foreach ($items as $item) {
                if (is_array($item)) {
                    /** @var array<string, mixed> $item */
                    $id = $this->clientIdFromPayload($item);
                    if ($id !== null) {
                        return $id;
                    }
                }
            }
        }

        return $this->clientIdFromPayload($response);
    }

    public function checkConnection(): array
    {
        return $this->getClientsPage(null, 1)->clients === []
            ? ['status' => 'success', 'clients' => []]
            : ['status' => 'success'];
    }

    /**
     * @param array<string, scalar|null> $query
     * @return array<string, mixed>
     */
    private function get(string $action, array $query = []): array
    {
        $url = $this->url($action);
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        return $this->request('GET', $url);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function post(string $action, array $payload): array
    {
        return $this->request('POST', $this->url($action), $payload);
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $url, ?array $payload = null): array
    {
        if (!$this->settings->isEnabled()) {
            throw SalebotNotConfiguredException::disabled();
        }

        $apiKey = $this->settings->getApiKey();
        if ($apiKey === null) {
            throw SalebotNotConfiguredException::forApiKey();
        }

        $request = $this->requestFactory
            ->createRequest($method, $url)
            ->withHeader('Accept', 'application/json');

        if ($payload !== null) {
            $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded === false) {
                throw SalebotApiException::malformedResponse();
            }
            $request = $request->withHeader('Content-Type', 'application/json');
            $request->getBody()->write($encoded);
        }

        $response = $this->send($request);

        return $this->decode($response);
    }

    private function send(\Psr\Http\Message\RequestInterface $request): ResponseInterface
    {
        $attempts = 0;

        while (true) {
            ++$attempts;

            try {
                $response = $this->httpClient->sendRequest($request);
            } catch (ClientExceptionInterface $exception) {
                if ($attempts >= 3) {
                    throw SalebotApiException::transport($exception->getMessage());
                }

                usleep(250_000 * $attempts);
                continue;
            }

            $status = $response->getStatusCode();
            if (($status === 429 || $status >= 500) && $attempts < 3) {
                usleep(250_000 * $attempts);
                continue;
            }

            return $response;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($status === 401 || $status === 403) {
            throw SalebotApiException::authentication();
        }
        if ($status === 429) {
            throw SalebotApiException::rateLimit();
        }
        if ($status < 200 || $status >= 300) {
            throw SalebotApiException::forStatus($status, $body);
        }

        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw SalebotApiException::malformedResponse();
        }

        if (!is_array($decoded)) {
            throw SalebotApiException::malformedResponse();
        }

        /** @var array<string, mixed> $decoded */
        $result = $decoded;

        $apiStatus = $result['status'] ?? null;
        if ($apiStatus === 'error' || $apiStatus === 'fail' || $apiStatus === false) {
            $message = $result['message'] ?? $result['error'] ?? 'Salebot вернул ошибку.';
            throw new SalebotException(is_string($message) ? $message : 'Salebot вернул ошибку.');
        }

        return $result;
    }

    private function url(string $action): string
    {
        $apiKey = $this->settings->getApiKey();
        if ($apiKey === null) {
            throw SalebotNotConfiguredException::forApiKey();
        }

        return rtrim(self::BASE_URL, '/') . '/' . rawurlencode($apiKey) . '/' . $action;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function clientIdFromPayload(array $payload): ?string
    {
        $candidates = [
            $payload['client_id'] ?? null,
            $payload['id'] ?? null,
            $payload['result']['client_id'] ?? null,
            $payload['result']['id'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_numeric($candidate)) {
                return (string) $candidate;
            }
            if (is_string($candidate) && trim($candidate) !== '') {
                return $candidate;
            }
        }

        return null;
    }
}
