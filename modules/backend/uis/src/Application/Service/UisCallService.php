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

use App\Module\Uis\Domain\Entity\UisCallLog;
use App\Module\Uis\Domain\Enum\UisCallDirection;
use App\Module\Uis\Domain\Enum\UisCallStatus;
use App\Module\Uis\Domain\Exception\UisException;
use App\Module\Uis\Domain\Repository\UisCallLogRepositoryInterface;
use App\Module\Uis\Domain\ValueObject\UisCallWebhookData;
use App\Shared\Event\BusinessEvent;
use DateTimeImmutable;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;

use function bin2hex;
use function in_array;
use function is_array;
use function preg_replace;
use function random_bytes;
use function str_contains;
use function strlen;
use function substr;
use function trim;

final readonly class UisCallService implements UisCallServiceInterface
{
    public function __construct(
        private UisCallLogRepositoryInterface $calls,
        private UisClientInterface $client,
        private UisSettingsServiceInterface $settings,
        private UisWebhookMapper $mapper,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    public function handleWebhookEvent(array $payload): ?UisCallLog
    {
        $data = $this->mapper->map($payload);
        if ($data === null) {
            return null;
        }

        $log = $this->calls->findByExternalId($data->externalCallId);
        if ($log === null) {
            $log = new UisCallLog(
                externalCallId: $data->externalCallId,
                direction: $data->direction,
                status: $data->status,
                fromNumber: $data->fromNumber,
                toNumber: $data->toNumber,
                startedAt: $data->startedAt,
                endedAt: $data->endedAt,
                durationSeconds: $data->durationSeconds,
                recordingUrl: $data->recordingUrl,
                rawPayload: $data->rawPayload,
            );
        } else {
            $log->refresh(
                direction: $data->direction,
                status: $data->status,
                fromNumber: $data->fromNumber,
                toNumber: $data->toNumber,
                startedAt: $data->startedAt,
                endedAt: $data->endedAt,
                durationSeconds: $data->durationSeconds,
                recordingUrl: $data->recordingUrl,
                rawPayload: $data->rawPayload,
            );
        }

        $this->calls->save($log);

        $this->dispatchForWebhook($log, $data);

        return $log;
    }

    public function initiateCallback(
        string $fromExtension,
        string $toNumber,
        ?int $dealId = null,
        ?int $counterpartyId = null,
    ): UisCallLog {
        $extension = trim($fromExtension);
        if ($extension === '') {
            throw new InvalidArgumentException('Не задан внутренний номер сотрудника.');
        }

        $phone = $this->normalizePhone($toNumber);
        if ($phone === null) {
            throw new InvalidArgumentException('Некорректный номер телефона.');
        }

        $employee = str_contains($extension, '/') ? $extension : 'sip/' . $extension;
        $startedAt = new DateTimeImmutable();

        try {
            $result = $this->client->startEmployeeCall($employee, $phone);
        } catch (UisException $exception) {
            $this->saveFailedCallback($extension, $phone, $dealId, $counterpartyId, $startedAt, $exception);

            throw $exception;
        }

        $externalCallId = $this->extractCallId($result) ?? 'local-' . bin2hex(random_bytes(12));
        $log = new UisCallLog(
            externalCallId: $externalCallId,
            direction: UisCallDirection::OUTBOUND,
            status: UisCallStatus::RINGING,
            fromNumber: $extension,
            toNumber: $phone,
            startedAt: $startedAt,
            counterpartyId: $counterpartyId,
            dealId: $dealId,
            employeeUserId: $this->settings->findUserIdByExtension($extension),
            rawPayload: null,
        );
        $this->calls->save($log);

        $this->dispatcher->dispatch(new BusinessEvent(
            BusinessEvent::UIS_CALL_STARTED,
            [
                'callLogId' => (int) $log->getId(),
                'externalCallId' => $log->getExternalCallId(),
                'direction' => $log->getDirection()->value,
                'fromNumber' => $log->getFromNumber(),
                'toNumber' => $log->getToNumber(),
                'counterpartyId' => $log->getCounterpartyId(),
                'contactId' => $log->getContactId(),
                'dealId' => $log->getDealId(),
            ],
            'uis-call:' . $externalCallId . ':started',
        ));

        return $log;
    }

    private function dispatchForWebhook(UisCallLog $log, UisCallWebhookData $data): void
    {
        $terminal = in_array(
            $data->status,
            [UisCallStatus::COMPLETED, UisCallStatus::MISSED, UisCallStatus::FAILED],
            true,
        );

        $this->dispatcher->dispatch(new BusinessEvent(
            $terminal ? BusinessEvent::UIS_CALL_ENDED : BusinessEvent::UIS_CALL_STARTED,
            [
                'callLogId' => (int) $log->getId(),
                'externalCallId' => $log->getExternalCallId(),
                'direction' => $log->getDirection()->value,
                'status' => $log->getStatus()->value,
                'fromNumber' => $log->getFromNumber(),
                'toNumber' => $log->getToNumber(),
                'durationSeconds' => $log->getDurationSeconds(),
                'recordingUrl' => $log->getRecordingUrl(),
                'counterpartyId' => $log->getCounterpartyId(),
                'contactId' => $log->getContactId(),
                'dealId' => $log->getDealId(),
            ],
            'uis-call:' . $log->getExternalCallId() . ':' . $log->getStatus()->value,
        ));

        if ($log->getRecordingUrl() !== null && str_contains($data->eventName, 'record')) {
            $this->dispatcher->dispatch(new BusinessEvent(
                BusinessEvent::UIS_RECORDING_READY,
                [
                    'callLogId' => (int) $log->getId(),
                    'externalCallId' => $log->getExternalCallId(),
                    'recordingUrl' => $log->getRecordingUrl(),
                    'counterpartyId' => $log->getCounterpartyId(),
                    'dealId' => $log->getDealId(),
                ],
                'uis-call:' . $log->getExternalCallId() . ':recording',
            ));
        }
    }

    private function saveFailedCallback(
        string $extension,
        string $phone,
        ?int $dealId,
        ?int $counterpartyId,
        DateTimeImmutable $startedAt,
        UisException $exception,
    ): void {
        $externalCallId = 'failed-' . bin2hex(random_bytes(12));
        $log = new UisCallLog(
            externalCallId: $externalCallId,
            direction: UisCallDirection::OUTBOUND,
            status: UisCallStatus::FAILED,
            fromNumber: $extension,
            toNumber: $phone,
            startedAt: $startedAt,
            endedAt: new DateTimeImmutable(),
            counterpartyId: $counterpartyId,
            dealId: $dealId,
            employeeUserId: $this->settings->findUserIdByExtension($extension),
            rawPayload: ['error' => $exception->getMessage()],
        );
        $this->calls->save($log);
    }

    /**
     * @param array<array-key, mixed> $result
     */
    private function extractCallId(array $result): ?string
    {
        foreach (['call_session_id', 'call_id', 'session_id', 'uuid', 'id'] as $key) {
            $value = $result[$key] ?? null;
            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        $nested = $result['result'] ?? null;
        if (is_array($nested)) {
            return $this->extractCallId($nested);
        }

        return null;
    }

    private function normalizePhone(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits === null || $digits === '') {
            return null;
        }

        $length = strlen($digits);
        if ($length === 11 && $digits[0] === '8') {
            return '+7' . substr($digits, 1);
        }
        if ($length === 11 && $digits[0] === '7') {
            return '+' . $digits;
        }
        if ($length === 10) {
            return '+7' . $digits;
        }

        return $length >= 10 ? '+' . $digits : null;
    }
}
