<?php

declare(strict_types=1);

namespace App\Module\Tax\Console;

use App\Module\Tax\Domain\Service\TaxCalendarServiceInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

#[AsCommand(name: 'tax:scan', description: 'Mark overdue tax obligations and emit notifications')]
final class TaxScanCommand extends Command
{
    public function __construct(private readonly TaxCalendarServiceInterface $service)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('as-of', null, InputOption::VALUE_REQUIRED, 'Reference date (Y-m-d, default: today)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $value = $input->getOption('as-of');
        $asOf = $value !== null && $value !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value) : new DateTimeImmutable('today');
        if ($asOf === false) {
            $output->writeln('<error>Invalid --as-of date.</error>');

            return Command::FAILURE;
        }
        $count = $this->service->overdueDetection($asOf);
        $output->writeln(sprintf('Tax scan: %d overdue obligations.', $count));

        return Command::SUCCESS;
    }
}
