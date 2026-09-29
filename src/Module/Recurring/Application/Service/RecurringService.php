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

namespace App\Module\Recurring\Application\Service;

use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Recurring\Domain\Entity\RecurringRule;
use App\Module\Recurring\Domain\Enum\RecurrenceFrequency;
use App\Module\Recurring\Domain\Exception\RecurringRuleNotFoundException;
use App\Module\Recurring\Domain\Exception\RecurringRuleStateException;
use App\Module\Recurring\Domain\Repository\RecurringRuleRepositoryInterface;
use App\Module\Recurring\Domain\Service\RecurringServiceInterface;
use App\Module\Recurring\Domain\ValueObject\RecurringRunResult;
use App\Module\Recurring\Domain\ValueObject\TransactionTemplate;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

use function array_key_exists;
use function count;
use function in_array;
use function is_bool;
use function is_int;
use function max;
use function sprintf;

final class RecurringService implements RecurringServiceInterface
{
    /** Предохранитель от бесконечного цикла при генерации вхождений. */
    private const MAX_ITERATIONS = 5000;

    public function __construct(
        private readonly RecurringRuleRepositoryInterface $recurringRuleRepository,
        private readonly TransactionServiceInterface $transactionService,
        private readonly WalletRepositoryInterface $wallets,
        private readonly CategoryRepositoryInterface $categories,
    ) {
    }

    public function findAll(?bool $isActive = null, ?string $frequency = null): array
    {
        return $this->recurringRuleRepository->findAll($isActive, $frequency);
    }

    public function findById(int $id): ?RecurringRule
    {
        return $this->recurringRuleRepository->findById($id);
    }

    public function create(
        string $name,
        string $frequency,
        int $interval,
        ?int $dayOfWeek,
        ?int $dayOfMonth,
        DateTimeImmutable $startDate,
        ?DateTimeImmutable $endDate,
        TransactionTemplate $template,
        bool $autoCreate,
        bool $isActive = true,
    ): RecurringRule {
        $startDate = $this->toDate($startDate);
        $endDate = $endDate !== null ? $this->toDate($endDate) : null;
        if ($endDate !== null && $endDate < $startDate) {
            throw new InvalidArgumentException('endDate must not be earlier than startDate.');
        }

        $this->assertTemplateTargets($template);
        $rule = new RecurringRule(
            name: $name,
            frequency: $frequency,
            startDate: $startDate,
            nextRunAt: $startDate,
            template: $template,
            interval: $interval,
            dayOfWeek: $dayOfWeek,
            dayOfMonth: $dayOfMonth,
            endDate: $endDate,
            autoCreate: $autoCreate,
            isActive: $isActive,
        );
        $this->recomputeNextRunAt($rule);
        $this->recurringRuleRepository->save($rule);

        return $rule;
    }

