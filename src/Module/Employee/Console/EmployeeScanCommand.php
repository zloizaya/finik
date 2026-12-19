<?php

declare(strict_types=1);

namespace App\Module\Employee\Console;

use App\Module\Employee\Domain\Service\EmployeeScanServiceInterface;
use DateTimeImmutable;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function ctype_digit;
use function sprintf;

#[AsCommand(
    name: 'employee:scan',
    description: 'Emit employee calendar events for notification rules',
)]
final class EmployeeScanCommand extends Command
{
    public function __construct(
        private readonly EmployeeScanServiceInterface $scanService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'days',
                null,
                InputOption::VALUE_REQUIRED,
                'Horizon in days (default: 30)',
            )
            ->addOption(
                'as-of',
                null,
                InputOption::VALUE_REQUIRED,
                'Reference date (Y-m-d, default: today)',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $asOf = new DateTimeImmutable('today');
        $asOfOption = $input->getOption('as-of');
        if ($asOfOption !== null && $asOfOption !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $asOfOption);
            if ($parsed === false || $parsed->format('Y-m-d') !== (string) $asOfOption) {
                $output->writeln('<error>Invalid --as-of date. Expected Y-m-d.</error>');

                return Command::FAILURE;
            }
            $asOf = $parsed;
        }

        $days = 30;
        $daysOption = $input->getOption('days');
        if ($daysOption !== null && $daysOption !== '') {
            $raw = (string) $daysOption;
            if (!ctype_digit($raw) || (int) $raw < 1 || (int) $raw > 365) {
                $output->writeln('<error>Invalid --days value. Expected 1..365.</error>');

                return Command::FAILURE;
            }
            $days = (int) $raw;
        }

        try {
            $count = $this->scanService->scan($asOf, $days);
        } catch (InvalidArgumentException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            'Employee scan as of %s: %d events emitted',
            $asOf->format('Y-m-d'),
            $count,
        ));

        return Command::SUCCESS;
    }
}
