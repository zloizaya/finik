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

namespace App\Module\Idempotency\Application\Service;

use App\Module\Idempotency\Domain\Entity\IdempotencyKey;
use App\Module\Idempotency\Domain\Repository\IdempotencyKeyRepositoryInterface;
use App\Module\Idempotency\Domain\Service\IdempotencyServiceInterface;
use App\Module\Idempotency\Domain\ValueObject\IdempotencyDecision;
use DateTimeImmutable;
use Throwable;

use function str_contains;

/**
 * Логика идемпотентности поверх репозитория.
 *
 * Ключ резервируется в БД до выполнения контроллера, поэтому параллельный повтор
 * видит занятую запись и получает конфликт вместо второй операции. Гонка на
 * уникальном индексе (два одновременных первых запроса с одним ключом) тоже
 * обрабатывается: loser перечитывает запись и получает replay либо конфликт.
 */
final readonly class IdempotencyService implements IdempotencyServiceInterface
{
    /** Время жизни ключа. */
    public const TTL_HOURS = 24;

    public function __construct(
        private IdempotencyKeyRepositoryInterface $repository,
    ) {}

    public function begin(string $key, string $endpoint, string $requestHash, string|null $userId = null): IdempotencyDecision
    {
        $now = new DateTimeImmutable();

        $existing = $this->repository->findByKey($key, $userId);

        if ($existing !== null) {
            return $this->decide($existing, $requestHash, $now, $userId);
        }

        $record = new IdempotencyKey(
            $key,
            $endpoint,
            $requestHash,
            $now,
            $now->modify('+' . self::TTL_HOURS . ' hours'),
            $userId,
        );

        try {
            $this->repository->save($record);
        } catch (Throwable $e) {
            if (!$this->isUniqueViolation($e)) {
                throw $e;
            }

            $raced = $this->repository->findByKey($key, $userId);
            if ($raced === null) {
                throw $e;
            }

            return $this->decide($raced, $requestHash, new DateTimeImmutable(), $userId);
        }

        return IdempotencyDecision::proceed($record);
    }

    public function complete(
        IdempotencyKey $record,
        int $status,
        string $body,
        string|null $contentType = null,
    ): void {
        $record->complete($status, $body, $contentType);
        $this->repository->save($record);
    }

    public function discard(IdempotencyKey $record): void
    {
        $this->repository->delete($record);
    }

    public function purgeExpired(DateTimeImmutable $now): int
    {
        return $this->repository->deleteExpired($now);
    }

    /**
     * Решение по уже существующей записи ключа.
     */
    private function decide(IdempotencyKey $existing, string $requestHash, DateTimeImmutable $now, string|null $userId): IdempotencyDecision
    {
        // Срок жизни истёк — ключ свободен: тело больше не важно, освобождаем и начинаем заново.
        if ($existing->isExpired($now)) {
            $this->repository->delete($existing);

            return $this->begin($existing->getKey(), $existing->getEndpoint(), $requestHash, $userId);
        }

        if (!$existing->matchesRequest($requestHash)) {
            return IdempotencyDecision::conflict(
                'Idempotency key has already been used with a different request body.',
            );
        }

        if ($existing->isCompleted()) {
            return IdempotencyDecision::replay($existing);
        }

        return IdempotencyDecision::conflict(
            'A request with the same idempotency key is still in progress.',
        );
    }

    /**
     * Гонка за уникальным индексом `idempotency_keys_index_key`.
     *
     * Cycle не имеет отдельного исключения для нарушения уникальности — драйвер
     * отдаёт DriverException с SQLSTATE 23505 в тексте, поэтому проверяем его.
     */
    private function isUniqueViolation(Throwable $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, '23505')
            || str_contains($message, 'idempotency_keys_index_key')
            || str_contains($message, 'duplicate key value');
    }
}
