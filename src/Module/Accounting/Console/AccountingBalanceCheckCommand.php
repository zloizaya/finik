<?php

declare(strict_types=1);

namespace App\Module\Accounting\Console;

use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function count;
use function sprintf;

/**
 * Ежедневная проверка баланса: ищет проведённые проводки, где сумма дебета
 * не равна сумме кредита. В норме таких записей нет (инвариант
 * PostingService); расхождения означают порчу данных или обход сервиса.
 */
#[AsCommand(
    name: 'accounting:check-balances',
    description: 'Check posted accounting entries for debit/credit imbalance',
)]
final class AccountingBalanceCheckCommand extends Command
{
    public function __construct(
        private readonly AccountingEntryRepositoryInterface $entries,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $unbalanced = $this->entries->findUnbalancedPosted();

        if ($unbalanced === []) {
            $output->writeln('Accounting balance check: OK, no unbalanced posted entries.');

            return Command::SUCCESS;
        }

        $output->writeln(sprintf(
            '<error>Accounting balance check: %d unbalanced posted entries.</error>',
            count($unbalanced),
        ));

        foreach ($unbalanced as $row) {
            $output->writeln(sprintf(
                'Entry %d: debit=%d credit=%d (diff=%d)',
                $row['entryId'],
                $row['debit'],
                $row['credit'],
                $row['debit'] - $row['credit'],
            ));
        }

        return Command::FAILURE;
    }
}
