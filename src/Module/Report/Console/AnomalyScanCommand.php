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

namespace App\Module\Report\Console;

use App\Module\Report\Application\Service\AnomalyDetector;
use App\Module\Report\Domain\Service\AnomalyDetectionServiceInterface;
use App\Shared\Event\BusinessEvent;
use DateTimeImmutable;
use DateTimeZone;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Скан детектора аномалий расходов (cron).
 *
 * По умолчанию проверяется один вчерашний день (периоды по умолчанию
 * 30 дней в API здесь неуместны — сканежедневный). На каждую аномальную
 * сумму эмитится `anomaly.detected` с dedupe `anomaly:amount:{id}:{scope}`
 * (не дублируется при повторных сканах), на всплеск частоты —
 * `anomaly:frequency:{scope}:{groupId}:{date}`.
 */
#[AsCommand(
    name: 'anomaly:scan',
    description: 'Emit anomaly.detected events for expense anomalies in the given period',
)]
final class AnomalyScanCommand extends Command
{
    public function __construct(
        private readonly AnomalyDetectionServiceInterface $anomalyService,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'from',
                null,
                InputOption::VALUE_REQUIRED,
                'Start of checked window (Y-m-d, default: yesterday)',
            )
            ->addOption(
                'to',
                null,
                InputOption::VALUE_REQUIRED,
                'End of checked window (Y-m-d, default: same as --from)',
            )
            ->addOption(
                'k',
                null,
                InputOption::VALUE_REQUIRED,
                'Threshold multiplier k·σ 1..10 (default: ' . AnomalyDetector::DEFAULT_K . ')',
            )
            ->addOption(
                'category',
                null,
                InputOption::VALUE_REQUIRED,
                'Restrict the sample to a single category id',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $yesterday = new DateTimeImmutable('yesterday', new DateTimeZone('UTC'));

        $from = $yesterday;
        $fromOption = $input->getOption('from');
        if ($fromOption !== null && $fromOption !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $fromOption);
            if ($parsed === false) {
                $output->writeln('<error>Invalid --from date. Expected Y-m-d.</error>');
                return Command::FAILURE;
            }
            $from = $parsed;
        }

        $to = $from;
        $toOption = $input->getOption('to');
        if ($toOption !== null && $toOption !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $toOption);
            if ($parsed === false) {
                $output->writeln('<error>Invalid --to date. Expected Y-m-d.</error>');
                return Command::FAILURE;
            }
            $to = $parsed;
        }

        $k = AnomalyDetector::DEFAULT_K;
        $kOption = $input->getOption('k');
        if ($kOption !== null && $kOption !== '') {
            if (!ctype_digit((string) $kOption)) {
                $output->writeln('<error>Invalid --k. Expected an integer 1..10.</error>');
                return Command::FAILURE;
            }
            $k = (int) $kOption;
            if ($k < 1 || $k > 10) {
                $output->writeln('<error>--k must be between 1 and 10.</error>');
                return Command::FAILURE;
            }
        }

        $categoryId = null;
        $categoryOption = $input->getOption('category');
        if ($categoryOption !== null && $categoryOption !== '') {
            if (!ctype_digit((string) $categoryOption)) {
                $output->writeln('<error>Invalid --category. Expected a category id.</error>');
                return Command::FAILURE;
            }
            $categoryId = (int) $categoryOption;
        }

        try {
            $report = $this->anomalyService->detect($from, $to, $k, $categoryId);
        } catch (\InvalidArgumentException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');
            return Command::FAILURE;
        }

        $amountCount = 0;
        foreach ($report->items as $item) {
            $scopeName = $item->scope === AnomalyDetector::SCOPE_CATEGORY
                ? ($item->categoryName ?? '—')
                : ($item->counterpartyName ?? '—');

            $this->eventDispatcher->dispatch(new BusinessEvent(
                'anomaly.detected',
                [
                    'transactionId' => $item->transactionId,
                    'date' => $item->date,
                    'scope' => $item->scope,
                    'scopeName' => $scopeName,
                    'categoryId' => $item->categoryId,
                    'counterpartyId' => $item->counterpartyId,
                    'amount' => $item->amount,
                    'currency' => $item->currency,
                    'mean' => $item->mean,
                    'stddev' => $item->stddev,
                    'deviation' => $item->deviation,
                    'sampleSize' => $item->sampleSize,
                    'reason' => $item->reason,
                ],
                'anomaly:amount:' . $item->transactionId . ':' . $item->scope,
            ));
            $amountCount++;
        }

        $frequencyCount = 0;
        foreach ($report->frequency as $item) {
            $this->eventDispatcher->dispatch(new BusinessEvent(
                'anomaly.detected',
                [
                    'date' => $item->date,
                    'scope' => $item->scope,
                    'scopeName' => $item->groupName ?? '—',
                    'groupId' => $item->groupId,
                    'count' => $item->count,
                    'meanCount' => $item->meanCount,
                    'stddevCount' => $item->stddevCount,
                    'sampleSize' => $item->sampleSize,
                    'reason' => $item->reason,
                ],
                'anomaly:frequency:' . $item->scope . ':' . $item->groupId . ':' . $item->date,
            ));
            $frequencyCount++;
        }

        $output->writeln(
            "<info>Anomalies for {$from->format('Y-m-d')}..{$to->format('Y-m-d')}: "
            . "amount={$amountCount} frequency={$frequencyCount} "
            . "(checked {$report->checkedTransactions}).</info>",
        );

        return Command::SUCCESS;
    }
}