    public function update(int $id, array $fields): RecurringRule
    {
        $rule = $this->getRequired($id);
        $scheduleChanged = false;

        if (array_key_exists('name', $fields)) {
            $rule->rename((string) $fields['name']);
        }
        if (array_key_exists('template', $fields)) {
            $template = $fields['template'];
            if (!$template instanceof TransactionTemplate) {
                throw new RuntimeException('Recurring rule template must be a TransactionTemplate instance.');
            }
            $this->assertTemplateTargets($template);
            $rule->changeTemplate($template);
        }
        if (array_key_exists('autoCreate', $fields)) {
            $rule->setAutoCreate($this->toBool($fields['autoCreate'], 'autoCreate'));
        }
        if (array_key_exists('isActive', $fields)) {
            $rule->setActive($this->toBool($fields['isActive'], 'isActive'));
        }

        if (array_key_exists('frequency', $fields)) {
            $frequency = (string) $fields['frequency'];
            if ($frequency !== $rule->getFrequency()) {
                if (!in_array($frequency, RecurrenceFrequency::values(), true)) {
                    throw new InvalidArgumentException("Unknown recurrence frequency: {$frequency}.");
                }
                $rule->changeFrequency($frequency);
                $scheduleChanged = true;
            }
        }
        if (array_key_exists('interval', $fields)) {
            $rule->changeInterval((int) $fields['interval']);
            $scheduleChanged = true;
        }
        if (array_key_exists('dayOfWeek', $fields)) {
            $rule->changeDayOfWeek($fields['dayOfWeek'] === null || $fields['dayOfWeek'] === ''
                ? null
                : (int) $fields['dayOfWeek']);
            $scheduleChanged = true;
        }
        if (array_key_exists('dayOfMonth', $fields)) {
            $rule->changeDayOfMonth($fields['dayOfMonth'] === null || $fields['dayOfMonth'] === ''
                ? null
                : (int) $fields['dayOfMonth']);
            $scheduleChanged = true;
        }
        if (array_key_exists('startDate', $fields)) {
            $rule->changeStartDate($this->toDate(new DateTimeImmutable((string) $fields['startDate'])));
            $scheduleChanged = true;
        }
        if (array_key_exists('endDate', $fields)) {
            $endDate = $fields['endDate'] instanceof DateTimeImmutable
                ? $this->toDate($fields['endDate'])
                : null;
            $rule->changeEndDate($endDate);
            $scheduleChanged = true;
        }

        if ($scheduleChanged) {
            $this->recomputeNextRunAt($rule);
        }

        $this->recurringRuleRepository->save($rule);

        return $rule;
    }

    public function delete(int $id): void
    {
        $rule = $this->getRequired($id);
        $this->recurringRuleRepository->delete($rule);
    }

    public function toggle(int $id, bool $isActive): RecurringRule
    {
        $rule = $this->getRequired($id);
        $rule->setActive($isActive);
        $this->recurringRuleRepository->save($rule);

        return $rule;
    }

    public function runNow(int $id, ?DateTimeImmutable $asOf = null): RecurringRule
    {
        $rule = $this->getRequired($id);
        $date = $this->toDate($asOf ?? new DateTimeImmutable());
        $this->createTransaction($rule, $date);
        $this->advanceAfter($rule, $date);
        $this->recurringRuleRepository->save($rule);

        return $rule;
    }

    public function runDue(DateTimeImmutable $asOf, ?array $onlyRuleIds = null): RecurringRunResult
    {
        $date = $this->toDate($asOf);
        $rules = $this->recurringRuleRepository->findDue($date);
        if ($onlyRuleIds !== null) {
            $rules = array_values(array_filter(
                $rules,
                static fn(RecurringRule $rule): bool => in_array($rule->getId(), $onlyRuleIds, true),
            ));
        }
        $deactivated = 0;
        $created = 0;

        foreach ($rules as $rule) {
            foreach ($this->occurrencesBetween($rule, $rule->getNextRunAt(), $date) as $occurrence) {
                $this->createTransaction($rule, $occurrence);
                $created++;
            }
            $this->advanceAfter($rule, $date);
            if (!$rule->isActive()) {
                $deactivated++;
            }
            $this->recurringRuleRepository->save($rule);
        }

        return new RecurringRunResult(
            rulesDue: count($rules),
            transactionsCreated: $created,
            rulesDeactivated: $deactivated,
        );
    }

    /**
     * Сдвигает nextRunAt на первое вхождение после $after; если правило вышло
     * за endDate — деактивирует его.
     */
    private function advanceAfter(RecurringRule $rule, DateTimeImmutable $after): void
    {
        $next = $this->nextOccurrenceAfter($rule, $after);
        if ($next === null) {
            $rule->setActive(false);
            $rule->moveNextRunTo($rule->getEndDate() ?? $after);
            return;
        }
        $rule->moveNextRunTo($next);
    }

