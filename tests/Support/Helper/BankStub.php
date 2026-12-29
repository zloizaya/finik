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

use App\Module\Bank\Domain\Enum\BankPaymentStatus;
use App\Module\Bank\Domain\Exception\BankAuthenticationException;
use App\Module\Bank\Domain\Service\BankAccessToken;
use App\Module\Bank\Domain\Service\BankCorrespondentDto;
use App\Module\Bank\Domain\Service\BankCredentials;
use App\Module\Bank\Domain\Service\BankOperationDto;
use App\Module\Bank\Domain\Service\BankPaymentOrder;
use App\Module\Bank\Domain\Service\BankPaymentSubmissionResult;
use App\Module\Bank\Domain\Service\BankProviderInterface;
use App\Module\Bank\Domain\Service\BankSettingField;
use DateTimeImmutable;
use RuntimeException;

use function array_values;
use function count;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_file;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function mkdir;
use function unlink;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Заглушка банковского провайдера (код 'sber') для функциональных тестов.
 *
 * Используется с двух сторон:
 *  - серверная копия (только в APP_ENV=test) подменяет провайдера Sber и читает конфиг из runtime/bank-stub.json;
 *  - из Cest'ов конфиг пишется через `configure()` и чистится через `clear()`.
 */
final class BankStub implements BankProviderInterface
{
    public const CODE = 'sber';

    public function __construct(
        private readonly string $filePath = '',
    ) {
    }

    public function getCode(): string
    {
        return self::CODE;
    }

    public function getDisplayName(): string
    {
        return 'СберБизнес (stub)';
    }

    public function getSettingFields(): array
    {
        return [
            new BankSettingField('client_id', 'Client ID', BankSettingField::TYPE_STRING, required: true),
            new BankSettingField('client_secret', 'Client secret', BankSettingField::TYPE_PASSWORD, required: true, secret: true),
            new BankSettingField('refresh_token', 'Refresh token', BankSettingField::TYPE_PASSWORD, required: true, secret: true),
        ];
    }

    public function authenticate(BankCredentials $credentials): BankAccessToken
    {
        $config = $this->load();

        if (($config['auth'] ?? null) === 'fail') {
            throw BankAuthenticationException::forExpiredToken();
        }

        return new BankAccessToken('stub-access-token');
    }

    public function fetchStatement(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $accountNumber,
        DateTimeImmutable $statementDate,
    ): iterable {
        $config = $this->load();
        $dateKey = $statementDate->format('Y-m-d');

        $paginated = is_array($config['paginated'] ?? null) ? $config['paginated'] : [];
        if (isset($paginated[$dateKey]) && is_array($paginated[$dateKey])) {
            foreach ($paginated[$dateKey] as $page) {
                if (!is_array($page)) {
                    continue;
                }

                foreach ($page as $raw) {
                    if (is_array($raw)) {
                        yield $this->mapOperation($raw, $dateKey);
                    }
                }
            }

            return;
        }

        foreach ($this->operationsForDate($config, $dateKey) as $raw) {
            yield $this->mapOperation($raw, $dateKey);
        }
    }

    public function fetchIncrement(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $accountNumber,
        ?string $lastModifyDate = null,
    ): iterable {
        $config = $this->load();
        $increment = is_array($config['increment'] ?? null) ? $config['increment'] : [];
        if ($increment !== []) {
            foreach ($increment as $raw) {
                if (is_array($raw)) {
                    yield $this->mapOperation($raw);
                }
            }

            return;
        }

        $operations = is_array($config['operations'] ?? null) ? $config['operations'] : [];
        foreach ($operations as $raw) {
            if (is_array($raw)) {
                yield $this->mapOperation($raw);
            }
        }
    }

    public function fetchCorrespondents(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
    ): iterable {
        $config = $this->load();
        $raw = is_array($config['correspondents'] ?? null) ? $config['correspondents'] : [];

        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }

            yield new BankCorrespondentDto(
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
    }

    /**
     * Заглушка приёма платежа: платёж запоминается в конфиге, внешний id —
     * последовательный `stub-payment-N`. Статус по умолчанию «исполнен»
     * (переопределяется ключом конфига `paymentStatuses`).
     */
    public function submitPayment(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        BankPaymentOrder $order,
    ): BankPaymentSubmissionResult {
        $config = $this->load();
        $payments = is_array($config['payments'] ?? null) ? $config['payments'] : [];
        $id = 'stub-payment-' . (count($payments) + 1);

        $payments[$id] = [
            'number' => $order->number,
            'amountKopecks' => $order->amountKopecks,
            'recipientAccount' => $order->recipientAccount,
            'purpose' => $order->purpose,
        ];
        $config['payments'] = $payments;
        $this->write($config);

        return new BankPaymentSubmissionResult(
            BankPaymentStatus::PENDING_SIGNATURE,
            $id,
            'stub: платёж принят',
        );
    }

    public function paymentStatus(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $externalId,
    ): ?BankPaymentStatus {
        $config = $this->load();
        $payments = is_array($config['payments'] ?? null) ? $config['payments'] : [];
        if (!isset($payments[$externalId])) {
            return null;
        }

        $overrides = is_array($config['paymentStatuses'] ?? null) ? $config['paymentStatuses'] : [];
        $override = $overrides[$externalId] ?? null;

        return is_string($override) ? BankPaymentStatus::tryFrom($override) : BankPaymentStatus::EXECUTED;
    }

    public function supportsPaymentStatusPoll(): bool
    {
        return true;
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
     * @return list<array<string, mixed>>
     */
    private function operationsForDate(mixed $config, string $dateKey): array
    {
        $operations = is_array($config['operations'] ?? null) ? $config['operations'] : [];

        return array_values(array_filter(
            $operations,
            static fn (mixed $operation): bool => is_array($operation) && ($operation['date'] ?? null) === $dateKey,
        ));
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function mapOperation(array $raw, ?string $defaultDate = null): BankOperationDto
    {
        $dateValue = $raw['date'] ?? $defaultDate ?? '1970-01-01';
        $operationId = isset($raw['operationId']) ? (string) $raw['operationId'] : '';

        return new BankOperationDto(
            $operationId,
            $this->parseDate($dateValue),
            isset($raw['amount']) ? (int) $raw['amount'] : 0,
            isset($raw['payerName']) ? (string) $raw['payerName'] : null,
            isset($raw['recipientName']) ? (string) $raw['recipientName'] : null,
            isset($raw['paymentPurpose']) ? (string) $raw['paymentPurpose'] : null,
            isset($raw['payerInn']) ? (string) $raw['payerInn'] : null,
            isset($raw['recipientInn']) ? (string) $raw['recipientInn'] : null,
            isset($raw['currency']) ? (string) $raw['currency'] : null,
        );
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
        file_put_contents(
            $path,
            json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    private function path(): string
    {
        if ($this->filePath !== '') {
            return $this->filePath;
        }

        return dirname(__DIR__, 2) . '/_output/bank-stub.json';
    }
}