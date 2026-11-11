<?php

declare(strict_types=1);

namespace App\Module\Deal\Console;

use App\Module\Deal\Domain\Service\DealAutomationServiceInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Ежедневный авто-провал сделок с просроченными счетами (cron).
 *
 * Порог просрочки берётся из `crm.auto_lose_overdue_days`; feature flag
 * `crm.auto_close.enabled` полностью выключает запись, оставляя preview
 * доступным в API.
 */
#[AsCommand(
    name: 'deal:automation-scan',
    description: 'Move open deals with overdue invoices to the auto-lost stage',
)]
final class DealAutomationScanCommand extends Command
{
    public function __construct(
        private readonly DealAutomationServiceInterface $automation,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'as-of',
            null,
            InputOption::VALUE_REQUIRED,
            'Reference date (Y-m-d, default: today)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $asOf = new DateTimeImmutable();
        $asOfOption = $input->getOption('as-of');

        if ($asOfOption !== null && $asOfOption !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $asOfOption);

            if ($parsed === false) {
                $output->writeln('<error>Invalid --as-of date. Expected Y-m-d.</error>');

                return Command::FAILURE;
            }

            $asOf = $parsed;
        }

        $moved = $this->automation->scanOverdueInvoices($asOf);

        $output->writeln(sprintf(
            'Deals moved to auto-lost as of %s: %d',
            $asOf->format('Y-m-d'),
            $moved,
        ));

        return Command::SUCCESS;
    }
}
