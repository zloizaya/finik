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

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Deal\Domain\ValueObject\DealPaymentItem;
use App\Module\Deal\Domain\ValueObject\DealPaymentsResult;

use function array_map;

/**
 * Платежи сделки и итоги оплаты.
 *
 * @implements PresenterInterface<mixed>
 */
final readonly class DealPaymentsPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof DealPaymentsResult) {
            return [];
        }

        $summary = $value->summary;

        return [
            'items' => array_map($this->presentItem(...), $value->items),
            'summary' => [
                'currency' => $summary->currency,
                'total' => $summary->total,
                'paid' => $summary->paid,
                'remaining' => $summary->remaining,
                'overpaid' => $summary->overpaid,
                'progressPercent' => $summary->progressPercent,
                'paymentsCount' => $summary->paymentsCount,
                'missingRates' => $summary->missingRates,
            ],
        ];
    }

    private function presentItem(DealPaymentItem $item): array
    {
        return [
            'id' => $item->id,
            'paidAt' => $item->paidAt->format('Y-m-d'),
            'amount' => $item->amount,
            'currency' => $item->currency,
            'source' => $item->source,
            'method' => $item->method,
            'status' => $item->status,
            'invoiceId' => $item->invoiceId,
            'invoiceNumber' => $item->invoiceNumber,
            'transactionId' => $item->transactionId,
            'createdByName' => $item->createdByName,
            'createdByType' => $item->createdByType,
        ];
    }
}
