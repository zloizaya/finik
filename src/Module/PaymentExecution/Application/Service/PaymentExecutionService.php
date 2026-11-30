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

namespace App\Module\PaymentExecution\Application\Service;

use App\Module\Bank\Application\Service\BankProviderRegistry;
use App\Module\Bank\Domain\Entity\BankConnection;
use App\Module\Bank\Domain\Enum\BankPaymentStatus;
use App\Module\Bank\Domain\Service\BankConnectionServiceInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\PaymentExecution\Domain\Entity\PaymentExport;
use App\Module\PaymentExecution\Domain\Entity\PaymentSubmission;
use App\Module\PaymentExecution\Domain\Enum\PaymentStatus;
use App\Module\PaymentExecution\Domain\Exception\PaymentExecutionConflictException;
use App\Module\PaymentExecution\Domain\Exception\PaymentExecutionInvalidOrderException;
use App\Module\PaymentExecution\Domain\Exception\PaymentRequestNotFoundException;
use App\Module\PaymentExecution\Domain\Repository\PaymentExportRepositoryInterface;
use App\Module\PaymentExecution\Domain\Repository\PaymentSubmissionRepositoryInterface;
use App\Module\PaymentExecution\Domain\Service\PaymentChannelRegistry;
use App\Module\PaymentExecution\Domain\Service\PaymentExecutionServiceInterface;
use App\Module\PaymentExecution\Domain\ValueObject\PaymentOrder;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Module\PaymentRequest\Domain\Enum\PaymentRequestStatus;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

use function array_key_exists;
use function json_encode;
use function sprintf;
use function trim;

/**
 * Передача согласованных заявок на оплату «на исполнение» в банк (этап P3).
 *
 * Каналы: `file_1c` (файл «Клиент-Банк»), `bank_api` (Модульбанк или
 * СберБизнес через `BankProviderInterface::submitPayment`), `webhook`
 * (статус придёт из банка). Канал по умолчанию — из настройки
 * `payment.execution.default_channel`.
 */
final class PaymentExecutionService implements PaymentExecutionServiceInterface
{
    public function __construct(
        private readonly PaymentRequestRepositoryInterface $requests,
        private readonly PaymentSubmissionRepositoryInterface $submissions,
        private readonly PaymentExportRepositoryInterface $exports,
        private readonly PaymentChannelRegistry $channels,
        private readonly CounterpartyRepositoryInterface $counterparties,
        private readonly LegalEntityRepositoryInterface $legalEntities,
        private readonly WalletRepositoryInterface $wallets,
        private readonly BankConnectionServiceInterface $bankConnections,
        private readonly BankProviderRegistry $bankProviders,
    ) {
    }

    public function submit(int $paymentRequestId, string $channel, int $userId, array $options = []): PaymentSubmission
    {
        $request = $this->getRequest($paymentRequestId);

        if ($request->getStatus() !== PaymentRequestStatus::APPROVED) {
            throw PaymentExecutionConflictException::requestNotApproved(
                $paymentRequestId,
                $request->getStatus()->value,
            );
        }

        // Активная (не терминальная) передача уже есть — повторная запрещена.
        if ($this->submissions->findActiveByRequestId($paymentRequestId) !== null) {
            throw PaymentExecutionConflictException::alreadySubmitted($paymentRequestId);
        }

        $channelObject = $this->channels->get($channel);
        $order = $this->buildOrder($paymentRequestId, $options);
        $result = $channelObject->submit($order);

        $payload = $result->payload;
        $submission = new PaymentSubmission(
            paymentRequestId: $paymentRequestId,
            channel: $channel,
            status: $result->status,
            createdBy: $userId,
            externalId: $result->externalId,
            message: $result->message,
            payload: $payload === [] ? null : (string) json_encode($payload, JSON_UNESCAPED_UNICODE),
        );
        $this->submissions->save($submission);

        // Канал file_1c возвращает содержимое файла в payload — сохраняем в
        // PaymentExport, чтобы отдать его через GET /payment-exports/{id}.
        if ($channel === 'file_1c' && isset($payload['content'], $payload['fileName'])) {
            $export = new PaymentExport(
                paymentSubmissionId: (int) $submission->getId(),
                fileName: (string) $payload['fileName'],
                content: (string) $payload['content'],
                createdBy: $userId,
            );
            $this->exports->save($export);
            $submission->changeExportId($export->getId());
            $this->submissions->save($submission);
        }

        return $submission;
    }

