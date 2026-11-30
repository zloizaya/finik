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

use App\Module\Bank\Application\Service\BankProviderRegistry;
use App\Module\Bank\Domain\Entity\BankConnection;
use App\Module\Bank\Domain\Enum\BankPaymentStatus;
use App\Module\Bank\Domain\Service\BankConnectionServiceInterface;
use App\Module\Bank\Domain\Service\BankPaymentOrder;
use App\Module\PaymentExecution\Domain\Enum\PaymentStatus;
use App\Module\PaymentExecution\Domain\Exception\PaymentExecutionException;
use App\Module\PaymentExecution\Domain\Exception\PaymentExecutionInvalidOrderException;
use App\Module\PaymentExecution\Domain\Service\PaymentChannelInterface;
use App\Module\PaymentExecution\Domain\ValueObject\PaymentOrder;
use App\Module\PaymentExecution\Domain\ValueObject\PaymentSubmissionResult;

use function sprintf;

/**
 * Канал `bank_api`: передаёт платёж через банковский API (`BankProviderInterface::submitPayment`).
 *
 * Для Модульбанка — реальный приём (`/operation-upload` в JSON-формате,
 * поручение передаётся в очередь на подписание в интернет-банке →
 * `pending_signature`); для СберБизнеса — `POST /fintech/api/v1/payments`
 * без подписи (черновик `CREATED` → `pending_signature`).
 *
 * `PaymentOrder::$bankConnectionId` — обязательное поле для этого канала:
 * по нему резолвится подключение (провайдер + учётные данные + расчётный
 * счёт юрлица в банке).
 */
final class BankApiChannel implements PaymentChannelInterface
{
    private const CODE = 'bank_api';
    private const DISPLAY_NAME = 'Банковский API';

    public function __construct(
        private readonly BankProviderRegistry $providerRegistry,
        private readonly BankConnectionServiceInterface $connectionService,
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
        $connection = $this->resolveConnection($order->bankConnectionId);
        $provider = $this->providerRegistry->get($connection->getProviderCode());
        $credentials = $this->connectionService->decryptCredentials($connection);
        $accessToken = $provider->authenticate($credentials);

        $result = $provider->submitPayment($credentials, $accessToken, $this->toBankOrder($order));

        return new PaymentSubmissionResult(
            status: $result->status === BankPaymentStatus::PENDING_SIGNATURE
                ? PaymentStatus::PENDING_SIGNATURE
                : PaymentStatus::SENT,
            externalId: $result->externalId,
            exportId: null,
            message: $result->message,
            payload: $result->payload,
        );
    }

    public function pollStatus(string $externalId): ?PaymentStatus
    {
        // Опрос выполняет Application-сервис (он знает submission →
        // connection → provider): канал в изоляции не знает подключение.
        // Метод оставлен для контракта; supportsStatusPoll=true говорит
        // сервису, что провайдер этого канала умеет отдавать статус.
        return null;
    }

    public function supportsStatusPoll(): bool
    {
        return true;
    }

    private function resolveConnection(?int $connectionId): BankConnection
    {
        if ($connectionId === null) {
            throw new PaymentExecutionInvalidOrderException(
                'Bank connection is required for bank_api channel (set bankConnectionId).',
            );
        }

        $connection = $this->connectionService->findById($connectionId);
        if ($connection === null) {
            throw new PaymentExecutionException(sprintf('Bank connection %d not found.', $connectionId));
        }

        return $connection;
    }

    private function toBankOrder(PaymentOrder $order): BankPaymentOrder
    {
        return new BankPaymentOrder(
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
