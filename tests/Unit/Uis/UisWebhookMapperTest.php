<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Tests\Unit\Uis;

use App\Module\Uis\Application\Service\UisWebhookMapper;
use App\Module\Uis\Domain\Entity\UisCallLog;
use App\Module\Uis\Domain\Enum\UisCallDirection;
use App\Module\Uis\Domain\Enum\UisCallStatus;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class UisWebhookMapperTest extends Unit
{
    public function testMapsCompletedCallWithNestedPayload(): void
    {
        $mapper = new UisWebhookMapper();

        $data = $mapper->map([
            'event' => 'call.completed',
            'call' => [
                'call_session_id' => 'session-1',
                'direction' => 'in',
                'from_number' => '+79991234567',
                'to_number' => '1001',
                'started_at' => '2026-12-15T10:00:00+00:00',
                'ended_at' => '2026-12-15T10:02:30+00:00',
                'duration_seconds' => 150,
                'recording_url' => 'https://records.example.test/session-1.mp3',
            ],
        ]);

        $this->assertNotNull($data);
        $this->assertSame('session-1', $data->externalCallId);
        $this->assertSame(UisCallDirection::INBOUND, $data->direction);
        $this->assertSame(UisCallStatus::COMPLETED, $data->status);
        $this->assertSame('+79991234567', $data->fromNumber);
        $this->assertSame('1001', $data->toNumber);
        $this->assertSame(150, $data->durationSeconds);
        $this->assertSame('call.completed', $data->eventName);
    }

    public function testEventStatusOverridesUnknownRawStatus(): void
    {
        $mapper = new UisWebhookMapper();

        $missed = $mapper->map([
            'call_id' => 'session-2',
            'event' => 'call.missed',
        ]);
        $this->assertNotNull($missed);
        $this->assertSame(UisCallStatus::MISSED, $missed->status);

        $answered = $mapper->map([
            'call_id' => 'session-3',
            'event_type' => 'call.answered',
        ]);
        $this->assertNotNull($answered);
        $this->assertSame(UisCallStatus::ANSWERED, $answered->status);
    }

    public function testPayloadWithoutCallIdIsIgnored(): void
    {
        $mapper = new UisWebhookMapper();

        $this->assertNull($mapper->map(['event' => 'call.completed']));
    }

    public function testDurationFallsBackToDateDifference(): void
    {
        $mapper = new UisWebhookMapper();

        $data = $mapper->map([
            'call_id' => 'session-4',
            'started_at' => '2026-12-15T10:00:00+00:00',
            'ended_at' => '2026-12-15T10:01:10+00:00',
        ]);

        $this->assertNotNull($data);
        $this->assertSame(70, $data->durationSeconds);
        $this->assertInstanceOf(DateTimeImmutable::class, $data->startedAt);
        $this->assertInstanceOf(DateTimeImmutable::class, $data->endedAt);
    }

    public function testCallLogRefreshKeepsStartedAtAndRecording(): void
    {
        $log = new UisCallLog(
            externalCallId: 'session-5',
            direction: UisCallDirection::INBOUND,
            status: UisCallStatus::RINGING,
            startedAt: new DateTimeImmutable('2026-12-15T10:00:00+00:00'),
            recordingUrl: 'https://records.example.test/session-5.mp3',
        );

        $log->refresh(
            direction: UisCallDirection::INBOUND,
            status: UisCallStatus::COMPLETED,
            fromNumber: '+79991234567',
            toNumber: '1001',
            startedAt: null,
            endedAt: new DateTimeImmutable('2026-12-15T10:02:00+00:00'),
            durationSeconds: 120,
            recordingUrl: null,
            rawPayload: ['event' => 'call.completed'],
        );

        $this->assertSame(UisCallStatus::COMPLETED, $log->getStatus());
        $this->assertSame(120, $log->getDurationSeconds());
        $this->assertSame('https://records.example.test/session-5.mp3', $log->getRecordingUrl());
        $this->assertSame('+79991234567', $log->getFromNumber());
    }
}
