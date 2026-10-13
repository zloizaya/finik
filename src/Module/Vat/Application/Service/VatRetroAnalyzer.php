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

namespace App\Module\Vat\Application\Service;

use App\Module\Transaction\Domain\ValueObject\VatRetroCandidateRow;
use App\Module\Vat\Domain\ValueObject\VatRetroMatch;
use App\Module\Vat\Domain\ValueObject\VatRetroRules;
use App\Shared\Domain\Money\MoneyFormatter;

/**
 * Чистый анализатор ретро-разбора НДС: операция + правила → сработавшее
 * правило или null. Без БД и состояния — покрывается unit-тестами.
 *
 * Источники ищутся в порядке `rules->priority`, первый совпавший выигрывает.
 * Доверие (confidence) детерминировано типом источника.
 */
final class VatRetroAnalyzer
{
    public const CONFIDENCE_COUNTERPARTY = 0.95;
    public const CONFIDENCE_CATEGORY = 0.85;
    public const CONFIDENCE_DESCRIPTION = 0.9;
    public const CONFIDENCE_AMOUNT = 0.5;

    /** Встроенное правило: в описании явно указана ставка «НДС N%». */
    private const PATTERN_EXPLICIT_RATE = '~НДС\s*[:\-]?\s*(\d{1,2})\s*%~ui';

    /** Встроенное правило: в описании указано «без НДС». */
    private const PATTERN_NO_VAT = '~без\s+НДС~ui';

    public function match(VatRetroCandidateRow $candidate, VatRetroRules $rules): ?VatRetroMatch
    {
        if ($candidate->type === 'transfer') {
            return null;
        }

        foreach ($rules->priority as $source) {
            $match = match ($source) {
                VatRetroRules::SOURCE_COUNTERPARTY => $this->matchCounterparty($candidate, $rules),
                VatRetroRules::SOURCE_CATEGORY => $this->matchCategory($candidate, $rules),
                VatRetroRules::SOURCE_DESCRIPTION => $this->matchDescription($candidate, $rules),
                VatRetroRules::SOURCE_AMOUNT => $this->matchAmount($candidate, $rules),
                default => null,
            };

            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    private function matchCounterparty(VatRetroCandidateRow $candidate, VatRetroRules $rules): ?VatRetroMatch
    {
        if ($candidate->counterpartyId === null) {
            return null;
        }

        foreach ($rules->counterpartyRules as $rule) {
            $byId = $rule['counterpartyId'] !== null && $rule['counterpartyId'] === $candidate->counterpartyId;
            $byInn = $rule['inn'] !== null
                && $candidate->counterpartyInn !== null
                && trim($candidate->counterpartyInn) === $rule['inn'];

            if (!$byId && !$byInn) {
                continue;
            }

            $who = $candidate->counterpartyName ?? ('ID ' . $candidate->counterpartyId);
            $via = $byInn
                ? 'ИНН ' . $candidate->counterpartyInn
                : 'ID ' . $candidate->counterpartyId;

            return new VatRetroMatch(
                VatRetroRules::SOURCE_COUNTERPARTY,
                $rule['rate'],
                $rule['included'],
                self::CONFIDENCE_COUNTERPARTY,
                sprintf('Контрагент «%s» (%s): правило по контрагенту → ставка %d%%', $who, $via, $rule['rate']),
            );
        }

        return null;
    }

    private function matchCategory(VatRetroCandidateRow $candidate, VatRetroRules $rules): ?VatRetroMatch
    {
        if ($candidate->categoryId === null) {
            return null;
        }

        foreach ($rules->categoryRules as $rule) {
            if ($rule['categoryId'] !== $candidate->categoryId) {
                continue;
            }

            $name = $candidate->categoryName ?? ('ID ' . $candidate->categoryId);

            return new VatRetroMatch(
                VatRetroRules::SOURCE_CATEGORY,
                $rule['rate'],
                $rule['included'],
                self::CONFIDENCE_CATEGORY,
                sprintf('Категория «%s»: ставка по умолчанию для категории → %d%%', $name, $rule['rate']),
            );
        }

        return null;
    }

    private function matchDescription(VatRetroCandidateRow $candidate, VatRetroRules $rules): ?VatRetroMatch
    {
        $description = trim((string) $candidate->description);

        if ($description === '') {
            return null;
        }

        // Явные правила из настроек приоритетнее встроенных паттернов.
        foreach ($rules->descriptionRules as $rule) {
            $pattern = '~' . str_replace('~', '\~', $rule['pattern']) . '~ui';

            if (@preg_match($pattern, $description) !== 1) {
                continue;
            }

            return new VatRetroMatch(
                VatRetroRules::SOURCE_DESCRIPTION,
                $rule['rate'],
                $rule['included'],
                self::CONFIDENCE_DESCRIPTION,
                sprintf('Описание совпало с правилом «%s» → ставка %d%%', $rule['pattern'], $rule['rate']),
            );
        }

        if (preg_match(self::PATTERN_EXPLICIT_RATE, $description, $matches) === 1) {
            $rate = (int) $matches[1];

            if ($rate > 100) {
                return null;
            }

            return new VatRetroMatch(
                VatRetroRules::SOURCE_DESCRIPTION,
                $rate,
                true,
                self::CONFIDENCE_DESCRIPTION,
                sprintf('В описании указан НДС %d%%', $rate),
            );
        }

        if (preg_match(self::PATTERN_NO_VAT, $description) === 1) {
            return new VatRetroMatch(
                VatRetroRules::SOURCE_DESCRIPTION,
                0,
                true,
                self::CONFIDENCE_DESCRIPTION,
                'В описании указано «без НДС» → ставка 0%',
            );
        }

        return null;
    }

    private function matchAmount(VatRetroCandidateRow $candidate, VatRetroRules $rules): ?VatRetroMatch
    {
        foreach ($rules->amountRates as $rate) {
            $divisor = 100 + $rate;

            if ($divisor <= 0 || $candidate->amount % $divisor !== 0) {
                continue;
            }

            return new VatRetroMatch(
                VatRetroRules::SOURCE_AMOUNT,
                $rate,
                true,
                self::CONFIDENCE_AMOUNT,
                sprintf(
                    'Сумма %s кратна %d → вероятно, НДС %d%% включён',
                    MoneyFormatter::format($candidate->amount, $candidate->currency),
                    $divisor,
                    $rate,
                ),
            );
        }

        return null;
    }
}
