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

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\PaymentRequest\Domain\Entity\ApprovalToken;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Module\PaymentRequest\Domain\Enum\DecidedVia;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenExpiredException;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenNotFoundException;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenUsedException;
use App\Module\PaymentRequest\Domain\Service\ApprovalTokenServiceInterface;
use App\Module\PaymentRequest\Domain\Service\ExternalApprovalServiceInterface;
use App\Module\PaymentRequest\Domain\Service\PaymentRequestServiceInterface;
use DateTimeImmutable;

use function array_key_exists;
use function is_string;

final readonly class ExternalApprovalService implements ExternalApprovalServiceInterface
{
    private const ENTITY_TYPE = 'payment_request';

    public function __construct(
        private ApprovalTokenServiceInterface $tokens,
        private PaymentRequestServiceInterface $requests,
        private AuditServiceInterface $audit,
    ) {
    }

    public function describe(string $tokenValue, DateTimeImmutable $now): array
    {
        $token = $this->resolve($tokenValue, $now);
        $request = $this->requests->findById($token->getRequestId());
        if ($request === null) {
            throw ApprovalTokenNotFoundException::forToken();
        }

        return ['token' => $token, 'request' => $request];
    }

    public function approve(
        string $tokenValue,
        ?string $comment,
        DecidedVia $via,
        DateTimeImmutable $now,
        array $meta = [],
    ): PaymentRequest {
        return $this->decide($tokenValue, $comment, $via, $now, $meta, approve: true);
    }

    public function reject(
        string $tokenValue,
        ?string $comment,
        DecidedVia $via,
        DateTimeImmutable $now,
        array $meta = [],
    ): PaymentRequest {
        return $this->decide($tokenValue, $comment, $via, $now, $meta, approve: false);
    }

    private function decide(
        string $tokenValue,
        ?string $comment,
        DecidedVia $via,
        DateTimeImmutable $now,
        array $meta,
        bool $approve,
    ): PaymentRequest {
        $token = $this->resolve($tokenValue, $now);

        $request = $approve
            ? $this->requests->approve(
                $token->getRequestId(),
                $token->getApproverId(),
                $comment ?? '',
                $via,
            )
            : $this->requests->reject(
                $token->getRequestId(),
                $token->getApproverId(),
                $comment ?? '',
                $via,
            );

        $this->tokens->useToken($tokenValue, $now);

        $this->audit->log(
            entityType: self::ENTITY_TYPE,
            entityId: (string) $token->getRequestId(),
            action: $approve ? AuditAction::Approve : AuditAction::Reject,
            userId: $token->getApproverId(),
            changes: [
                'decidedVia' => $via->value,
                'comment' => $comment === null || $comment === '' ? null : $comment,
                'ip' => array_key_exists('ip', $meta) && is_string($meta['ip']) ? $meta['ip'] : null,
                'userAgent' => array_key_exists('userAgent', $meta) && is_string($meta['userAgent']) ? $meta['userAgent'] : null,
            ],
        );

        return $request;
    }

    private function resolve(string $tokenValue, DateTimeImmutable $now): ApprovalToken
    {
        $token = $this->tokens->findByToken($tokenValue);
        if ($token->isExpired($now)) {
            throw ApprovalTokenExpiredException::forToken();
        }
        if ($token->isUsed()) {
            throw ApprovalTokenUsedException::forToken();
        }

        return $token;
    }
}