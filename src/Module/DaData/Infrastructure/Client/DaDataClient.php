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

namespace App\Module\DaData\Infrastructure\Client;

use App\Module\DaData\Domain\Enum\PartyStatus;
use App\Module\DaData\Domain\Exception\DaDataApiException;
use App\Module\DaData\Domain\Exception\DaDataAuthenticationException;
use App\Module\DaData\Domain\Exception\DaDataDisabledException;
use App\Module\DaData\Domain\Exception\DaDataNotConfiguredException;
use App\Module\DaData\Domain\Exception\DaDataQuotaException;
use App\Module\DaData\Domain\Exception\DaDataRateLimitException;
use App\Module\DaData\Domain\Exception\DaDataValidationException;
use App\Module\DaData\Domain\Service\DaDataClientInterface;
use App\Module\DaData\Domain\Service\DaDataSettingsServiceInterface;
use App\Module\DaData\Domain\ValueObject\CleanAddress;
use App\Module\DaData\Domain\ValueObject\CleanEmail;
use App\Module\DaData\Domain\ValueObject\CleanName;
use App\Module\DaData\Domain\ValueObject\CleanPhone;
use App\Module\DaData\Domain\ValueObject\PartySuggestion;
use App\Shared\Domain\Network\UrlGuard;
use InvalidArgumentException;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function trim;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Клиент DaData (suggestions + cleaner) поверх PSR-18.
 *
 * Секреты не логируются. Подсказки и обогащение используют только
 * Authorization (API-ключ); cleaner дополнительно требует X-Secret. Один ретрай
 * на 429/5xx/transport с короткой паузой, затем — типизированное исключение
 * с HTTP-статусом для маппинга в контроллере.
 */
