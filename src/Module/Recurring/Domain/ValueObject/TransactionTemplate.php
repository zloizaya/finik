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

namespace App\Module\Recurring\Domain\ValueObject;

use InvalidArgumentException;

use function array_key_exists;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Шаблон транзакции, создаваемой по правилу повтора.
 *
 * Хранится в колонке `template` (текст JSON) и передаётся по API объектом.
 * Сумма — в копейках, всегда положительная.
 */
final readonly class TransactionTemplate
{
    public function __construct(
        private string $type,
        private int $amount,
        private int $walletId,
        private ?int $categoryId = null,
        private ?int $counterpartyId = null,
        private ?string $description = null,
        private ?int $vatRate = null,
    ) {
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getWalletId(): int
    {
        return $this->walletId;
    }

    public function getCategoryId(): ?int
    {
        return $this->categoryId;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getVatRate(): ?int
    {
        return $this->vatRate;
    }

    /**
     * @return array{
     *     type: string,
     *     amount: int,
     *     walletId: int,
     *     categoryId: int|null,
     *     counterpartyId: int|null,
     *     description: string|null,
     *     vatRate: int|null
     * }
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'amount' => $this->amount,
            'walletId' => $this->walletId,
            'categoryId' => $this->categoryId,
            'counterpartyId' => $this->counterpartyId,
            'description' => $this->description,
            'vatRate' => $this->vatRate,
        ];
    }

    public function toJson(): string
    {
        return json_encode(
            $this->toArray(),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    public static function fromJson(string $json): self
    {
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            throw new InvalidArgumentException('Invalid transaction template payload.');
        }

        return self::fromArray($decoded);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $type = $data['type'] ?? null;
        $amount = $data['amount'] ?? null;
        $walletId = $data['walletId'] ?? null;

        if (!is_string($type) || $type === '') {
            throw new InvalidArgumentException('Transaction template type is required.');
        }
        if (!is_int($amount) || $amount < 1) {
            throw new InvalidArgumentException('Transaction template amount must be a positive integer.');
        }
        if (!is_int($walletId) || $walletId < 1) {
            throw new InvalidArgumentException('Transaction template walletId must be a positive integer.');
        }

        return new self(
            $type,
            $amount,
            $walletId,
            array_key_exists('categoryId', $data) && $data['categoryId'] !== null && $data['categoryId'] !== ''
                ? (int) $data['categoryId']
                : null,
            array_key_exists('counterpartyId', $data) && $data['counterpartyId'] !== null && $data['counterpartyId'] !== ''
                ? (int) $data['counterpartyId']
                : null,
            array_key_exists('description', $data) && $data['description'] !== null && $data['description'] !== ''
                ? (string) $data['description']
                : null,
            array_key_exists('vatRate', $data) && $data['vatRate'] !== null && $data['vatRate'] !== ''
                ? (int) $data['vatRate']
                : null,
        );
    }
}