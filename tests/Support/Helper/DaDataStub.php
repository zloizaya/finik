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

namespace App\Tests\Support\Helper;

use App\Module\DaData\Domain\Enum\PartyStatus;
use App\Module\DaData\Domain\Exception\DaDataDisabledException;
use App\Module\DaData\Domain\Service\DaDataClientInterface;
use App\Module\DaData\Domain\Service\DaDataSettingsServiceInterface;
use App\Module\DaData\Domain\ValueObject\CleanAddress;
use App\Module\DaData\Domain\ValueObject\CleanEmail;
use App\Module\DaData\Domain\ValueObject\CleanName;
use App\Module\DaData\Domain\ValueObject\CleanPhone;
use App\Module\DaData\Domain\ValueObject\PartySuggestion;

use function array_values;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function json_encode;
use function mb_strtolower;
use function trim;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Заглушка DaData для функциональных тестов.
 *
 * Серверная копия сервиса в APP_ENV=test читает конфиг из
 * tests/_output/dadata-stub.json, а Cest-ы пишут его через {@see self::configure()}.
 */
final class DaDataStub implements DaDataClientInterface
{
    public function __construct(
        private readonly DaDataSettingsServiceInterface $settings,
        private readonly string $filePath = '',
    ) {
    }

    public function suggestParty(string $query, int $count = 5): array
    {
        $this->assertEnabled();
        $config = $this->load();
        $suggestions = $this->suggestionsFromConfig($config);

        $matches = [];
        foreach ($suggestions as $item) {
            if (isset($item['query']) && (string) $item['query'] === $query) {
                $matches[] = $item;
            }
        }

        if ($matches === [] && $suggestions !== []) {
            return [];
        }

        if ($matches === []) {
            $matches = [$this->defaultSuggestion($query)];
        }

        $result = [];
        foreach ($matches as $item) {
            $result[] = $this->mapSuggestion($item);
        }

        return array_slice($result, 0, $count);
    }

    public function findPartyByInn(string $inn): ?PartySuggestion
    {
        foreach ($this->suggestParty($inn, 5) as $suggestion) {
            if ($suggestion->inn === $inn) {
                return $suggestion;
            }
        }

        return null;
    }

    public function findPartyById(string $id): ?PartySuggestion
    {
        $this->assertEnabled();
        $config = $this->load();
        foreach ($this->suggestionsFromConfig($config) as $item) {
            if (($item['id'] ?? null) === $id) {
                return $this->mapSuggestion($item);
            }
        }

        return null;
    }

    public function cleanAddress(string $value): CleanAddress
    {
        return new CleanAddress($value, $this->cleanValue('address', $value));
    }

    public function cleanName(string $value): CleanName
    {
        return new CleanName($value, $this->cleanValue('name', $value));
    }

    public function cleanPhone(string $value): CleanPhone
    {
        return new CleanPhone($value, $this->cleanValue('phone', $value));
    }

    public function cleanEmail(string $value): CleanEmail
    {
        return new CleanEmail($value, $this->cleanValue('email', $value));
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function configure(array $config): void
    {
        $path = (new self(self::dummySettings()))->path();
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents(
            $path,
            json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    public static function clear(): void
    {
        $path = (new self(self::dummySettings()))->path();
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function assertEnabled(): void
    {
        if (!$this->settings->isEnabled()) {
            throw DaDataDisabledException::create();
        }
    }

    private function cleanValue(string $type, string $value): string
    {
        $config = $this->load();
        $clean = is_array($config['clean'] ?? null) ? $config['clean'] : [];
        $result = $clean[$type] ?? null;
        if (is_array($result) && isset($result[$value])) {
            return (string) $result[$value];
        }

        return trim($value);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return list<array<string, mixed>>
     */
    private function suggestionsFromConfig(array $config): array
    {
        $items = is_array($config['suggestions'] ?? null) ? $config['suggestions'] : [];
        $result = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $result[] = $item;
            }
        }

        return array_values($result);
    }

    /**
     * @param array<string, mixed> $item
     */
    private function mapSuggestion(array $item): PartySuggestion
    {
        return new PartySuggestion(
            name: (string) ($item['name'] ?? 'ООО Тест'),
            inn: isset($item['inn']) ? (string) $item['inn'] : null,
            kpp: isset($item['kpp']) ? (string) $item['kpp'] : null,
            ogrn: isset($item['ogrn']) ? (string) $item['ogrn'] : null,
            okved: isset($item['okved']) ? (string) $item['okved'] : null,
            legalAddress: isset($item['legalAddress']) ? (string) $item['legalAddress'] : null,
            actualAddress: isset($item['actualAddress']) ? (string) $item['actualAddress'] : null,
            directorName: isset($item['directorName']) ? (string) $item['directorName'] : null,
            status: PartyStatus::fromDaData(isset($item['status']) ? (string) $item['status'] : null),
            raw: $item,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultSuggestion(string $query): array
    {
        $normalized = mb_strtolower(trim($query));

        return [
            'inn' => preg_match('/^[0-9]{10}([0-9]{2})?$/', $normalized) === 1 ? $normalized : null,
            'kpp' => '770101001',
            'ogrn' => '1027700132195',
            'name' => 'ООО «Рога и копыта»',
            'status' => 'ACTIVE',
            'okved' => '62.01',
            'legalAddress' => 'г Москва, ул Тверская, д 1',
            'actualAddress' => 'г Москва, ул Тверская, д 1',
            'directorName' => 'Иванов Иван Иванович',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function load(): array
    {
        if (!is_file($this->path())) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($this->path()), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function path(): string
    {
        return $this->filePath !== '' ? $this->filePath : dirname(__DIR__, 2) . '/_output/dadata-stub.json';
    }

    private static function dummySettings(): DaDataSettingsServiceInterface
    {
        return new class implements DaDataSettingsServiceInterface {
            public function isEnabled(): bool
            {
                return true;
            }

            public function setEnabled(bool $enabled): void
            {
            }

            public function hasApiKey(): bool
            {
                return true;
            }

            public function getApiKey(): string
            {
                return 'test';
            }

            public function setApiKey(?string $apiKey): void
            {
            }

            public function hasSecret(): bool
            {
                return true;
            }

            public function getSecret(): string
            {
                return 'test';
            }

            public function setSecret(?string $secret): void
            {
            }

            public function getSuggestionsUrl(): string
            {
                return '';
            }

            public function setSuggestionsUrl(?string $url): void
            {
            }

            public function getCleanerUrl(): string
            {
                return '';
            }

            public function setCleanerUrl(?string $url): void
            {
            }

            public function isConfigured(): bool
            {
                return true;
            }
        };
    }
}
