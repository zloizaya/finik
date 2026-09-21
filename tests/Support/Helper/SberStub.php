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

use App\Module\SberCorrespondent\Domain\Service\SberCorrespondentDto;
use App\Module\SberCorrespondent\Domain\Service\SberCorrespondentFetcherInterface;
use App\Module\SberStatement\Domain\Service\SberAccessTokenProviderInterface;
use App\Module\SberStatement\Domain\Service\SberIncrementResult;
use App\Module\SberStatement\Domain\Service\SberOperation;
use App\Module\SberStatement\Domain\Service\SberStatementFetcherInterface;
use App\Module\SberStatement\Domain\Service\SberStatementPage;
use DateTimeImmutable;
use RuntimeException;

use function count;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function json_decode;
use function json_encode;
use function mkdir;
use function unlink;

/**
 * Заглушка SberAPI для функциональных тестов.
 *
 * Используется с двух сторон:
 *  - серверная копия (только в APP_ENV=test) подменяет клиент SberAPI и читает конфиг из runtime/sber-stub.json;
 *  - из Cest'ов конфиг пишется через `configure()` и чистится через `clear()`.
 *
 * Оба процесса работают в одном контейнере, поэтому файл-конфиг общий.
 */
final class SberStub implements SberStatementFetcherInterface, SberCorrespondentFetcherInterface, SberAccessTokenProviderInterface
{
    public function __construct(
        private readonly string $filePath = '',
    ) {
    }

    public function getAccessToken(): string
    {
        return 'stub-access-token';
    }

    public function fetchTransactions(
        string $accessToken,
        string $accountNumber,
        DateTimeImmutable $statementDate,
        int $page = 1,
    ): SberStatementPage {
        $config = $this->load();
        $dateKey = $statementDate->format('Y-m-d');

        $paginated = is_array($config['paginated'] ?? null) ? $config['paginated'] : [];
        if (isset($paginated[$dateKey]) && is_array($paginated[$dateKey])) {
            $pages = $paginated[$dateKey];
            if ($page > count($pages)) {
                return new SberStatementPage([], false);
            }
            $rawOperations = $pages[$page - 1] ?? [];
            $hasNext = $page < count($pages);
        } else {
            [$rawOperations, $hasNext] = $this->operationsForDate($config, $dateKey);
        }

        return new SberStatementPage($this->mapOperations($rawOperations, $dateKey), $hasNext);
    }

    public function fetchIncrement(
        string $accessToken,
        string $accountNumber,
        ?string $lastModifyDate = null,
    ): SberIncrementResult {
        $config = $this->load();
        $operations = is_array($config['operations'] ?? null) ? $config['operations'] : [];
        return new SberIncrementResult($this->mapOperations($operations));
    }

    /**
     * @return list<SberCorrespondentDto>
     */
    public function fetchCorrespondents(string $accessToken): array
    {
        $config = $this->load();
        $raw = is_array($config['correspondents'] ?? null) ? $config['correspondents'] : [];

        $result = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $result[] = new SberCorrespondentDto(
                isset($item['externalId']) ? (string) $item['externalId'] : null,
                isset($item['name']) ? (string) $item['name'] : null,
                isset($item['inn']) ? (string) $item['inn'] : null,
                isset($item['kpp']) ? (string) $item['kpp'] : null,
                isset($item['ogrn']) ? (string) $item['ogrn'] : null,
                isset($item['accountNumber']) ? (string) $item['accountNumber'] : null,
                isset($item['bankName']) ? (string) $item['bankName'] : null,
                isset($item['bik']) ? (string) $item['bik'] : null,
                isset($item['correspondentAccount']) ? (string) $item['correspondentAccount'] : null,
                isset($item['rawPayload']) ? (string) $item['rawPayload'] : null,
            );
        }

        return $result;
    }

    /**
     * Перезаписывает конфиг заглушки целиком.
     *
     * @param array<string, mixed> $config
     */
    public function configure(array $config): void
    {
        $this->write($config);
    }

    public function clear(): void
    {
        if (is_file($this->path())) {
            unlink($this->path());
        }
    }

    /**
     * @param mixed $config
     *
     * @return array{0:list<array<string, mixed>>, 1:bool}
     */
    private function operationsForDate(mixed $config, string $dateKey): array
    {
        $operations = is_array($config['operations'] ?? null) ? $config['operations'] : [];
        $filtered = array_values(array_filter(
            $operations,
            static fn (mixed $operation): bool => is_array($operation) && ($operation['date'] ?? null) === $dateKey,
        ));
        return [$filtered, false];
    }

    /**
     * @param list<array<string, mixed>> $raw
     *
     * @return list<SberOperation>
     */
    private function mapOperations(array $raw, ?string $defaultDate = null): array
    {
        $result = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $dateValue = $item['date'] ?? $defaultDate ?? '1970-01-01';
            $result[] = new SberOperation(
                isset($item['operationId']) ? (string) $item['operationId'] : '',
                $this->parseDate($dateValue),
                isset($item['amount']) ? (int) $item['amount'] : 0,
                isset($item['payerName']) ? (string) $item['payerName'] : null,
                isset($item['recipientName']) ? (string) $item['recipientName'] : null,
                isset($item['paymentPurpose']) ? (string) $item['paymentPurpose'] : null,
                isset($item['payerInn']) ? (string) $item['payerInn'] : null,
                isset($item['recipientInn']) ? (string) $item['recipientInn'] : null,
            );
        }

        return $result;
    }

    private function parseDate(mixed $value): DateTimeImmutable
    {
        if (is_string($value) && $value !== '') {
            foreach (['!Y-m-d', DATE_ATOM] as $format) {
                $date = DateTimeImmutable::createFromFormat($format, $value);
                if ($date !== false) {
                    return $date;
                }
            }
        }

        throw new RuntimeException('Invalid stub date value: ' . (is_scalar($value) ? (string) $value : 'non-scalar'));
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

    /**
     * @param array<string, mixed> $config
     */
    private function write(array $config): void
    {
        $path = $this->path();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($path, json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function path(): string
    {
        if ($this->filePath !== '') {
            return $this->filePath;
        }
        return dirname(__DIR__, 2) . '/_output/sber-stub.json';
    }
}