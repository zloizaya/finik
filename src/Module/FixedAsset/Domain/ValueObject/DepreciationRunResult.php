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

namespace App\Module\FixedAsset\Domain\ValueObject;

/**
 * Итог начисления амортизации: по активам и в сумме (в копейках).
 */
final readonly class DepreciationRunResult
{
    /**
     * @param list<array{assetId: int, entries: int, amount: int}> $assets
     */
    public function __construct(
        private array $assets = [],
        private int $amount = 0,
        private int $assetsProcessed = 0,
        private int $entriesCreated = 0,
    ) {
    }

    /**
     * @param list<array{assetId: int, entries: int, amount: int}> $assets
     */
    public static function fromAssets(array $assets): self
    {
        $total = 0;
        $entries = 0;
        foreach ($assets as $asset) {
            $total += $asset['amount'];
            $entries += $asset['entries'];
        }

        return new self($assets, $total, count($assets), $entries);
    }

    public static function empty(): self
    {
        return new self();
    }

    /**
     * @return list<array{assetId: int, entries: int, amount: int}>
     */
    public function getAssets(): array
    {
        return $this->assets;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getAssetsProcessed(): int
    {
        return $this->assetsProcessed;
    }

    public function getEntriesCreated(): int
    {
        return $this->entriesCreated;
    }

    /**
     * @return array{assetsProcessed: int, entriesCreated: int, amount: int, assets: list<array{assetId: int, entries: int, amount: int}>}
     */
    public function toArray(): array
    {
        return [
            'assetsProcessed' => $this->assetsProcessed,
            'entriesCreated' => $this->entriesCreated,
            'amount' => $this->amount,
            'assets' => $this->assets,
        ];
    }
}
