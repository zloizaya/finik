<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Application\Service;

use App\Module\Imbox\Domain\Enum\ImboxChannel;
use DateTimeImmutable;
use Throwable;

use function intdiv;
use function is_int;
use function is_numeric;
use function is_string;
use function strtolower;
use function trim;

final class WazzupMapper
{
    public static function channelFromChatType(?string $chatType): ImboxChannel
    {
        return ImboxChannel::fromApi(strtolower(trim((string) $chatType)));
    }

    public static function chatTypeOrGroup(string $chatType): string
    {
        return strtolower(trim($chatType)) !== '' ? strtolower(trim($chatType)) : 'whatsapp';
    }

    public static function mediaType(string $type): ?string
    {
        return match (strtolower(trim($type))) {
            'image' => 'image',
            'video' => 'video',
            'audio' => 'audio',
            'document' => 'file',
            'geo' => 'location',
            'vcard' => 'contact',
            default => null,
        };
    }

    public static function mediaLabel(?string $mediaType): string
    {
        return match ($mediaType) {
            'image' => '[изображение]',
            'video' => '[видео]',
            'audio' => '[аудио]',
            'file' => '[файл]',
            'location' => '[геолокация]',
            'contact' => '[контакт]',
            default => '[сообщение]',
        };
    }

    public static function deliveryStatus(?string $status): ?string
    {
        $normalized = strtolower(trim((string) $status));
        return match ($normalized) {
            'sent', 'delivered', 'read', 'error', 'edited' => $normalized,
            'failed' => 'error',
            default => null,
        };
    }

    public static function parseDateTime(mixed $value): DateTimeImmutable
    {
        if (is_int($value) || is_numeric($value)) {
            $number = (int) $value;
            if ($number > 9999999999) {
                $number = intdiv($number, 1000);
            }
            try {
                return new DateTimeImmutable('@' . $number);
            } catch (Throwable) {
                return new DateTimeImmutable();
            }
        }
        if (is_string($value) && trim($value) !== '') {
            try {
                return new DateTimeImmutable(trim($value));
            } catch (Throwable) {
                return new DateTimeImmutable();
            }
        }

        return new DateTimeImmutable();
    }

    public static function conversationExternalId(string $channelId, string $chatId): string
    {
        return $channelId . ':' . $chatId;
    }

    public static function stringOrNull(mixed $value): ?string
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            return $trimmed === '' ? null : $trimmed;
        }
        if (is_int($value)) {
            return (string) $value;
        }

        return null;
    }
}