    public function unsubmit(int $paymentRequestId, int $userId): PaymentSubmission
    {
        $submission = $this->submissions->findActiveByRequestId($paymentRequestId);
        if ($submission === null) {
            throw PaymentExecutionConflictException::notSubmittable($paymentRequestId);
        }

        $status = $submission->getStatus();
        if (!$status->isWithdrawable()) {
            throw PaymentExecutionConflictException::alreadyFinal($status->value);
        }

        // Отзыв = терминальный статус `cancelled`... но у PaymentStatus нет
        // cancelled — используем REJECTED как «отозван»? Нет: семантика
        // «отозван пользователем». Введём явный переход в FAILED с сообщением.
        // Проще: помечаем отзыв отдельным статусом SENT→FAILED нельзя.
        // Решение: отзыв — переход в REJECTED (терминальный, «отозван»).
        $submission->changeStatus(PaymentStatus::REJECTED);
        $submission->changeMessage('Платёж отозван пользователем (не передан в банк).');
        $this->submissions->save($submission);

        return $submission;
    }

    public function latestByRequestId(int $paymentRequestId): ?PaymentSubmission
    {
        return $this->submissions->findLatestByRequestId($paymentRequestId);
    }

    /**
     * @param array<string, mixed> $filters
     * @return PaginatedResult<PaymentSubmission>
     */
    public function findPage(PaginationParams $params, array $filters = []): PaginatedResult
    {
        return $this->submissions->findPage($params, $filters);
    }

    public function pollStatuses(int $limit = 100): int
    {
        $updated = 0;
        $submissions = $this->submissions->findPollable($limit);

        foreach ($submissions as $submission) {
            $connection = $this->resolveConnectionForSubmission($submission);
            if ($connection === null) {
                continue;
            }

            $provider = $this->bankProviders->get($connection->getProviderCode());
            if (!$provider->supportsPaymentStatusPoll()) {
                continue;
            }

            $externalId = $submission->getExternalId();
            if ($externalId === null) {
                continue;
            }

            $credentials = $this->bankConnections->decryptCredentials($connection);
            $accessToken = $provider->authenticate($credentials);
            $bankStatus = $provider->paymentStatus($credentials, $accessToken, $externalId);
            if ($bankStatus === null) {
                continue;
            }

            $mapped = $this->mapBankStatus($bankStatus);
            if ($mapped === $submission->getStatus()) {
                continue;
            }

            $current = $submission->getStatus();
            if (!in_array($mapped->value, $current->allowedTransitions(), true)) {
                continue;
            }

            $submission->changeStatus($mapped);
            $this->submissions->save($submission);
            $updated++;
        }

        return $updated;
    }

    public function buildOrder(int $paymentRequestId, array $options = []): PaymentOrder
    {
        $request = $this->getRequest($paymentRequestId);

        $walletId = $request->getWalletId();
        $wallet = $walletId === null ? null : $this->wallets->findById($walletId);
        $legalEntityId = $wallet?->getLegalEntityId();
        $legalEntity = $legalEntityId === null ? null : $this->legalEntities->findById($legalEntityId);

        $counterpartyId = $request->getCounterpartyId();
        $counterparty = $counterpartyId === null ? null : $this->counterparties->findById($counterpartyId);

        if ($legalEntity === null) {
            throw PaymentExecutionInvalidOrderException::missingPayerDetails(
                $legalEntityId ?? 0,
                'bankAccount (привяжите кошелёк к юрлицу с реквизитами)',
            );
        }
        if ($counterparty === null) {
            throw PaymentExecutionInvalidOrderException::missingRecipientDetails(
                $counterpartyId ?? 0,
                'accountNumber (заполните реквизиты контрагента)',
            );
        }

        $this->assertPayerReady($legalEntity);
        $this->assertRecipientReady($counterparty);

        $bankConnectionId = array_key_exists('bankConnectionId', $options)
            ? (int) $options['bankConnectionId']
            : null;

        return new PaymentOrder(
            number: $request->getNumber(),
            date: $request->getDueDate(),
            amountKopecks: $request->getAmount(),
            currency: $request->getCurrency(),
            payerAccount: $legalEntity->getBankAccount() ?? '',
            payerName: $legalEntity->getName(),
            payerInn: $legalEntity->getInn() ?? '',
            payerKpp: $legalEntity->getKpp() ?? '',
            payerBankName: $legalEntity->getBankName() ?? '',
            payerBik: $legalEntity->getBankBik() ?? '',
            payerCorrAccount: '',
            recipientAccount: $counterparty->getAccountNumber() ?? '',
            recipientName: $counterparty->getName() ?? '',
            recipientInn: $counterparty->getInn() ?? '',
            recipientKpp: $counterparty->getKpp() ?? '',
            recipientBankName: $counterparty->getBankName() ?? '',
            recipientBik: $counterparty->getBik() ?? '',
            recipientCorrAccount: $counterparty->getCorrespondentAccount() ?? '',
            purpose: $request->getDescription() ?? 'Оплата по заявке ' . $request->getNumber(),
            priority: '5',
            vatRate: null,
            bankConnectionId: $bankConnectionId,
        );
    }

