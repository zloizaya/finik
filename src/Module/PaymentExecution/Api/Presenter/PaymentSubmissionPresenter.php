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

namespace App\Module\PaymentExecution\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\PaymentExecution\Domain\Entity\PaymentSubmission;

use function json_decode;

/**
 * @implements PresenterInterface<PaymentSubmission>
 */
final readonly class PaymentSubmissionPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof PaymentSubmission) {
            return [];
        }

        $payload = $value->getPayload();
        $decoded = $payload === null ? null : json_decode($payload, true);

        return [
            'id' => (string) $value->getId(),
            'paymentRequestId' => $value->getPaymentRequestId(),
            'channel' => $value->getChannel(),
            'status' => $value->getStatusValue(),
            'statusLabel' => $value->getStatus()->label(),
            'externalId' => $value->getExternalId(),
            'exportId' => $value->getExportId(),
            'message' => $value->getMessage(),
            'payload' => is_array($decoded) ? $decoded : null,
            'createdBy' => (string) $value->getCreatedBy(),
            'createdAt' => $value->getCreatedAt()?->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