    /** Пересчитывает nextRunAt от startDate (первое вхождение >= startDate). */
    private function recomputeNextRunAt(RecurringRule $rule): void
    {
        $startDate = $this->toDate($rule->getStartDate());
        $first = $this->nextOccurrenceAfter($rule, $this->modifyDays($startDate, -1));
        if ($first === null) {
            $rule->setActive(false);
            $rule->moveNextRunTo($rule->getEndDate() ?? $startDate);
            return;
        }
        $rule->moveNextRunTo($first);
    }

    private function createTransaction(RecurringRule $rule, DateTimeImmutable $date): void
    {
        $template = $rule->getTemplate();
        switch ($template->getType()) {
            case 'income':
                $this->transactionService->createIncome(
                    walletId: $template->getWalletId(),
                    amount: $template->getAmount(),
                    date: $this->toDate($date),
                    categoryId: $template->getCategoryId(),
                    description: $template->getDescription(),
                    vatRate: $template->getVatRate(),
                    counterpartyId: $template->getCounterpartyId(),
                );
                break;
            case 'expense':
                $this->transactionService->createExpense(
                    walletId: $template->getWalletId(),
                    amount: $template->getAmount(),
                    date: $this->toDate($date),
                    categoryId: $template->getCategoryId(),
                    description: $template->getDescription(),
                    vatRate: $template->getVatRate(),
                    counterpartyId: $template->getCounterpartyId(),
                );
                break;
            default:
                throw RecurringRuleStateException::invalidTemplate(
                    "unknown type '{$template->getType()}'.",
                );
        }
    }

    /**
     * @return list<DateTimeImmutable> Все вхождения правила в диапазоне [from; to]
     *                                 (границы включительно, с учётом endDate).
     */
    private function occurrencesBetween(
        RecurringRule $rule,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        $from = $this->toDate($from);
        $to = $this->toDate($to);
        $endDate = $rule->getEndDate();
        $to = $endDate !== null && $this->toDate($endDate) < $to ? $this->toDate($endDate) : $to;

        $result = [];
        $cursor = $this->firstOccurrence($rule);
        $iterations = 0;
        while ($cursor <= $to) {
            if (++$iterations > self::MAX_ITERATIONS) {
                break;
            }
            if ($cursor >= $from && $this->matchesPattern($rule, $cursor)) {
                $result[] = $cursor;
            }
            $cursor = $this->advance($rule, $cursor);
        }

        return $result;
    }

    /** Первое вхождение правила (строго после $after) или null, если период закончился. */
    private function nextOccurrenceAfter(RecurringRule $rule, DateTimeImmutable $after): ?DateTimeImmutable
    {
        $after = $this->toDate($after);
        $endDate = $rule->getEndDate();
        $cursor = $this->firstOccurrence($rule);
        $iterations = 0;

        while (true) {
            if (++$iterations > self::MAX_ITERATIONS) {
                return null;
            }
            if ($endDate !== null && $cursor > $this->toDate($endDate)) {
                return null;
            }
            if ($cursor > $after && $this->matchesPattern($rule, $cursor)) {
                return $this->toDate($cursor);
            }
            $cursor = $this->advance($rule, $cursor);
        }
    }

    /** Стартовый курсор перебора: startDate, для weekly — выровненный на dayOfWeek. */
    private function firstOccurrence(RecurringRule $rule): DateTimeImmutable
    {
        $cursor = $this->toDate($rule->getStartDate());
        $dayOfWeek = $rule->getDayOfWeek();
        if ($rule->getFrequency() === RecurrenceFrequency::WEEKLY->value && $dayOfWeek !== null) {
            $offset = ($dayOfWeek - (int) $cursor->format('N') + 7) % 7;
            if ($offset > 0) {
                $cursor = $this->modifyDays($cursor, $offset);
            }
        }

        return $cursor;
    }

