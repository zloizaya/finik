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

namespace App\Module\Vat\Console;

use App\Module\Vat\Domain\Service\VatRetroServiceInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Dry-run ретро-разбора НДС из консоли.
 *
 * Печатает предложения по ставкам (ничего не меняет) и сводку — для
 * аудита периодов до запуска `POST /vat/retro-apply` из интерфейса.
 */
#[AsCommand(
    name: 'vat:retro-analyze',
    description: 'Dry-run retro VAT analysis for transactions in the given period',
)]
final class VatRetroAnalyzeCommand extends Command
{
    public function __construct(
        private readonly VatRetroServiceInterface $vatRetroService,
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
                'Start of period (Y-m-d, default: −' . VatRetroServiceInterface::DEFAULT_PERIOD_DAYS . ' days)',
            )
            ->addOption(
                'to',
                null,
                InputOption::VALUE_REQUIRED,
                'End of period (Y-m-d, default: today)',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $to = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $toOption = $input->getOption('to');
        if ($toOption !== null && $toOption !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $toOption);
            if ($parsed === false) {
                $output->writeln('<error>Invalid --to date. Expected Y-m-d.</error>');
                return Command::FAILURE;
            }
            $to = $parsed;
        }

        $from = $to->modify('-' . VatRetroServiceInterface::DEFAULT_PERIOD_DAYS . ' days');
        $fromOption = $input->getOption('from');
        if ($fromOption !== null && $fromOption !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $fromOption);
            if ($parsed === false) {
                $output->writeln('<error>Invalid --from date. Expected Y-m-d.</error>');
                return Command::FAILURE;
            }
            $from = $parsed;
        }

        try {
            $report = $this->vatRetroService->analyze($from, $to);
        } catch (InvalidArgumentException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');
            return Command::FAILURE;
        }

        foreach ($report->suggestions as $suggestion) {
            $current = $suggestion->currentRate === null
                ? '—'
                : (string) $suggestion->currentRate . ($suggestion->currentIncluded ? '%' : '% (не включён)');
            $output->writeln(sprintf(
                '  #%d %s %s: %s → <comment>%d%%</comment> [%s, confidence %.2f] — %s',
                $suggestion->transactionId,
                $suggestion->date,
                number_format($suggestion->amount / 100, 2, '.', ' '),
                $current,
                $suggestion->suggestedRate,
                $suggestion->matchedRule,
                $suggestion->confidence,
                $suggestion->reason,
            ));
        }

        $summary = $report->toArray()['summary'];
        $output->writeln(sprintf(
            '<info>Retro VAT analysis for %s..%s: total=%d suggested=%d unchanged=%d noRule=%d%s.</info>',
            $from->format('Y-m-d'),
            $to->format('Y-m-d'),
            $summary['total'],
            $summary['suggested'],
            $summary['unchanged'],
            $summary['noRule'],
            $summary['truncated'] ? ' truncated' : '',
        ));

        return Command::SUCCESS;
    }
}
