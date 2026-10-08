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

namespace App\Tests\Unit\PaymentRequest\Stub;

use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Module\PaymentRequest\Domain\Enum\DecidedVia;
use App\Module\PaymentRequest\Domain\Service\ExternalApprovalServiceInterface;
use DateTimeImmutable;
use RuntimeException;

/**
 * Стаб сервиса внешнего согласования для unit-тестов контроллера: всегда
 * бросает настроенное исключение, чтобы проверить маппинг на HTTP-статусы.
 *
 * Успешные ветки не моделируются: `describe()` отдаёт граф «токен + заявка»,
 * `approve()/reject()` — сохранённую заявку, это покрывается API-сьютом.
 */
final class StubExternalApprovalService implements ExternalApprovalServiceInterface
{
    public ?\Throwable $describeException = null;
    public ?\Throwable $decideException = null;
    public int $calls = 0;
    public ?string $lastComment = null;

    public function describe(string $tokenValue, DateTimeImmutable $now): array
    {
        $this->calls++;

        throw $this->describeException
            ?? new RuntimeException('describe() is not expected in this test.');
    }

    public function approve(
        string $tokenValue,
        ?string $comment,
        DecidedVia $via,
        DateTimeImmutable $now,
        array $meta = [],
    ): PaymentRequest {
        $this->calls++;
        $this->lastComment = $comment;

        throw $this->decideException
            ?? new RuntimeException('approve() is not expected in this test.');
    }

    public function reject(
        string $tokenValue,
        ?string $comment,
        DecidedVia $via,
        DateTimeImmutable $now,
        array $meta = [],
    ): PaymentRequest {
        $this->calls++;
        $this->lastComment = $comment;

        throw $this->decideException
            ?? new RuntimeException('reject() is not expected in this test.');
    }
}