    private function matchesPattern(RecurringRule $rule, DateTimeImmutable $date): bool
    {
        if ($rule->getDayOfWeek() !== null && (int) $date->format('N') !== $rule->getDayOfWeek()) {
            return false;
        }
        if ($rule->getDayOfMonth() !== null && (int) $date->format('j') !== $rule->getDayOfMonth()) {
            return false;
        }

        return true;
    }

    private function advance(RecurringRule $rule, DateTimeImmutable $cursor): DateTimeImmutable
    {
        $interval = max(1, $rule->getInterval());
        $frequency = $rule->getFrequency();

        if ($frequency === RecurrenceFrequency::DAILY->value) {
            return $this->modifyDays($cursor, $interval);
        }
        if ($frequency === RecurrenceFrequency::WEEKLY->value) {
            return $this->modifyDays($cursor, $interval * 7);
        }

        $months = match ($frequency) {
            RecurrenceFrequency::QUARTERLY->value => $interval * 3,
            RecurrenceFrequency::YEARLY->value => $interval * 12,
            default => $interval,
        };

        return $this->advanceMonths($rule, $cursor, $months);
    }

    /**
     * Месячный шаг с фиксированным якорем дня (dayOfMonth ?? день startDate):
     * результат не зависит от дня текущего курсора, поэтому серия не «уплывает»
     * после клампинга к последнему дню короткого месяца.
     */
    private function advanceMonths(
        RecurringRule $rule,
        DateTimeImmutable $cursor,
        int $months,
    ): DateTimeImmutable {
        $anchorDay = $rule->getDayOfMonth() ?? (int) $this->toDate($rule->getStartDate())->format('j');
        $year = (int) $cursor->format('Y');
        $month = (int) $cursor->format('n') + $months;
        $year += intdiv($month - 1, 12);
        $month = (($month - 1) % 12) + 1;
        $daysInMonth = (int) $this->toDate(new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC')))
            ->format('t');
        $day = $anchorDay <= $daysInMonth ? $anchorDay : $daysInMonth;

        $result = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            sprintf('%04d-%02d-%02d', $year, $month, $day),
            new DateTimeZone('UTC'),
        );

        if (!$result instanceof DateTimeImmutable) {
            throw new RecurringRuleStateException('Cannot advance month date.');
        }

        return $result;
    }

    private function modifyDays(DateTimeImmutable $date, int $days): DateTimeImmutable
    {
        $result = $this->toDate($date)->modify(sprintf('%+d days', $days));

        return $result instanceof DateTimeImmutable
            ? $result
            : throw new RecurringRuleStateException('Cannot advance date.');
    }

    /** Нормализует дату к UTC-полуночи того же дня (безопасная арифметика дат). */
    private function toDate(DateTimeImmutable $date): DateTimeImmutable
    {
        $result = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $date->format('Y-m-d'),
            new DateTimeZone('UTC'),
        );

        if (!$result instanceof DateTimeImmutable) {
            throw new RecurringRuleStateException(
                'Cannot normalize date ' . $date->format('Y-m-d') . '.',
            );
        }

        return $result;
    }

    private function getRequired(int $id): RecurringRule
    {
        $rule = $this->recurringRuleRepository->findById($id);
        if ($rule === null) {
            throw RecurringRuleNotFoundException::forId($id);
        }

        return $rule;
    }

    /** Проверяет, что целевые объекты шаблона существуют. */
    private function assertTemplateTargets(TransactionTemplate $template): void
    {
        if ($this->wallets->findById($template->getWalletId()) === null) {
            throw WalletNotFoundException::forId($template->getWalletId());
        }
        if ($template->getCategoryId() !== null && $this->categories->findById($template->getCategoryId()) === null) {
            throw CategoryNotFoundException::forId($template->getCategoryId());
        }
    }

    private function toBool(mixed $value, string $field): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) && ($value === 0 || $value === 1)) {
            return $value === 1;
        }

        throw new InvalidArgumentException("Field {$field} must be a boolean.");
    }
}