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

namespace App\Module\Uis\Application\Service;

use App\Module\Uis\Domain\Enum\UisCallDirection;
use App\Module\Uis\Domain\Enum\UisCallStatus;
use App\Module\Uis\Domain\ValueObject\UisCallWebhookData;
use DateTimeImmutable;
use Throwable;

use function array_key_exists;
use function array_replace;
use function in_array;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function str_contains;
use function strtolower;
use function trim;

/**
 * Приводит произвольный JSON webhook UIS к доменному событию.
 *
 * UIS позволяет настраивать шаблон уведомления, поэтому mapper терпим к
 * вложенности и разным именам полей; исходный payload сохраняется целиком.
 */
final readonly class UisWebhookMapper
{
    /**
     * @param array<array-key, mixed> $payload
     */
    public function map(array $payload): ?UisCallWebhookData
    {
        $data = $payload;
        foreach (['call', 'data', 'result'] as $nestedKey) {
            $nested = $payload[$nestedKey] ?? null;
            if (is_array($nested)) {
                $data = array_replace($nested, $data);
            }
        }

        $externalCallId = $this->string($data, ['call_session_id', 'call_id', 'session_id', 'uuid', 'id']);
        if ($externalCallId === null) {
            return null;
        }

        $event = strtolower($this->string($data, ['event', 'event_name', 'event_type', 'type']) ?? '');
        $direction = UisCallDirection::fromApi($this->string($data, ['direction', 'call_direction']));
        $status = $this->status($event, $this->string($data, ['status', 'call_status', 'state']));

        $startedAt = $this->date($data, ['started_at', 'start_time', 'start', 'call_started_at']);
        $endedAt = $this->date($data, ['ended_at', 'end_time', 'end', 'call_ended_at']);

        $duration = $this->int($data, ['duration_seconds', 'duration', 'talk_duration', 'call_duration']);
        if ($duration === 0 && $startedAt !== null && $endedAt !== null) {
            $duration = max(0, $endedAt->getTimestamp() - $startedAt->getTimestamp());
        }

        return new UisCallWebhookData(
            eventName: $event,
            externalCallId: $externalCallId,
            direction: $direction,
            status: $status,
            fromNumber: $this->string($data, ['from_number', 'from', 'caller', 'caller_number', 'phone']),
            toNumber: $this->string($data, ['to_number', 'to', 'callee', 'callee_number', 'employee_number']),
            startedAt: $startedAt,
            endedAt: $endedAt,
            durationSeconds: $duration,
            recordingUrl: $this->string($data, ['recording_url', 'record_url', 'record', 'records_url']),
            rawPayload: $payload,
        );
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $keys
     */
    private function string(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];
            if (is_string($value)) {
                $trimmed = trim($value);
                if ($trimmed !== '') {
                    return $trimmed;
                }
            }
            if (is_int($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $keys
     */
    private function int(array $data, array $keys): int
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];
            if (is_int($value)) {
                return max(0, $value);
            }
            if (is_numeric($value)) {
                return max(0, (int) $value);
            }
        }

        return 0;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $keys
     */
    private function date(array $data, array $keys): ?DateTimeImmutable
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];
            if (is_numeric($value)) {
                return (new DateTimeImmutable())->setTimestamp((int) $value);
            }
            if (!is_string($value) || trim($value) === '') {
                continue;
            }

            try {
                return new DateTimeImmutable($value);
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    private function status(string $event, ?string $rawStatus): UisCallStatus
    {
        if ($event !== '') {
            if (str_contains($event, 'missed') || str_contains($event, 'no_answer')) {
                return UisCallStatus::MISSED;
            }
            if (str_contains($event, 'fail') || str_contains($event, 'error')) {
                return UisCallStatus::FAILED;
            }
            if (str_contains($event, 'answer') || str_contains($event, 'connect')) {
                return UisCallStatus::ANSWERED;
            }
            if (
                str_contains($event, 'end')
                || str_contains($event, 'complete')
                || str_contains($event, 'finish')
                || str_contains($event, 'hangup')
            ) {
                return UisCallStatus::COMPLETED;
            }
            if (str_contains($event, 'start') || str_contains($event, 'ring')) {
                return UisCallStatus::RINGING;
            }
        }

        return UisCallStatus::fromApi($rawStatus);
    }
}
