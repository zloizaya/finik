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

use App\Module\PaymentRequest\Domain\Entity\ApprovalToken;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenNotFoundException;
use App\Module\PaymentRequest\Domain\Repository\ApprovalTokenRepositoryInterface;
use App\Module\PaymentRequest\Domain\Service\ApprovalTokenServiceInterface;
use DateTimeImmutable;

use function bin2hex;
use function random_bytes;

final readonly class ApprovalTokenService implements ApprovalTokenServiceInterface
{
    public function __construct(
        private ApprovalTokenRepositoryInterface $tokens,
    ) {
    }

    public function issue(int $requestId, int $approverId, ?DateTimeImmutable $now = null): ApprovalToken
    {
        $now ??= new DateTimeImmutable();

        foreach ($this->tokens->findActive($requestId, $approverId) as $previous) {
            $previous->burn($now);
            $this->tokens->save($previous);
        }

        $token = new ApprovalToken(
            token: bin2hex(random_bytes(32)),
            requestId: $requestId,
            approverId: $approverId,
            createdAt: $now,
        );
        $this->tokens->save($token);

        return $token;
    }

    public function findActive(int $requestId, int $approverId): ?ApprovalToken
    {
        foreach ($this->tokens->findActive($requestId, $approverId) as $token) {
            return $token;
        }

        return null;
    }

    public function findByToken(string $token): ApprovalToken
    {
        $entity = $this->tokens->findByToken($token);
        if ($entity === null) {
            throw ApprovalTokenNotFoundException::forToken();
        }

        return $entity;
    }

    public function useToken(string $token, DateTimeImmutable $at): void
    {
        $entity = $this->findByToken($token);
        if (!$entity->isUsed()) {
            $entity->markUsed($at);
            $this->tokens->save($entity);
        }
    }

    public function purgeByRequest(int $requestId): void
    {
        foreach ($this->tokens->findByRequest($requestId) as $token) {
            $this->tokens->delete($token);
        }
    }
}