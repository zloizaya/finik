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

namespace App\Module\PaymentRequest\Infrastructure\Repository;

use App\Module\PaymentRequest\Domain\Entity\ApprovalToken;
use App\Module\PaymentRequest\Domain\Repository\ApprovalTokenRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleApprovalTokenRepository extends AbstractCycleRepository implements ApprovalTokenRepositoryInterface
{
    protected function entityClass(): string
    {
        return ApprovalToken::class;
    }

    public function findByToken(string $token): ?ApprovalToken
    {
        /** @var ApprovalToken|null $tokenEntity */
        $tokenEntity = $this->repository()->findOne(['token' => $token]);

        return $tokenEntity;
    }

    public function findActive(int $requestId, int $approverId): array
    {
        /** @var list<ApprovalToken> $tokens */
        $tokens = iterator_to_array(
            $this->repository()
                ->select()
                ->where('request_id', $requestId)
                ->where('approver_id', $approverId)
                ->where('used_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $tokens;
    }

    public function findByRequest(int $requestId): array
    {
        /** @var list<ApprovalToken> $tokens */
        $tokens = iterator_to_array(
            $this->repository()
                ->select()
                ->where('request_id', $requestId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $tokens;
    }

    public function save(ApprovalToken $token): void
    {
        $this->persist($token);
    }

    public function delete(ApprovalToken $token): void
    {
        $this->deleteEntity($token);
    }
}