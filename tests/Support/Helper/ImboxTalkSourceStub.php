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

use App\Module\Imbox\Application\Service\ImboxTalkSourceInterface;
use App\Module\Imbox\Domain\Enum\ImboxChannel;
use App\Module\Imbox\Domain\Enum\MessageDirection;
use App\Module\Imbox\Domain\Enum\MessageSenderType;
use App\Module\Imbox\Domain\Exception\ImboxAmoOAuthException;
use App\Module\Imbox\Domain\ValueObject\ImboxMessageData;
use App\Module\Imbox\Domain\ValueObject\ImboxTalkData;
use DateTimeImmutable;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function json_decode;
use function json_encode;
use function mkdir;
use function unlink;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Заглушка источника бесед amoCRM для функциональных тестов.
 *
 * Серверная копия в APP_ENV=test читает конфиг из
 * tests/_output/imbox-stub.json, а Cest-ы пишут его через {@see self::configure()}.
 */
final class ImboxTalkSourceStub implements ImboxTalkSourceInterface
{
    public function __construct(
        private readonly string $filePath = '',
    ) {
    }

    public function fetchTalks(?DateTimeImmutable $since = null): array
    {
        $config = $this->load();
        $this->throwIfConfigured($config);
        $talks = [];

        foreach (is_array($config['talks'] ?? null) ? $config['talks'] : [] as $talk) {
            if (!is_array($talk)) {
                continue;
            }

            $updatedAt = $this->date($talk['updatedAt'] ?? null);
            if ($since !== null && $updatedAt !== null && $updatedAt < $since) {
                continue;
            }

            $talks[] = new ImboxTalkData(
                externalId: (string) ($talk['id'] ?? ''),
                channel: ImboxChannel::fromApi(is_string($talk['channel'] ?? null) ? $talk['channel'] : null),
                subject: (string) ($talk['subject'] ?? ''),
                contactExternalId: $this->stringOrNull($talk['contactId'] ?? null),
                entityType: $this->stringOrNull($talk['entityType'] ?? null),
                entityId: $this->stringOrNull($talk['entityId'] ?? null),
                isInWork: ($talk['isInWork'] ?? true) !== false,
                isRead: ($talk['isRead'] ?? true) !== false,
                updatedAt: $updatedAt,
                raw: $talk,
            );
        }

        return $talks;
    }

    public function fetchMessages(string $externalTalkId, ?DateTimeImmutable $since = null): array
    {
        $config = $this->load();
        $this->throwIfConfigured($config);
        $messages = [];

        foreach (is_array($config['messages'] ?? null) ? $config['messages'] : [] as $message) {
            if (!is_array($message) || (string) ($message['talkId'] ?? '') !== $externalTalkId) {
                continue;
            }

            $createdAt = $this->date($message['createdAt'] ?? null) ?? new DateTimeImmutable();
            if ($since !== null && $createdAt < $since) {
                continue;
            }

            $direction = MessageDirection::fromApi(is_string($message['direction'] ?? null) ? $message['direction'] : null);
            $authorType = $this->stringOrNull($message['authorType'] ?? null);
            $messages[] = new ImboxMessageData(
                externalId: (string) ($message['id'] ?? ''),
                direction: $direction,
                senderType: MessageSenderType::fromApi($authorType, null),
                text: $this->stringOrNull($message['text'] ?? null),
                senderName: $this->stringOrNull($message['senderName'] ?? null),
                senderAvatarUrl: null,
                mediaUrl: $this->stringOrNull($message['mediaUrl'] ?? null),
                mediaType: $this->stringOrNull($message['mediaType'] ?? null),
                mediaMetadata: null,
                deliveryStatus: 'delivered',
                createdAt: $createdAt,
                rawPayload: $message,
                authorExternalId: $this->stringOrNull($message['authorId'] ?? null),
                authorType: $authorType,
                authorPhone: $this->stringOrNull($message['authorPhone'] ?? null),
                authorEmail: $this->stringOrNull($message['authorEmail'] ?? null),
            );
        }

        return $messages;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function throwIfConfigured(array $config): void
    {
        $error = $config['error'] ?? null;
        if ($error === 'scope') {
            throw ImboxAmoOAuthException::scopeMissing();
        }
        if ($error === 'oauth') {
            throw ImboxAmoOAuthException::required('Тестовая ошибка OAuth.');
        }
        if ($error === 'tariff') {
            throw ImboxAmoOAuthException::tariffUnavailable();
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function configure(array $config): void
    {
        $path = (new self())->path();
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
        $path = (new self())->path();
        if (is_file($path)) {
            unlink($path);
        }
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
        return $this->filePath !== ''
            ? $this->filePath
            : dirname(__DIR__, 2) . '/_output/imbox-stub.json';
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
