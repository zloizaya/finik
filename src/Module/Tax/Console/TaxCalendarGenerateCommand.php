<?php

declare(strict_types=1);

namespace App\Module\Tax\Console;

use App\Module\Tax\Domain\Service\TaxCalendarServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function date;
use function sprintf;

#[AsCommand(name: 'tax:calendar:generate', description: 'Generate tax calendar obligations for a year')]
final class TaxCalendarGenerateCommand extends Command
{
    public function __construct(private readonly TaxCalendarServiceInterface $service)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('year', null, InputOption::VALUE_REQUIRED, 'Year (default: current)');
        $this->addOption('profile', null, InputOption::VALUE_REQUIRED, 'Tax profile id');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $year = (int) ($input->getOption('year') ?: date('Y'));
        $profile = $input->getOption('profile');
        $result = $this->service->generateForYear($year, $profile !== null && $profile !== '' ? (int) $profile : null);
        $output->writeln(sprintf('Tax calendar %d: created %d, skipped %d.', $year, $result['created'], $result['skipped']));

        return Command::SUCCESS;
    }
}
