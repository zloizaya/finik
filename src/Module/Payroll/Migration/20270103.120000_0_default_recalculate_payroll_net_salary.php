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

namespace App\Module\Payroll\Migration;

use App\Module\Payroll\Domain\Service\PayrollSnapshotRecalculator;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Module\Payroll\Domain\ValueObject\PayrollYearToDate;
use Cycle\Migrations\Migration;
use JsonException;
use Throwable;

use function array_key_exists;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function max;
use function preg_match;
use function substr;
use function trim;

use const JSON_THROW_ON_ERROR;

/**
 * Пересчитывает существующие невыплаченные начисления ФОТ под новую
 * трактовку оклада «на руки» (net): оклад из карточки/договора — сумма
 * после НДФЛ, гросс подбирается gross-up, взносы считаются с полного гросса.
 *
 * Пересчитываются только `status = 'calculated'`. Выплаченные и отменённые
 * записи не меняются, но выплаченные участвуют в накопленном YTD следующих
 * периодов своими сохранёнными значениями. Снимок `breakdown` уже содержит
 * все исходные данные расчёта, поэтому миграция не зависит от DI-контейнера.
 * Повторный запуск безопасен: снимки с `salarySemantics = 'net'` пропускаются.
 */
class OrmDefaultRecalculatePayrollNetSalary extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    /**
     * Конфигурация по умолчанию — как fallback в PayrollService, когда
     * политика не найдена.
     *
     * @var array<string, mixed>
     */
    private const DEFAULT_POLICY_CONFIG = [
        'ndflBrackets' => [['upToKopecks' => null, 'rateBps' => 1300]],
        'contributionBaseLimitKopecks' => 0,
        'contributionTariffs' => [
            ['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510],
        ],
    ];

    public function up(): void
    {
        $recalculator = new PayrollSnapshotRecalculator();
        $policies = $this->loadPolicies();

        $rows = $this->database()->query(
            <<<'SQL'
                SELECT id, employee_id, period_end, gross_amount, ndfl, contributions, net_amount,
                       deduction_amount, policy_id, breakdown, status
                FROM public.payroll_payments
                WHERE status <> 'cancelled'
                ORDER BY employee_id ASC, period_end ASC, id ASC
            SQL,
        )->fetchAll();

        $currentEmployeeId = null;
        $currentYear = null;
        $currentPeriodEnd = null;
        $ytdTaxableBase = 0;
        $ytdNdfl = 0;
        $ytdContributionBase = 0;
        $ytdContributions = 0;
        /** @var list<array{taxableBase: int, contributionBase: int, ndfl: int, contributions: int}> $pending */
        $pending = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $employeeId = (int) $row['employee_id'];
            $periodEnd = (string) $row['period_end'];
            $year = substr($periodEnd, 0, 4);

            if ($employeeId !== $currentEmployeeId || $year !== $currentYear) {
                $currentEmployeeId = $employeeId;
                $currentYear = $year;
                $currentPeriodEnd = null;
                $ytdTaxableBase = 0;
                $ytdNdfl = 0;
                $ytdContributionBase = 0;
                $ytdContributions = 0;
                $pending = [];
            }

            if ($currentPeriodEnd !== null && $periodEnd !== $currentPeriodEnd) {
                foreach ($pending as $addition) {
                    $ytdTaxableBase += $addition['taxableBase'];
                    $ytdNdfl += $addition['ndfl'];
                    $ytdContributionBase += $addition['contributionBase'];
                    $ytdContributions += $addition['contributions'];
                }
                $pending = [];
            }
            $currentPeriodEnd = $periodEnd;

            $addition = $this->processRow(
                $recalculator,
                $row,
                $policies,
                new PayrollYearToDate($ytdTaxableBase, $ytdNdfl, $ytdContributionBase, $ytdContributions),
            );
            $pending[] = $addition;
        }
    }

    public function down(): void
    {
        // Перерасчёт данных необратим: исходные суммы перезаписаны в снимке.
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array{
     *     byId: array<int, array<string, mixed>>,
     *     effective: list<array{id: int, status: string, effectiveFrom: string, config: array<string, mixed>}>
     * } $policies
     * @return array{taxableBase: int, contributionBase: int, ndfl: int, contributions: int}
     */
    private function processRow(
        PayrollSnapshotRecalculator $recalculator,
        array $row,
        array $policies,
        PayrollYearToDate $priorYtd,
    ): array {
        $grossAmount = (int) $row['gross_amount'];
        $ndfl = (int) $row['ndfl'];
        $contributions = (int) $row['contributions'];
        $breakdown = $this->decodeJson($row['breakdown'] ?? null);

        $existing = [
            'taxableBase' => $breakdown !== null
                ? ($this->nestedInt($breakdown, ['ndfl', 'monthlyTaxableIncome']) ?? $grossAmount)
                : $grossAmount,
            'contributionBase' => $breakdown !== null
                ? ($this->nestedInt($breakdown, ['contributions', 'base']) ?? $grossAmount)
                : $grossAmount,
            'ndfl' => $ndfl,
            'contributions' => $contributions,
        ];

        if (
            (string) $row['status'] !== 'calculated'
            || $breakdown === null
            || ($breakdown['salarySemantics'] ?? null) === 'net'
        ) {
            return $existing;
        }

        $policyId = ($row['policy_id'] ?? null) !== null ? (int) $row['policy_id'] : null;
        $configArray = $this->configForRow($policyId, (string) $row['period_end'], $policies);
        try {
            $config = PayrollPolicyConfig::fromArray($configArray);
        } catch (Throwable) {
            return $existing;
        }

        $result = $recalculator->recalculate($breakdown, $config, $priorYtd, $policyId);
        if ($result === null) {
            return $existing;
        }

        $amount = $result->amount;
        $deduction = max(0, (int) ($row['deduction_amount'] ?? 0));
        $payable = max(0, $amount->net - $deduction);

        $this->database()->execute(
            <<<'SQL'
                UPDATE public.payroll_payments
                SET gross_amount = :gross,
                    ndfl = :ndfl,
                    contributions = :contributions,
                    net_amount = :net,
                    payable_amount = :payable,
                    breakdown = CAST(:breakdown AS jsonb),
                    recalculated_at = CURRENT_TIMESTAMP,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND status = 'calculated'
            SQL,
            [
                'gross' => $amount->gross,
                'ndfl' => $amount->ndfl,
                'contributions' => $amount->contributions,
                'net' => $amount->net,
                'payable' => $payable,
                'breakdown' => json_encode($result->breakdown, JSON_THROW_ON_ERROR),
                'id' => (int) $row['id'],
            ],
        );

        return [
            'taxableBase' => $this->nestedInt($result->breakdown, ['ndfl', 'monthlyTaxableIncome']) ?? $amount->gross,
            'contributionBase' => $this->nestedInt($result->breakdown, ['contributions', 'base']) ?? $amount->gross,
            'ndfl' => $amount->ndfl,
            'contributions' => $amount->contributions,
        ];
    }

    /**
     * @return array{
     *     byId: array<int, array<string, mixed>>,
     *     effective: list<array{id: int, status: string, effectiveFrom: string, config: array<string, mixed>}>
     * }
     */
    private function loadPolicies(): array
    {
        $byId = [];
        $effective = [];

        $rows = $this->database()->query(
            'SELECT id, status, effective_from, config FROM public.payroll_policies ORDER BY effective_from DESC, id DESC',
        )->fetchAll();

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $config = $this->decodeJson($row['config'] ?? null);
            if ($config === null) {
                continue;
            }
            $id = (int) $row['id'];
            $byId[$id] = $config;
            $effective[] = [
                'id' => $id,
                'status' => (string) $row['status'],
                'effectiveFrom' => (string) $row['effective_from'],
                'config' => $config,
            ];
        }

        return ['byId' => $byId, 'effective' => $effective];
    }

    /**
     * @param array{
     *     byId: array<int, array<string, mixed>>,
     *     effective: list<array{id: int, status: string, effectiveFrom: string, config: array<string, mixed>}>
     * } $policies
     * @return array<string, mixed>
     */
    private function configForRow(?int $policyId, string $periodEnd, array $policies): array
    {
        if ($policyId !== null && isset($policies['byId'][$policyId])) {
            return $policies['byId'][$policyId];
        }

        foreach ($policies['effective'] as $policy) {
            if ($policy['status'] === 'active' && $policy['effectiveFrom'] <= $periodEnd) {
                return $policy['config'];
            }
        }

        return self::DEFAULT_POLICY_CONFIG;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(mixed $raw): ?array
    {
        if (is_string($raw)) {
            if (trim($raw) === '') {
                return null;
            }
            try {
                $raw = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return null;
            }
        }
        if (!is_array($raw)) {
            return null;
        }
        $result = [];
        foreach ($raw as $key => $value) {
            if (!is_string($key)) {
                return null;
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $path
     */
    private function nestedInt(array $data, array $path): ?int
    {
        $current = $data;
        foreach ($path as $key) {
            if (!is_array($current) || !array_key_exists($key, $current)) {
                return null;
            }
            $current = $current[$key];
        }

        if (is_int($current)) {
            return $current;
        }
        if (is_string($current) && preg_match('/^-?\d+$/', $current) === 1) {
            return (int) $current;
        }

        return null;
    }
}
