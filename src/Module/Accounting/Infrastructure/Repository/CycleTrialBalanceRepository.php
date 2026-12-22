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

namespace App\Module\Accounting\Infrastructure\Repository;

use App\Module\Accounting\Domain\Enum\AccountType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Module\Accounting\Domain\Repository\TrialBalanceRepositoryInterface;
use App\Module\Accounting\Domain\ValueObject\TrialBalanceRow;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;

/**
 * Агрегатный запрос оборотно-сальдовой ведомости через Cycle DBAL.
 */
final class CycleTrialBalanceRepository implements TrialBalanceRepositoryInterface
{
    public function __construct(
        private readonly DatabaseInterface $database,
    ) {}

    public function findByPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $currency = null,
    ): array {
        $fromDate = $from->format('Y-m-d');
        $toDate = $to->format('Y-m-d');

        $sql = <<<'SQL'
            SELECT a.id AS account_id,
                   a.code AS code,
                   a.name AS name,
                   a.account_type AS account_type,
                   l.currency AS currency,
                   COALESCE(SUM(CASE WHEN e.entry_date < :openingBefore THEN l.debit ELSE 0 END), 0)::bigint AS opening_debit,
                   COALESCE(SUM(CASE WHEN e.entry_date < :openingBeforeCredit THEN l.credit ELSE 0 END), 0)::bigint AS opening_credit,
                   COALESCE(SUM(CASE WHEN e.entry_date >= :turnoverFrom AND e.entry_date <= :turnoverTo
                                     THEN l.debit ELSE 0 END), 0)::bigint AS turnover_debit,
                   COALESCE(SUM(CASE WHEN e.entry_date >= :turnoverFromCredit AND e.entry_date <= :turnoverToCredit
                                     THEN l.credit ELSE 0 END), 0)::bigint AS turnover_credit
            FROM accounting_entry_lines l
            JOIN accounting_entries e ON e.id = l.entry_id
            JOIN chart_of_accounts a ON a.id = l.account_id
            WHERE e.status IN (:postedStatus, :reversedStatus)
              AND e.entry_date <= :toLimit
            SQL;

        $params = [
            'openingBefore' => $fromDate,
            'openingBeforeCredit' => $fromDate,
            'turnoverFrom' => $fromDate,
            'turnoverTo' => $toDate,
            'turnoverFromCredit' => $fromDate,
            'turnoverToCredit' => $toDate,
            'postedStatus' => EntryStatus::Posted->value,
            'reversedStatus' => EntryStatus::Reversed->value,
            'toLimit' => $toDate,
        ];

        if ($currency !== null) {
            $sql .= ' AND l.currency = :currency';
            $params['currency'] = $currency;
        }

        $sql .= <<<'SQL'

            GROUP BY a.id, a.code, a.name, a.account_type, l.currency
            ORDER BY a.code ASC, l.currency ASC
            SQL;

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];
        foreach ($rows as $row) {
            $openingDebit = (int) $row['opening_debit'];
            $openingCredit = (int) $row['opening_credit'];
            $turnoverDebit = (int) $row['turnover_debit'];
            $turnoverCredit = (int) $row['turnover_credit'];

            $closingNet = ($openingDebit - $openingCredit) + ($turnoverDebit - $turnoverCredit);

            $result[] = new TrialBalanceRow(
                accountId: (int) $row['account_id'],
                code: (string) $row['code'],
                name: (string) $row['name'],
                accountType: AccountType::from((string) $row['account_type']),
                currency: (string) $row['currency'],
                openingDebit: $openingDebit,
                openingCredit: $openingCredit,
                turnoverDebit: $turnoverDebit,
                turnoverCredit: $turnoverCredit,
                closingDebit: $closingNet > 0 ? $closingNet : 0,
                closingCredit: $closingNet < 0 ? -$closingNet : 0,
            );
        }

        return $result;
    }
}
