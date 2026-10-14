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

use App\Module\Job\OneC\Domain\Dto\OneCPaymentOrder;
use App\Module\Job\OneC\Infrastructure\File\OneCClientBankExchangeFormatter;
use App\Module\PaymentExecution\Domain\Enum\PaymentStatus;
use App\Module\PaymentExecution\Domain\Service\PaymentChannelInterface;
use App\Module\PaymentExecution\Domain\ValueObject\PaymentOrder;
use App\Module\PaymentExecution\Domain\ValueObject\PaymentSubmissionResult;

use function sprintf;

/**
 * Канал `file_1c`: генерирует файл «Клиент-Банк», который пользователь
 * скачивает (`GET /payment-exports/{id}`) и загружает в интернет-банк или
 * 1С самостоятельно.
 *
 * Финik не получает обратной связи от банка, поэтому результат сразу `sent`,
 * а опрос статусов не поддерживается. Содержимое файла возвращается в
 * `payload['content']` — Application-сервис сохраняет его в `PaymentExport`
 * (канал не знает о сущностях и остаётся чистым форматтером).
 */
final class FileExportChannel implements PaymentChannelInterface
{
    private const CODE = 'file_1c';
    private const DISPLAY_NAME = 'Файл 1С (Клиент-Банк)';

    public function __construct(
        private readonly OneCClientBankExchangeFormatter $formatter,
    ) {
    }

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
        $document = $this->formatter->format(
            [$this->toOneCOrder($order)],
            sender: $order->payerName,
            receiver: $order->recipientBankName,
            createdAt: $order->date,
        );

        $fileName = sprintf('payment_%s_%s.txt', $order->number, $order->date->format('Ymd'));

        return new PaymentSubmissionResult(
            status: PaymentStatus::SENT,
            externalId: null,
            exportId: null,
            message: 'Файл «Клиент-Банк» сформирован — скачайте его и загрузите в банк.',
            payload: [
                'fileName' => $fileName,
                'content' => $document,
            ],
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

    private function toOneCOrder(PaymentOrder $order): OneCPaymentOrder
    {
        return new OneCPaymentOrder(
            number: $order->number,
            date: $order->date,
            amountKopecks: $order->amountKopecks,
            payerAccount: $order->payerAccount,
            payerName: $order->payerName,
            payerInn: $order->payerInn,
            payerKpp: $order->payerKpp,
            payerBankName: $order->payerBankName,
            payerBik: $order->payerBik,
            payerCorrAccount: $order->payerCorrAccount,
            recipientAccount: $order->recipientAccount,
            recipientName: $order->recipientName,
            recipientInn: $order->recipientInn,
            recipientKpp: $order->recipientKpp,
            recipientBankName: $order->recipientBankName,
            recipientBik: $order->recipientBik,
            recipientCorrAccount: $order->recipientCorrAccount,
            purpose: $order->purpose,
            priority: $order->priority,
            vatRate: $order->vatRate,
        );
    }
}
