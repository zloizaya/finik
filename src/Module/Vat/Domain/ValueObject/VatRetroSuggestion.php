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

namespace App\Module\Vat\Domain\ValueObject;

/**
 * Предложение ретро-разбора НДС для одной операции (dry-run, ничего не меняет).
 *
 * Поля `date`/`amount`/`description` — контекст для списка предложений;
 * `current*` — состояние операции сейчас, `suggested*` — что предлагает правило.
 * `confidence` — доверие к правилу (0..1), `matchedRule` — источник (SOURCE_*).
 */
final readonly class VatRetroSuggestion
{
    public function __construct(
        public int $transactionId,
        public string $date,
        public int $amount,
        public ?string $description,
        public ?int $currentRate,
        public bool $currentIncluded,
        public int $suggestedRate,
        public bool $suggestedIncluded,
        public float $confidence,
        public string $matchedRule,
        public string $reason,
    ) {
    }

    /**
     * @return array{
     *     transactionId: int,
     *     date: string,
     *     amount: int,
     *     description: string|null,
     *     currentRate: int|null,
     *     currentIncluded: bool,
     *     suggestedRate: int,
     *     suggestedIncluded: bool,
     *     confidence: float,
     *     matchedRule: string,
     *     reason: string
     * }
     */
    public function toArray(): array
    {
        return [
            'transactionId' => $this->transactionId,
            'date' => $this->date,
            'amount' => $this->amount,
            'description' => $this->description,
            'currentRate' => $this->currentRate,
            'currentIncluded' => $this->currentIncluded,
            'suggestedRate' => $this->suggestedRate,
            'suggestedIncluded' => $this->suggestedIncluded,
            'confidence' => $this->confidence,
            'matchedRule' => $this->matchedRule,
            'reason' => $this->reason,
        ];
    }
}
