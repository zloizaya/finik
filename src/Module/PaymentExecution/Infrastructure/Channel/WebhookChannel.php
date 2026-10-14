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

namespace App\Module\PaymentExecution\Infrastructure\Channel;

use App\Module\PaymentExecution\Domain\Enum\PaymentStatus;
use App\Module\PaymentExecution\Domain\Service\PaymentChannelInterface;
use App\Module\PaymentExecution\Domain\ValueObject\PaymentOrder;
use App\Module\PaymentExecution\Domain\ValueObject\PaymentSubmissionResult;

use function sprintf;

/**
 * Канал `webhook`: платёж «передан» (например, выгружен в банк другим
 * способом или отправлен по e-mail в банк), а статус придёт только из
 * банка через `POST /bank/webhook/{provider}/{secret}`.
 *
 * Финik не вызывает банк и не опрашивает статус — `supportsStatusPoll=false`.
 * Начальное состояние — `pending_signature` (банк ещё не принял распоряжение).
 * `externalId` — платёжная ссылка (`FINIK-{number}`), которую банк вернёт в
 * webhook'е для корреляции.
 */
final class WebhookChannel implements PaymentChannelInterface
{
    private const CODE = 'webhook';
    private const DISPLAY_NAME = 'Webhook банка';

    public function getCode(): string
    {
        return self::CODE;
    }

    public function getDisplayName(): string
    {
        return self::DISPLAY_NAME;
    }

    public function submit(PaymentOrder $order): PaymentSubmissionResult
    {
        return new PaymentSubmissionResult(
            status: PaymentStatus::PENDING_SIGNATURE,
            externalId: sprintf('FINIK-%s', $order->number),
            exportId: null,
            message: 'Платёж передан: ждём статус от банка через webhook.',
            payload: [],
        );
    }

    public function pollStatus(string $externalId): ?PaymentStatus
    {
        return null;
    }

    public function supportsStatusPoll(): bool
    {
        return false;
    }
}
