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

namespace App\Module\PaymentRequest\Application\Service;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Notification\Application\Service\NotificationMessageFactory;
use App\Module\Notification\Domain\Enum\NotificationChannel;
use App\Module\Notification\Domain\Enum\NotificationEvent;
use App\Module\Notification\Domain\Service\NotificationServiceInterface;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequestApproval;
use App\Module\PaymentRequest\Domain\Service\ApprovalTokenServiceInterface;
use App\Shared\Event\BusinessEvent;
use DateTimeImmutable;

/**
 * Уведомление согласующих по заявке при отправке на согласование.
 *
 * Каждому согласующему (текущего маршрута) выдаётся одноразовый токен
 * (этап N3) и создаётся уведомление:
 *  - in_app — в личный кабинет;
 *  - email — письмо со ссылкой-токеном (доставит `notification:process`).
 *
 * Один согласующий на нескольких шагах маршрута получает один комплект
 * уведомлений (токен последнего шага остаётся активным).
 */
final readonly class ApprovalNotifier
{
    public function __construct(
        private ApprovalTokenServiceInterface $tokens,
        private NotificationServiceInterface $notifications,
        private NotificationMessageFactory $messages,
        private UserRepositoryInterface $users,
        private string $approvalBaseUrl,
    ) {
    }

    /**
     * Инвалидирует токены внешнего согласования заявки (переподача).
     */
    public function purge(int $requestId): void
    {
        $this->tokens->purgeByRequest($requestId);
    }

    /**
     * Публичная ссылка-токен для согласования (та же, что уходит письмом).
     */
    public function approvalUrl(string $tokenValue): string
    {
        return rtrim($this->approvalBaseUrl, '/') . '/approval/' . $tokenValue;
    }

    /**
     * @param list<PaymentRequestApproval> $rows
     */
    public function notify(PaymentRequest $request, array $rows, DateTimeImmutable $now): void
    {
        $seen = [];
        foreach ($rows as $row) {
            $approverId = $row->getApproverId();
            if (isset($seen[$approverId])) {
                continue;
            }
            $seen[$approverId] = true;

            $token = $this->tokens->issue((int) $request->getId(), $approverId, $now);
            $message = $this->buildMessage($request, $token->getToken());

            $dedupe = 'payment_request|' . (string) $request->getId() . '|' . $approverId;

            $this->notifications->create(
                subject: $message['subject'],
                body: $message['body'],
                userId: $approverId,
                channel: NotificationChannel::IN_APP->value,
                event: NotificationEvent::PAYMENT_REQUEST_PENDING->value,
                dedupeKey: $dedupe,
            );

            $email = $this->userEmail($approverId);
            if ($email !== null) {
                $this->notifications->create(
                    subject: $message['subject'],
                    body: $message['body'],
                    userId: null,
                    channel: NotificationChannel::EMAIL->value,
                    event: NotificationEvent::PAYMENT_REQUEST_PENDING->value,
                    recipient: $email,
                    dedupeKey: $dedupe,
                );
            }
        }
    }

    private function userEmail(int $userId): ?string
    {
        $user = $this->users->findById($userId);

        return $user instanceof User && $user->getEmail() !== '' ? $user->getEmail() : null;
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function buildMessage(PaymentRequest $request, string $tokenValue): array
    {
        return $this->messages->build(new BusinessEvent(
            NotificationEvent::PAYMENT_REQUEST_PENDING->value,
            [
                'requestId' => $request->getId(),
                'number' => $request->getNumber(),
                'amount' => $request->getAmount(),
                'currency' => $request->getCurrency(),
                'approvalLink' => $this->approvalUrl($tokenValue),
            ],
        ));
    }
}