    private function getRequest(int $id): PaymentRequest
    {
        $request = $this->requests->findById($id);
        if ($request === null) {
            throw PaymentRequestNotFoundException::withId($id);
        }

        return $request;
    }

    private function assertPayerReady(LegalEntity $legalEntity): void
    {
        if (trim((string) $legalEntity->getBankAccount()) === '') {
            throw PaymentExecutionInvalidOrderException::missingPayerDetails(
                (int) $legalEntity->getId(),
                'bankAccount',
            );
        }
        if (trim((string) $legalEntity->getBankBik()) === '') {
            throw PaymentExecutionInvalidOrderException::missingPayerDetails(
                (int) $legalEntity->getId(),
                'bankBik',
            );
        }
        if (trim((string) $legalEntity->getBankName()) === '') {
            throw PaymentExecutionInvalidOrderException::missingPayerDetails(
                (int) $legalEntity->getId(),
                'bankName',
            );
        }
    }

    private function assertRecipientReady(Counterparty $counterparty): void
    {
        if (trim((string) $counterparty->getAccountNumber()) === '') {
            throw PaymentExecutionInvalidOrderException::missingRecipientDetails(
                (int) $counterparty->getId(),
                'accountNumber',
            );
        }
        if (trim((string) $counterparty->getBankName()) === '') {
            throw PaymentExecutionInvalidOrderException::missingRecipientDetails(
                (int) $counterparty->getId(),
                'bankName',
            );
        }
        if (trim((string) $counterparty->getBik()) === '') {
            throw PaymentExecutionInvalidOrderException::missingRecipientDetails(
                (int) $counterparty->getId(),
                'bik',
            );
        }
    }

    private function mapBankStatus(BankPaymentStatus $bankStatus): PaymentStatus
    {
        return match ($bankStatus) {
            BankPaymentStatus::PENDING_SIGNATURE => PaymentStatus::PENDING_SIGNATURE,
            BankPaymentStatus::SENT => PaymentStatus::SENT,
            BankPaymentStatus::SIGNED => PaymentStatus::SIGNED,
            BankPaymentStatus::EXECUTED => PaymentStatus::EXECUTED,
            BankPaymentStatus::REJECTED => PaymentStatus::REJECTED,
            BankPaymentStatus::FAILED => PaymentStatus::FAILED,
        };
    }

    private function resolveConnectionForSubmission(PaymentSubmission $submission): ?BankConnection
    {
        // Подключение резолвится по заявке → кошелёк → legalEntity → подключение
        // этого юрлица. Упрощённо: первое активное подключение провайдера.
        $request = $this->requests->findById($submission->getPaymentRequestId());
        if ($request === null) {
            return null;
        }

        $walletId = $request->getWalletId();
        $wallet = $walletId === null ? null : $this->wallets->findById($walletId);
        $legalEntityId = $wallet?->getLegalEntityId();
        if ($legalEntityId === null) {
            return null;
        }

        foreach ($this->bankConnections->findAll() as $connection) {
            if (!$connection->isActive()) {
                continue;
            }
            $connWallet = $this->wallets->findById($connection->getWalletId());
            if ($connWallet?->getLegalEntityId() === $legalEntityId) {
                return $connection;
            }
        }

        return null;
    }
}
