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

namespace App\Module\Assistant\Application\Service;

use App\Module\Assistant\Domain\Exception\AssistantIntentNotRecognizedException;
use App\Module\Assistant\Domain\Service\AssistantServiceInterface;
use App\Module\Assistant\Domain\ValueObject\AssistantAnswer;
use App\Module\Assistant\Domain\ValueObject\ParsedIntent;
use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Report\Domain\Enum\ForecastRiskLevel;
use App\Module\Report\Domain\Service\AnomalyDetectionServiceInterface;
use App\Module\Report\Domain\Service\CashFlowForecastServiceInterface;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Service\WalletServiceInterface;
use App\Module\Report\Application\Service\AnomalyDetector;
use App\Shared\Domain\Money\MoneyFormatter;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Ассистент-навигатор: переводит распознанный вопрос в вызов существующего
 * сервиса и формулирует ответ текстом + структурированными данными.
 *
 * Никаких LLM — только детерминированные правила (см. AssistantIntentParser).
 */
final readonly class AssistantService implements AssistantServiceInterface
{
    public function __construct(
        private AssistantIntentParser $parser,
        private ReportServiceInterface $reportService,
        private CashFlowForecastServiceInterface $forecastService,
        private AnomalyDetectionServiceInterface $anomalyService,
        private WalletServiceInterface $walletService,
        private TransactionRepositoryInterface $transactionRepository,
        private CurrencyServiceInterface $currencyService,
        private SettingsServiceInterface $settingsService,
    ) {
    }

    public function ask(string $question, ?array $allowedWalletIds = null, ?array $legalEntityFilter = null): AssistantAnswer
    {
        $intent = $this->parser->parse($question);

        if ($intent === null) {
            throw AssistantIntentNotRecognizedException::create();
        }

        return match ($intent->name) {
            'spend_by_category' => $this->spendByCategory($intent, $legalEntityFilter),
            'receivables' => $this->receivables($intent, $legalEntityFilter),
            'forecast' => $this->forecast($intent, $legalEntityFilter),
            'top_counterparties' => $this->topCounterparties($intent, $allowedWalletIds),
            'anomalies' => $this->anomalies($intent, $legalEntityFilter),
            'balances' => $this->balances($allowedWalletIds),
            default => throw AssistantIntentNotRecognizedException::create(),
        };
    }

    /**
     * @param list<int>|null $legalEntityFilter
     */
    private function spendByCategory(ParsedIntent $intent, ?array $legalEntityFilter): AssistantAnswer
    {
        $base = $this->settingsService->getDefaultCurrency();
        $pl = $this->reportService->incomeStatement($intent->from, $intent->to, null, null, $legalEntityFilter);
        $entries = $pl['expenseByCategory'];
        $total = $pl['expense'];
        $subject = $intent->subject;
        $period = $intent->period();
        $periodText = $this->formatPeriod($intent);
        $top = $this->topCategories($entries);
        $names = $this->formatCategories($top, $base);

        // Вопрос без категории («сколько потратили в этом месяце?») — общий итог
        // плюс крупнейшие статьи. Парсер предмет в этом случае не спрашивает.
        if ($subject === null) {
            if ($top === []) {
                $answer = sprintf('За %s расходов нет.', $periodText);
            } else {
                $answer = sprintf(
                    'За %s расходы — %s. Крупнейшие статьи: %s.',
                    $periodText,
                    MoneyFormatter::format($total, $base),
                    $names,
                );
            }

            return new AssistantAnswer(
                'spend_by_category',
                $answer,
                [
                    'period' => $period,
                    'subject' => null,
                    'byCategory' => $top,
                    'totalExpense' => $total,
                    'baseCurrency' => $base,
                ],
                '/reports/income-statement',
            );
        }

        $matched = null;
        foreach ($entries as $entry) {
            if ($this->categoryMatches($entry['categoryName'], $subject)) {
                $matched = $entry;
                break;
            }
        }

        if ($matched === null) {
            if ($top === []) {
                $answer = sprintf('За %s расходов нет.', $periodText);
            } else {
                $answer = sprintf(
                    'За %s не нашёл категорию, похожую на «%s». Крупнейшие расходы: %s.',
                    $periodText,
                    $subject,
                    $names,
                );
            }

            return new AssistantAnswer(
                'spend_by_category',
                $answer,
                [
                    'period' => $period,
                    'subject' => $subject,
                    'topCategories' => $this->presentCategories($top),
                    'totalExpense' => $total,
                    'baseCurrency' => $base,
                ],
                '/reports/income-statement',
            );
        }

        $amount = $matched['amount'];
        $share = $total > 0 ? Rounding::halfUp($amount * 100, $total) : 0;

        return new AssistantAnswer(
            'spend_by_category',
            sprintf(
                'За %s расходы «%s» — %s (%d%% всех расходов).',
                $periodText,
                $matched['categoryName'],
                MoneyFormatter::format($amount, $base),
                $share,
            ),
            [
                'period' => $period,
                'subject' => $subject,
                'categoryId' => $matched['categoryId'],
                'categoryName' => $matched['categoryName'],
                'amount' => $amount,
                'totalExpense' => $total,
                'baseCurrency' => $base,
            ],
            '/reports/income-statement',
        );
    }

    /**
     * Крупнейшие статьи расходов по убыванию суммы (не больше пяти).
     *
     * @param list<array{categoryId: int|null, categoryName: string, amount: int}> $entries
     * @return list<array{categoryId: int|null, categoryName: string, amount: int}>
     */
    private function topCategories(array $entries): array
    {
        usort($entries, static fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);

        return array_slice($entries, 0, 5);
    }

    /**
     * @param list<array{categoryId: int|null, categoryName: string, amount: int}> $entries
     * @return list<array{categoryName: string, amount: int}>
     */
    private function presentCategories(array $entries): array
    {
        $presented = [];
        foreach ($entries as $entry) {
            $presented[] = [
                'categoryName' => $entry['categoryName'],
                'amount' => $entry['amount'],
            ];
        }

        return $presented;
    }

    /**
     * @param list<array{categoryId: int|null, categoryName: string, amount: int}> $entries
     */
    private function formatCategories(array $entries, string $base): string
    {
        $names = [];
        foreach ($entries as $entry) {
            $names[] = $entry['categoryName'] . ' — ' . MoneyFormatter::format($entry['amount'], $base);
        }

        return implode('; ', $names);
    }

    private function formatPeriod(ParsedIntent $intent): string
    {
        return sprintf('период с %s по %s', $intent->from->format('Y-m-d'), $intent->to->format('Y-m-d'));
    }

    /**
     * @param list<int>|null $legalEntityFilter
     */
    private function receivables(ParsedIntent $intent, ?array $legalEntityFilter): AssistantAnswer
    {
        $asOf = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $report = $this->reportService->receivables($asOf, null, null, $legalEntityFilter);
        $total = $report['total'];
        $byCounterparty = $report['byCounterparty'];
        $base = $report['baseCurrency'];

        if ($total <= 0 || $byCounterparty === []) {
            return new AssistantAnswer(
                'receivables',
                'Дебиторской задолженности нет: по счетам всё закрыто.',
                [
                    'asOf' => $asOf->format('Y-m-d'),
                    'total' => 0,
                    'byCounterparty' => [],
                    'baseCurrency' => $base,
                ],
                '/reports/receivables',
            );
        }

        $top = $byCounterparty[0];

        return new AssistantAnswer(
            'receivables',
            sprintf(
                'Нам должны %s. Крупнейший должник — %s (%s), должников: %d.',
                MoneyFormatter::format($total, $base),
                $top['counterpartyName'],
                MoneyFormatter::format($top['amount'], $base),
                count($byCounterparty),
            ),
            [
                'asOf' => $asOf->format('Y-m-d'),
                'total' => $total,
                'byCounterparty' => array_slice($byCounterparty, 0, 5),
                'baseCurrency' => $base,
            ],
            '/reports/receivables',
        );
    }

    /**
     * @param list<int>|null $legalEntityFilter
     */
    private function forecast(ParsedIntent $intent, ?array $legalEntityFilter): AssistantAnswer
    {
        $from = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        // Прогноз всегда начинается сегодня; «до» — из вопроса (или дефолт 30 дней).
        $to = $intent->to > $from ? $intent->to : null;

        $result = $this->forecastService->forecast($from, $to, null, null, $legalEntityFilter);
        $minBalance = MoneyFormatter::format($result->minBalance, $result->baseCurrency);

        $hasWarning = false;
        foreach ($result->days as $day) {
            if ($day->riskLevel !== ForecastRiskLevel::OK) {
                $hasWarning = true;
                break;
            }
        }

        if ($result->firstNegativeDate !== null) {
            $answer = sprintf(
                'Кассовый разрыв: с %s остаток уходит в минус, минимум %s (горизонт %d дн.).',
                $result->firstNegativeDate,
                $minBalance,
                $result->horizon,
            );
        } elseif ($hasWarning) {
            $answer = sprintf(
                'Внимание: в ближайшие %d дней риск кассового разрыва, минимальный остаток %s.',
                $result->horizon,
                $minBalance,
            );
        } else {
            $answer = sprintf(
                'Кассовых разрывов в ближайшие %d дней не ожидается: минимальный остаток %s.',
                $result->horizon,
                $minBalance,
            );
        }

        return new AssistantAnswer('forecast', $answer, $result->toArray(), '/reports/cash-flow-forecast');
    }

    /**
     * @param list<int>|null $allowedWalletIds
     */
    private function topCounterparties(ParsedIntent $intent, ?array $allowedWalletIds): AssistantAnswer
    {
        $base = $this->settingsService->getDefaultCurrency();
        $period = $intent->period();
        $periodText = $period['from'] . '..' . $period['to'];

        $rows = $this->transactionRepository->aggregateTurnoverByCounterparty(
            $intent->from,
            $intent->to,
            $allowedWalletIds,
        );

        /** @var array<int, array{counterpartyId: int, name: string, turnover: int}> $byId */
        $byId = [];
        $missingCurrencies = [];

        foreach ($rows as $row) {
            if ($row->turnover() === 0) {
                continue;
            }

            try {
                $turnover = $this->currencyService->convert($row->turnover(), $row->currency, $base, $intent->to);
            } catch (CurrencyRateNotAvailableException) {
                $missingCurrencies[] = $row->currency;
                continue;
            }

            if (!isset($byId[$row->counterpartyId])) {
                $byId[$row->counterpartyId] = [
                    'counterpartyId' => $row->counterpartyId,
                    'name' => $row->counterpartyName,
                    'turnover' => 0,
                ];
            }
            $byId[$row->counterpartyId]['turnover'] += $turnover;
        }

        $list = array_values($byId);
        usort($list, static fn (array $a, array $b): int => $b['turnover'] <=> $a['turnover']);
        $top = array_slice($list, 0, 5);
        $missingCurrencies = array_values(array_unique($missingCurrencies));

        if ($top === []) {
            $answer = sprintf('За %s операций с контрагентами не нашлось.', $periodText);
        } else {
            $parts = [];
            foreach ($top as $i => $item) {
                $parts[] = sprintf('%d. %s — %s', $i + 1, $item['name'], MoneyFormatter::format($item['turnover'], $base));
            }
            $answer = sprintf('Топ-%d контрагентов по обороту за %s: %s.', count($top), $periodText, implode('; ', $parts));
            if ($missingCurrencies !== []) {
                $answer .= sprintf(
                    ' Валюты без курса на конец периода не учтены: %s.',
                    implode(', ', $missingCurrencies),
                );
            }
        }

        return new AssistantAnswer(
            'top_counterparties',
            $answer,
            [
                'period' => $period,
                'items' => $top,
                'baseCurrency' => $base,
                'currenciesWithoutRate' => $missingCurrencies,
            ],
            'transactions/aggregate-turnover',
        );
    }

    /**
     * @param list<int>|null $legalEntityFilter
     */
    private function anomalies(ParsedIntent $intent, ?array $legalEntityFilter): AssistantAnswer
    {
        $from = $intent->from;
        $to = $intent->to;

        // Окно детектора ограничено MAX_PERIOD_DAYS — длинный вопрос прижимаем.
        if (($to->getTimestamp() - $from->getTimestamp()) > AnomalyDetectionServiceInterface::MAX_PERIOD_DAYS * 86400) {
            $from = $to->modify('-' . AnomalyDetectionServiceInterface::MAX_PERIOD_DAYS . ' days');
        }

        $report = $this->anomalyService->detect(
            $from,
            $to,
            AnomalyDetectionServiceInterface::DEFAULT_K,
            null,
            null,
            $legalEntityFilter,
        );
        $data = $report->toArray();
        $summary = $data['summary'];
        $periodText = $from->format('Y-m-d') . '..' . $to->format('Y-m-d');

        $total = $summary['anomalies'] + $summary['frequencyAnomalies'];

        if ($total === 0) {
            $answer = sprintf('Подозрительных расходов за %s не нашлось.', $periodText);
        } else {
            $answer = sprintf('Найдено %d аномалий за %s.', $total, $periodText);
            $items = $data['items'];
            if ($items !== []) {
                $first = $items[0];
                $reason = $first['reason'] === AnomalyDetector::REASON_FREQUENCY
                    ? 'всплеск частоты операций'
                    : 'сумма заметно выше обычной';
                $subject = (string) ($first['categoryName'] ?? '') !== ''
                    ? (string) $first['categoryName']
                    : (string) ($first['counterpartyName'] ?? '—');
                $answer .= sprintf(
                    ' Например: %s в «%s» (%s) — %s.',
                    MoneyFormatter::format((int) $first['amount'], (string) $first['currency']),
                    $subject,
                    (string) $first['date'],
                    $reason,
                );
            }
        }

        return new AssistantAnswer(
            'anomalies',
            $answer,
            [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'summary' => $summary,
                'items' => array_slice($data['items'], 0, 3),
                'frequency' => array_slice($data['frequency'], 0, 3),
            ],
            '/reports/anomalies',
        );
    }

    /**
     * @param list<int>|null $allowedWalletIds
     */
    private function balances(?array $allowedWalletIds): AssistantAnswer
    {
        $wallets = $this->walletService->findActive();

        if ($allowedWalletIds !== null) {
            $wallets = array_values(array_filter(
                $wallets,
                static fn (Wallet $wallet): bool => in_array((int) $wallet->getId(), $allowedWalletIds, true),
            ));
        }

        if ($wallets === []) {
            return new AssistantAnswer(
                'balances',
                'Активных кошельков нет.',
                ['items' => [], 'note' => 'суммы в валюте кошелька'],
                '/wallets',
            );
        }

        $items = [];
        foreach ($wallets as $wallet) {
            $items[] = [
                'walletId' => (int) $wallet->getId(),
                'name' => $wallet->getName(),
                'currency' => $wallet->getCurrency(),
                'balance' => $this->walletService->getBalance((int) $wallet->getId()),
            ];
        }

        $parts = [];
        foreach (array_slice($items, 0, 10) as $item) {
            $parts[] = $item['name'] . ' — ' . MoneyFormatter::format($item['balance'], $item['currency']);
        }

        return new AssistantAnswer(
            'balances',
            'Остатки на кошельках: ' . implode('; ', $parts) . '.',
            ['items' => $items, 'note' => 'суммы в валюте кошелька'],
            '/wallets',
        );
    }

    private function categoryMatches(string $categoryName, string $subject): bool
    {
        $name = mb_strtolower(trim($categoryName));

        if ($name === '' || $subject === '') {
            return false;
        }

        if (mb_strpos($name, $subject) !== false || mb_strpos($subject, $name) !== false) {
            return true;
        }

        // Грубый стемминг: «аренду» ≈ «Аренда» — общий префикс ≥5 символов
        // (родовые окончания) и почти равная длина (суффиксы вида
        // «Аренда-a1b2c3d4» не должны матчиться на чужой «Аренда-e5f6…»).
        $common = 0;
        $maxLen = max(mb_strlen($name), mb_strlen($subject));
        $limit = min(mb_strlen($name), mb_strlen($subject));
        while ($common < $limit && mb_substr($name, $common, 1) === mb_substr($subject, $common, 1)) {
            $common++;
        }

        return $common >= 5 && $common >= $maxLen - 3;
    }
}
