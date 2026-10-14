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

namespace App\Module\PaymentExecution\Domain\Service;

use App\Module\PaymentExecution\Domain\Exception\PaymentChannelNotFoundException;
use App\Module\PaymentExecution\Domain\Exception\PaymentExecutionInvalidOrderException;

/**
 * Реестр каналов передачи платежей (этап P3).
 *
 * Каналы регистрируются в DI (`config/common/di/modules.php`) variadic-ом:
 * `new PaymentChannelRegistry($fileChannel, $bankChannel, $webhookChannel)`.
 */
final class PaymentChannelRegistry
{
    /** @var array<string, PaymentChannelInterface> */
    private array $channels = [];

    public function __construct(PaymentChannelInterface ...$channels)
    {
        foreach ($channels as $channel) {
            $this->channels[$channel->getCode()] = $channel;
        }
    }

    /**
     * @throws PaymentChannelNotFoundException
     */
    public function get(string $code): PaymentChannelInterface
    {
        $channel = $this->channels[$code] ?? null;
        if ($channel === null) {
            throw PaymentChannelNotFoundException::withCode($code);
        }

        return $channel;
    }

    public function has(string $code): bool
    {
        return isset($this->channels[$code]);
    }

    /**
     * Список каналов для API/фронтенда (грид «Канал передачи»).
     *
     * @return list<array{code: string, displayName: string, supportsStatusPoll: bool}>
     */
    public function list(): array
    {
        $result = [];
        foreach ($this->channels as $channel) {
            $result[] = [
                'code' => $channel->getCode(),
                'displayName' => $channel->getDisplayName(),
                'supportsStatusPoll' => $channel->supportsStatusPoll(),
            ];
        }

        return $result;
    }

    /**
     * Все коды каналов (для валидации `payment.execution.default_channel`).
     *
     * @return list<string>
     */
    public function codes(): array
    {
        return array_keys($this->channels);
    }

    /**
     * @throws PaymentExecutionInvalidOrderException если канала нет
     */
    public function assertKnown(string $code): void
    {
        if (!$this->has($code)) {
            throw PaymentExecutionInvalidOrderException::unknownChannel($code);
        }
    }
}