final readonly class DaDataClient implements DaDataClientInterface
{
    public function __construct(
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private DaDataSettingsServiceInterface $settings,
    ) {
    }

    public function suggestParty(string $query, int $count = 5): array
    {
        $decoded = $this->request(
            $this->settings->getSuggestionsUrl() . '/suggest/party',
            ['query' => $query, 'count' => $count],
            requiresSecret: false,
        );

        return $this->mapSuggestions($decoded);
    }

    public function findPartyByInn(string $inn): ?PartySuggestion
    {
        $suggestions = $this->suggestParty($inn, 1);

        foreach ($suggestions as $suggestion) {
            if ($suggestion->inn === $inn) {
                return $suggestion;
            }
        }

        return $suggestions[0] ?? null;
    }

    public function findPartyById(string $id): ?PartySuggestion
    {
        $decoded = $this->request(
            $this->settings->getSuggestionsUrl() . '/findById/party',
            ['query' => $id, 'count' => 1],
            requiresSecret: false,
        );

        return $this->mapSuggestions($decoded)[0] ?? null;
    }

    public function cleanAddress(string $value): CleanAddress
    {
        $item = $this->clean('address', $value);

        return new CleanAddress($this->source($item, $value), $this->result($item, $value));
    }

    public function cleanName(string $value): CleanName
    {
        $item = $this->clean('name', $value);

        return new CleanName($this->source($item, $value), $this->result($item, $value));
    }

    public function cleanPhone(string $value): CleanPhone
    {
        $item = $this->clean('phone', $value);

        return new CleanPhone($this->source($item, $value), $this->result($item, $value));
    }

    public function cleanEmail(string $value): CleanEmail
    {
        $item = $this->clean('email', $value);

        return new CleanEmail($this->source($item, $value), $this->result($item, $value));
    }

    /**
     * @param array<array-key, mixed> $payload
     *
     * @return array<array-key, mixed>
     */
    private function request(string $url, array $payload, bool $requiresSecret): array
    {
        if (!$this->settings->isEnabled()) {
            throw DaDataDisabledException::create();
        }

        if (!$this->settings->hasApiKey()) {
            throw DaDataNotConfiguredException::forApiKey();
        }

        if ($requiresSecret && !$this->settings->hasSecret()) {
            throw DaDataNotConfiguredException::forSecret();
        }

        try {
            UrlGuard::assertSafeExternalUrl($url);
        } catch (InvalidArgumentException) {
            throw DaDataApiException::forUnsafeUrl();
        }

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw DaDataApiException::forMalformedResponse();
        }

        $apiKey = $this->settings->getApiKey();
        $secret = $this->settings->hasSecret() ? $this->settings->getSecret() : null;

        for ($attempt = 0; $attempt <= 1; $attempt++) {
            $request = $this->requestFactory
                ->createRequest('POST', $url)
                ->withHeader('Authorization', 'Token ' . $apiKey)
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Accept', 'application/json');
            if ($secret !== null) {
                $request = $request->withHeader('X-Secret', $secret);
            }
            $request->getBody()->write($encoded);

            try {
                $response = $this->httpClient->sendRequest($request);
            } catch (ClientExceptionInterface) {
                if ($attempt === 0) {
                    usleep(250_000);
                    continue;
                }

                throw DaDataApiException::forTransport();
            }

            $status = $response->getStatusCode();

            if (($status === 429 || $status >= 500) && $attempt === 0) {
                usleep(500_000);
                continue;
            }

            $this->throwForStatus($status);

            $body = (string) $response->getBody();
            try {
                $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw DaDataApiException::forMalformedResponse();
            }

            if (!is_array($decoded)) {
                throw DaDataApiException::forMalformedResponse();
            }

            /** @var array<string, mixed> $decoded */
            return $decoded;
        }

        throw DaDataApiException::forTransport();
    }

    private function throwForStatus(int $status): void
    {
        if ($status === 400 || $status === 422) {
            throw DaDataValidationException::create();
        }
        if ($status === 401 || $status === 403) {
            throw DaDataAuthenticationException::create();
        }
        if ($status === 402) {
            throw DaDataQuotaException::create();
        }
        if ($status === 429) {
            throw DaDataRateLimitException::create();
        }
        if ($status < 200 || $status >= 300) {
            throw DaDataApiException::forStatus($status);
        }
    }

    /**
     * @param array<array-key, mixed> $decoded
     *
     * @return list<PartySuggestion>
     */
    private function mapSuggestions(array $decoded): array
    {
        $rawSuggestions = $decoded['suggestions'] ?? null;
        if (!is_array($rawSuggestions)) {
            return [];
        }

        $result = [];
        foreach ($rawSuggestions as $raw) {
            if (is_array($raw)) {
                /** @var array<string, mixed> $raw */
                $result[] = $this->mapSuggestion($raw);
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $suggestion
     */
    private function mapSuggestion(array $suggestion): PartySuggestion
    {
        $data = $this->arrayValue($suggestion['data'] ?? null);
        $nameData = $this->arrayValue($data['name'] ?? null);
        $state = $this->arrayValue($data['state'] ?? null);
        $address = $this->arrayValue($data['address'] ?? null);
        $actualAddress = $this->arrayValue($data['address_actual'] ?? null);
        $management = $this->arrayValue($data['management'] ?? null);

        $name = $this->stringValue($nameData['short_with_opf'] ?? null)
            ?? $this->stringValue($nameData['short'] ?? null)
            ?? $this->stringValue($suggestion['value'] ?? null)
            ?? '';

        return new PartySuggestion(
            name: $name,
            inn: $this->stringValue($data['inn'] ?? null),
            kpp: $this->stringValue($data['kpp'] ?? null),
            ogrn: $this->stringValue($data['ogrn'] ?? null),
            status: PartyStatus::fromDaData($this->stringValue($state['status'] ?? null)),
            okved: $this->stringValue($data['okved'] ?? null),
            legalAddress: $this->stringValue($address['value'] ?? null),
            actualAddress: $this->stringValue($actualAddress['value'] ?? null),
            directorName: $this->stringValue($management['name'] ?? null),
            raw: $suggestion,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function clean(string $endpoint, string $value): array
    {
        $decoded = $this->request(
            $this->settings->getCleanerUrl() . '/' . $endpoint,
            [$value],
            requiresSecret: true,
        );
        $item = $decoded[0] ?? $decoded;
        if (!is_array($item)) {
            return [];
        }

        /** @var array<string, mixed> $item */
        return $item;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function source(array $item, string $fallback): string
    {
        return $this->stringValue($item['source'] ?? null) ?? trim($fallback);
    }

    /**
     * @param array<string, mixed> $item
     */
    private function result(array $item, string $fallback): string
    {
        return $this->stringValue($item['result'] ?? null) ?? trim($fallback);
    }

    private function stringValue(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function arrayValue(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        /** @var array<string, mixed> $value */
        return $value;
    }
}
