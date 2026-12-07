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

namespace App\Module\Imbox\Infrastructure\Amo;

use AmoCRM\Exceptions\AmoCRMApiException;
use App\Module\Imbox\Application\Service\ImboxAmoOAuthServiceInterface;
use App\Module\Imbox\Application\Service\ImboxTalkSourceInterface;
use App\Module\Imbox\Domain\Enum\ImboxChannel;
use App\Module\Imbox\Domain\Enum\MessageDirection;
use App\Module\Imbox\Domain\Enum\MessageSenderType;
use App\Module\Imbox\Domain\Exception\ImboxAmoOAuthException;
use App\Module\Imbox\Domain\Exception\ImboxException;
use App\Module\Imbox\Domain\Service\ImboxAmoReadApiFactoryInterface;
use App\Module\Imbox\Domain\ValueObject\ImboxMessageData;
use App\Module\Imbox\Domain\ValueObject\ImboxTalkData;
use DateTimeImmutable;
use Throwable;

use function is_array;
use function is_numeric;
use function is_string;
use function preg_match;
use function str_contains;
use function strtolower;
use function trim;

final readonly class AmoImboxTalkSource implements ImboxTalkSourceInterface
{
    private const PAGE_LIMIT = 250;

    public function __construct(
        private ImboxAmoReadApiFactoryInterface $apiFactory,
        private ImboxAmoOAuthServiceInterface $oauth,
    ) {}

    public function fetchTalks(?DateTimeImmutable $since = null): array
    {
        $talks = [];
        $page = 1;

        try {
            $api = $this->apiFactory->create();

            do {
                $result = $api->fetchTalks($page, self::PAGE_LIMIT);
                foreach ($result->items as $talk) {
                    $mapped = $this->mapTalk($talk);
                    if ($mapped === null) {
                        continue;
                    }
                    if ($since !== null && $mapped->updatedAt !== null && $mapped->updatedAt < $since) {
                        continue;
                    }
                    $talks[] = $mapped;
                }

                ++$page;
            } while ($result->hasNext && $page <= 100);
        } catch (ImboxException $exception) {
            throw $exception;
        } catch (AmoCRMApiException $exception) {
            throw $this->mapApiException($exception);
        } catch (Throwable $exception) {
            throw ImboxException::syncFailed($exception->getMessage());
        }

        return $talks;
    }

    public function fetchMessages(string $externalTalkId, ?DateTimeImmutable $since = null): array
    {
        if (!is_numeric($externalTalkId)) {
            return [];
        }

        $messages = [];
        $page = 1;

        try {
            $api = $this->apiFactory->create();

            do {
                $result = $api->fetchTalkMessages(
                    (int) $externalTalkId,
                    $page,
                    self::PAGE_LIMIT,
                    $since?->getTimestamp(),
                );
                foreach ($result->items as $raw) {
                    $mapped = $this->mapMessage($raw);
                    if ($mapped !== null) {
                        $messages[] = $mapped;
                    }
                }

                ++$page;
            } while ($result->hasNext && $page <= 200);
        } catch (ImboxException $exception) {
            throw $exception;
        } catch (AmoCRMApiException $exception) {
            throw $this->mapApiException($exception);
        } catch (Throwable $exception) {
            throw ImboxException::syncFailed($exception->getMessage());
        }

        usort(
            $messages,
            static fn(ImboxMessageData $left, ImboxMessageData $right): int =>
                $left->createdAt <=> $right->createdAt,
        );

        return $messages;
    }

    private function mapApiException(AmoCRMApiException $exception): ImboxException
    {
        $code = $exception->getErrorCode();
        $text = strtolower(trim(
            $exception->getMessage() . ' ' . $exception->getDescription() . ' ' . $exception->getTitle(),
        ));

        if ($code === 401) {
            $this->oauth->markInvalid('amoCRM отклонил OAuth access token (401).');

            return ImboxAmoOAuthException::required('amoCRM отклонил OAuth access token (401).');
        }

        if ($code === 403) {
            if (preg_match('/(тариф|tariff|plan|недоступ)/u', $text) === 1) {
                return ImboxAmoOAuthException::tariffUnavailable();
            }
            if (str_contains($text, 'scope') || str_contains($text, 'chat') || str_contains($text, 'доступ')) {
                // 403 Invalid scope означает, что сохранённый scope устарел или
                // отозван: сохраняем это состояние, чтобы статус в UI не врал.
                $this->oauth->markScopeMissing(
                    'amoCRM отклонил OAuth scope external_chat_history (403 Invalid scope). '
                    . 'Авторизуйте интеграцию заново.',
                );

                return ImboxAmoOAuthException::scopeMissing();
            }

            return ImboxAmoOAuthException::required('amoCRM запретил доступ к истории чатов (403).');
        }

        return ImboxException::syncFailed(
            'amoCRM API вернул ошибку ' . $code . ($text === '' ? '.' : ': ' . $text),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function mapTalk(array $raw): ?ImboxTalkData
    {
        $id = $this->stringValue($raw['talk_id'] ?? $raw['id'] ?? null);
        if ($id === null) {
            return null;
        }

        $origin = $this->stringValue($raw['origin'] ?? null) ?? '';
        $contactId = $this->stringValue($raw['contact_id'] ?? null);
        $entityType = $this->stringValue($raw['entity_type'] ?? null);
        $entityId = $this->stringValue($raw['entity_id'] ?? null);

        return new ImboxTalkData(
            externalId: $id,
            channel: ImboxChannel::fromApi($origin),
            subject: $origin,
            contactExternalId: $contactId,
            entityType: $entityType,
            entityId: $entityId,
            isInWork: $this->boolValue($raw['is_in_work'] ?? null),
            isRead: $this->boolValue($raw['is_read'] ?? null),
            updatedAt: $this->dateValue($raw['updated_at'] ?? null),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function mapMessage(array $raw): ?ImboxMessageData
    {
        $id = $this->stringValue($raw['talk_id'] ?? $raw['id'] ?? null);
        if ($id === null) {
            return null;
        }

        $author = $this->arrayOrNull($raw['author'] ?? null) ?? [];
        $attachment = $this->arrayOrNull($raw['attachment'] ?? null);
        $authorUserId = $author['user_id'] ?? null;
        $authorUserId = is_numeric($authorUserId) ? (int) $authorUserId : null;

        return new ImboxMessageData(
            externalId: $id,
            direction: MessageDirection::fromApi($this->stringValue($raw['type'] ?? null)),
            senderType: MessageSenderType::fromApi($this->stringValue($author['type'] ?? null), $authorUserId),
            text: $this->stringValue($raw['text'] ?? null),
            senderName: $this->stringValue($author['name'] ?? null),
            senderAvatarUrl: $this->stringValue($author['avatar_url'] ?? null),
            mediaUrl: $attachment === null ? null : $this->stringValue($attachment['link'] ?? null),
            mediaType: $attachment === null ? null : $this->mapMediaType($this->stringValue($attachment['type'] ?? null)),
            mediaMetadata: $attachment,
            deliveryStatus: $this->stringValue($raw['delivery_status'] ?? null),
            createdAt: $this->dateValue($raw['created_at'] ?? null) ?? new DateTimeImmutable(),
            rawPayload: $raw,
            authorExternalId: $this->stringValue($author['id'] ?? null),
            authorType: $this->stringValue($author['type'] ?? null),
            authorPhone: $this->stringValue($author['phone'] ?? null),
            authorEmail: $this->stringValue($author['email'] ?? null),
        );
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function arrayOrNull(mixed $value): ?array
    {
        return is_array($value) ? $value : null;
    }

    private function mapMediaType(?string $type): ?string
    {
        return match (strtolower(trim((string) $type))) {
            'picture' => 'image',
            'voice' => 'audio',
            'file', 'video', 'audio', 'sticker', 'location', 'contact', 'image' => strtolower(trim((string) $type)),
            default => null,
        };
    }

    private function stringValue(mixed $value): ?string
    {
        if (is_string($value)) {
            $value = trim($value);

            return $value === '' ? null : $value;
        }

        if (is_numeric($value)) {
            return (string) $value;
        }

        return null;
    }

    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return $value === 1 || $value === '1';
    }

    private function dateValue(mixed $value): ?DateTimeImmutable
    {
        if (is_numeric($value)) {
            $timestamp = (int) $value;
            if ($timestamp <= 0) {
                return null;
            }

            return (new DateTimeImmutable())->setTimestamp($timestamp);
        }

        if (is_string($value) && trim($value) !== '') {
            try {
                return new DateTimeImmutable($value);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }
}
