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

namespace App\Module\Export\Application\Service;

use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Export\Domain\Service\ExportServiceInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use DateTimeImmutable;

use function array_map;
use function implode;
use function in_array;
use function json_encode;
use function str_contains;
use function str_replace;
use function strtoupper;
use function trim;

use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_UNICODE;
use const PHP_EOL;

final class ExportService implements ExportServiceInterface
{
    private const FORMAT_JSON = 'JSON';

    private const CSV_HEADER = ['date', 'amount', 'counterparty', 'purpose', 'vatRate'];

    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly SettingsServiceInterface $settingsService,
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
    ) {
    }

    public function collect(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = [];

        foreach ($this->transactionRepository->findByPeriod($from, $to) as $transaction) {
            if ($transaction->getTransferGroupId() !== null) {
                continue;
            }

            $sign = $transaction->getType() === Transaction::TYPE_INCOME ? 1 : -1;

            $rows[] = [
                'date' => $transaction->getDate()->format('Y-m-d'),
                'amount' => $sign * $transaction->getAmount(),
                'counterparty' => $this->counterpartyName($transaction),
                'purpose' => $transaction->getDescription(),
                'vatRate' => $transaction->getVatRate(),
            ];
        }

        return $rows;
    }

    public function export(DateTimeImmutable $from, DateTimeImmutable $to, ?string $format = null): string
    {
        $rows = $this->collect($from, $to);

        return strtoupper($format ?? $this->settingsService->getExportFormat()) === self::FORMAT_JSON
            ? $this->toJson($rows)
            : $this->toCsv($rows);
    }

    private function toJson(array $rows): string
    {
        return (string) json_encode(
            $rows,
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT,
        );
    }

    /**
     * @param list<array{
     *     date: string,
     *     amount: int,
     *     counterparty: string|null,
     *     purpose: string|null,
     *     vatRate: int|null
     * }> $rows
     */
    private function toCsv(array $rows): string
    {
        $lines = [self::CSV_HEADER];

        foreach ($rows as $row) {
            $lines[] = [
                $row['date'],
                (string) $row['amount'],
                $this->escapeCsv($row['counterparty'] ?? ''),
                $this->escapeCsv($row['purpose'] ?? ''),
                $row['vatRate'] === null ? '' : (string) $row['vatRate'],
            ];
        }

        return implode(
            PHP_EOL,
            array_map(
                static fn(array $line): string => implode(';', $line),
                $lines,
            ),
        );
    }

    private function counterpartyName(Transaction $transaction): ?string
    {
        $counterpartyId = $transaction->getCounterpartyId();
        if ($counterpartyId === null) {
            return null;
        }

        return $this->counterpartyRepository->findById($counterpartyId)?->getName();
    }

    private function escapeCsv(string $value): string
    {
        $trimmed = trim($value);

        // CSV formula injection (REPORT #13): нейтрализуем опасные префиксы
        // (=, +, -, @, tab, CR), которые Excel/LibreOffice интерпретируют
        // как формулу. Апостроф — «щит»: Excel показывает значение как текст.
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $trimmed = "'" . $trimmed;
        }

        if (!str_contains($trimmed, ';') && !str_contains($trimmed, '"')
            && !str_contains($trimmed, PHP_EOL) && !str_contains($trimmed, "\r")) {
            return $trimmed;
        }

        return '"' . str_replace('"', '""', $trimmed) . '"';
    }
}