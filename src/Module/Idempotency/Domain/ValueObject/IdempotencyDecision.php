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

namespace App\Module\Idempotency\Domain\ValueObject;

use App\Module\Idempotency\Domain\Entity\IdempotencyKey;
use App\Module\Idempotency\Domain\Enum\IdempotencyOutcome;

/**
 * Решение по `Idempotency-Key`, принятое сервисом до выполнения контроллера.
 */
final readonly class IdempotencyDecision
{
    private function __construct(
        private IdempotencyOutcome $outcome,
        private IdempotencyKey|null $record = null,
        private string $message = '',
    ) {}

    /**
     * Запрос выполняется; запись ключа уже создана — её нужно дополнить ответом.
     */
    public static function proceed(IdempotencyKey $record): self
    {
        return new self(IdempotencyOutcome::Proceed, $record);
    }

    /**
     * Повтор: отдать сохранённый ответ.
     */
    public static function replay(IdempotencyKey $record): self
    {
        return new self(IdempotencyOutcome::Replay, $record);
    }

    public static function conflict(string $message): self
    {
        return new self(IdempotencyOutcome::Conflict, null, $message);
    }

    public function getOutcome(): IdempotencyOutcome
    {
        return $this->outcome;
    }

    public function isProceed(): bool
    {
        return $this->outcome === IdempotencyOutcome::Proceed;
    }

    public function isReplay(): bool
    {
        return $this->outcome === IdempotencyOutcome::Replay;
    }

    public function isConflict(): bool
    {
        return $this->outcome === IdempotencyOutcome::Conflict;
    }

    public function getRecord(): IdempotencyKey
    {
        if ($this->record === null) {
            throw new \LogicException('Decision has no record.');
        }

        return $this->record;
    }

    public function getMessage(): string
    {
        return $this->message;
    }
}
