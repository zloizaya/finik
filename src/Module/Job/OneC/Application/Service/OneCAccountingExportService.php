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

namespace App\Module\Job\OneC\Application\Service;

use App\Module\Accounting\Domain\Entity\Account;
use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Entity\AccountingEntryLine;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Module\Accounting\Domain\Repository\AccountRepositoryInterface;
use App\Module\Job\OneC\Domain\Exception\OneCInvalidDocumentException;
use App\Module\Job\OneC\Domain\Service\OneCAccountingExportServiceInterface;
use App\Module\Job\OneC\Domain\ValueObject\OneCAccountingEntry;
use App\Module\Job\OneC\Domain\ValueObject\OneCAccountingLine;
use App\Module\Job\OneC\Infrastructure\Format\AccountingCommerceMlFormatter;
use DateTimeImmutable;

use function preg_replace;
use function sprintf;
use function trim;

/**
 * Read-only выгрузка проводок в 1С.
 *
 * Берутся только проведённые (`posted`) и сторнированные (`reversed`) записи;
 * в XML попадают лишь сбалансированные проводки (дебет = кредит). Это
 * защищает 1С от заведомо некорректного регистра, даже если в управленческом
 * учёте осталась аварийная запись.
 */
final readonly class OneCAccountingExportService implements OneCAccountingExportServiceInterface
{
    private const MAX_PERIOD_DAYS = 1825;

    public function __construct(
        private AccountingEntryRepositoryInterface $entries,
        private AccountRepositoryInterface $accounts,
        private AccountingCommerceMlFormatter $formatter,
    ) {}

    public function export(string $from, string $to): string
    {
        $start = $this->parseDate($from, 'from');
        $end = $this->parseDate($to, 'to');
        if ($start > $end) {
            throw OneCInvalidDocumentException::malformed('period start is after period end');
        }
        if ($start->diff($end)->days > self::MAX_PERIOD_DAYS) {
            throw OneCInvalidDocumentException::malformed('period is longer than 5 years');
        }

        $entries = $this->entries->findByPeriod($start, $end, [
            EntryStatus::Posted,
            EntryStatus::Reversed,
        ]);

        $ids = [];
        foreach ($entries as $entry) {
            $id = $entry->getId();
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        $linesByEntry = $this->entries->findLinesByEntryIds($ids);

        /** @var array<int, Account> $accounts */
        $accounts = [];
        foreach ($this->accounts->findAll() as $account) {
            $accounts[(int) $account->getId()] = $account;
        }

        $rows = [];
        foreach ($entries as $entry) {
            $row = $this->toRow($entry, $linesByEntry, $accounts);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $this->formatter->format($from, $to, $rows);
    }

    public function filename(string $from, string $to): string
    {
        $stamp = static function (string $value): string {
            $parsed = date_create_immutable($value);
            $name = $parsed === false ? 'invalid' : $parsed->format('Ymd');

            return preg_replace('/[^A-Za-z0-9\-_]/', '', $name) ?? 'invalid';
        };

        return sprintf('finik_accounting_%s_%s.xml', $stamp($from), $stamp($to));
    }

    /**
     * @param array<int, list<AccountingEntryLine>> $linesByEntry
     * @param array<int, Account> $accounts
     */
    private function toRow(AccountingEntry $entry, array $linesByEntry, array $accounts): ?OneCAccountingEntry
    {
        $entryId = $entry->getId();
        if ($entryId === null) {
            return null;
        }

        $totalDebit = 0;
        $totalCredit = 0;
        $lines = [];

        foreach ($linesByEntry[$entryId] ?? [] as $line) {
            $totalDebit += $line->getDebit();
            $totalCredit += $line->getCredit();

            $account = $accounts[$line->getAccountId()] ?? null;
            $lines[] = new OneCAccountingLine(
                accountCode: $account?->getCode() ?? '',
                accountName: $account?->getName() ?? '',
                debit: $line->getDebit(),
                credit: $line->getCredit(),
                currency: $line->getCurrency(),
                memo: $line->getMemo(),
            );
        }

        if ($lines === [] || $totalDebit === 0 || $totalDebit !== $totalCredit) {
            return null;
        }

        return new OneCAccountingEntry(
            id: $entryId,
            date: $entry->getEntryDate()->format('Y-m-d'),
            description: $entry->getDescription(),
            status: $entry->getStatus()->value,
            eventType: $entry->getEventType()->value,
            sourceEntityType: $entry->getSourceEntityType(),
            sourceEntityId: $entry->getSourceEntityId(),
            dealId: $entry->getDealId(),
            reversalOfId: $entry->getReversalOfId(),
            lines: $lines,
            totalDebit: $totalDebit,
            totalCredit: $totalCredit,
        );
    }

    private function parseDate(string $value, string $field): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
        if ($parsed === false || $parsed->format('Y-m-d') !== trim($value)) {
            throw OneCInvalidDocumentException::malformed("'{$field}' must be a date in Y-m-d");
        }

        return $parsed;
    }
}
