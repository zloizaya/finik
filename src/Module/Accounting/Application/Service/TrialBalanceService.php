<?php

declare(strict_types=1);

namespace App\Module\Accounting\Application\Service;

use App\Module\Accounting\Domain\Enum\AccountType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Module\Accounting\Domain\Exception\AccountingValidationException;
use App\Module\Accounting\Domain\Service\TrialBalanceServiceInterface;
use App\Module\Accounting\Domain\ValueObject\TrialBalanceRow;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;

use function preg_match;
use function strtoupper;
use function trim;

/**
 * Оборотно-сальдовая ведомость по проведённым проводкам.
 *
 * Один агрегатный запрос через Cycle DBAL: начальное сальдо (до `from`),
 * обороты за период и конечное сальдо по каждому счёту и валюте. Суммы —
 * в минорных единицах; дебет и кредит в отчёте сходятся, если сходятся
 * проводки (инвариант PostingService).
 */
final class TrialBalanceService implements TrialBalanceServiceInterface
{
    public function __construct(
        private readonly DatabaseInterface $database,
    ) {}

    public function getTrialBalance(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $currency = null,
    ): array {
        if ($from > $to) {
            throw AccountingValidationException::invalid('Trial balance period start must not be after its end.');
        }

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

        $normalizedCurrency = null;
        if ($currency !== null && trim($currency) !== '') {
            $normalizedCurrency = strtoupper(trim($currency));
            if (preg_match('/^[A-Z]{3}$/', $normalizedCurrency) !== 1) {
                throw AccountingValidationException::invalid(
                    'Trial balance currency must be a 3-letter ISO code.',
                );
            }

            $sql .= ' AND l.currency = :currency';
            $params['currency'] = $normalizedCurrency;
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
