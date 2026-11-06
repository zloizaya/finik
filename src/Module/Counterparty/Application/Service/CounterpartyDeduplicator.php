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

namespace App\Module\Counterparty\Application\Service;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyDeduplicatorInterface;

use function count;
use function mb_strtolower;
use function preg_replace;
use function strtolower;
use function trim;
use function usort;

use const PREG_OFFSET_CAPTURE;

/**
 * Поиск потенциальных дублей контрагентов.
 */
final readonly class CounterpartyDeduplicator implements CounterpartyDeduplicatorInterface
{
    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
    ) {
    }

    public function findDuplicates(): array
    {
        $counterparties = $this->counterpartyRepository->findAllActive();
        $groups = [];

        foreach ($counterparties as $counterparty) {
            foreach ($this->keys($counterparty) as $matchType => $key) {
                if ($key === '') {
                    continue;
                }
                $groups[$matchType][$key][] = $counterparty;
            }
        }

        $result = [];
        foreach ($groups as $matchType => $byKey) {
            foreach ($byKey as $key => $items) {
                if (count($items) < 2) {
                    continue;
                }

                $items = $this->uniqueById($items);
                if (count($items) < 2) {
                    continue;
                }

                $canonicalId = $this->suggestCanonical($items);
                $result[] = [
                    'matchType' => $matchType,
                    'key' => sprintf('%s', $key),
                    'suggestedCanonicalId' => $canonicalId,
                    'counterparties' => array_map(
                        static fn (Counterparty $item): array => [
                            'id' => $item->getId() ?? 0,
                            'name' => $item->getName() ?? '',
                            'inn' => $item->getInn(),
                            'ogrn' => $item->getOgrn(),
                            'email' => $item->getEmail(),
                            'phone' => $item->getPhone(),
                        ],
                        $items,
                    ),
                ];
            }
        }

        usort($result, static fn (array $a, array $b): int => [$a['matchType'], $a['key']] <=> [$b['matchType'], $b['key']]);

        return $result;
    }

    public function normalizeName(string $name): string
    {
        $value = trim(mb_strtolower($name, 'UTF-8'));
        $value = (string) preg_replace('/^["«»\s]*(ооо|оао|зао|пао|ао|ип|нко)\s+/u', '', $value);
        $value = (string) preg_replace('/[«»"\']/u', '', $value);
        $value = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value);

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * @return array<string,string>
     */
    private function keys(Counterparty $counterparty): array
    {
        $phone = strtolower((string) preg_replace('/\D+/', '', (string) $counterparty->getPhone()));
        $email = mb_strtolower(trim((string) $counterparty->getEmail()), 'UTF-8');

        return [
            'inn' => trim((string) $counterparty->getInn()),
            'ogrn' => trim((string) $counterparty->getOgrn()),
            'email' => $email,
            'phone' => $phone,
            'name' => $this->normalizeName($counterparty->getName() ?? ''),
        ];
    }

    /**
     * @param list<Counterparty> $items
     * @return list<Counterparty>
     */
    private function uniqueById(array $items): array
    {
        $seen = [];
        $result = [];
        foreach ($items as $item) {
            $id = (int) $item->getId();
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $result[] = $item;
        }

        return $result;
    }

    /**
     * @param list<Counterparty> $items
     */
    private function suggestCanonical(array $items): int
    {
        usort($items, static function (Counterparty $a, Counterparty $b): int {
            $scoreA = self::completeness($a);
            $scoreB = self::completeness($b);
            if ($scoreA !== $scoreB) {
                return $scoreB <=> $scoreA;
            }

            return (int) $a->getId() <=> (int) $b->getId();
        });

        return (int) $items[0]->getId();
    }

    private static function completeness(Counterparty $counterparty): int
    {
        $values = [
            $counterparty->getInn(),
            $counterparty->getKpp(),
            $counterparty->getOgrn(),
            $counterparty->getAccountNumber(),
            $counterparty->getBankName(),
            $counterparty->getEmail(),
            $counterparty->getPhone(),
            $counterparty->getLegalAddress(),
            $counterparty->getDirectorName(),
        ];

        $score = 0;
        foreach ($values as $value) {
            if ($value !== null && trim($value) !== '') {
                $score++;
            }
        }

        return $score;
    }
}
