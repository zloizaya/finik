<?php

declare(strict_types=1);

namespace App\Module\Accounting\Console;

use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Module\Accounting\Domain\Service\PostingServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function sprintf;

/**
 * Повторная обработка `failed`-проводок (обычно после открытия периода).
 *
 * Каждая запись переводится из `failed` в `draft` и проводится заново.
 * Ошибки не прерывают цикл: команда печатает проблемные id и возвращает
 * failure, чтобы cron-запуск был заметен.
 */
#[AsCommand(
    name: 'accounting:retry-failed',
    description: 'Retry failed accounting entries (e.g. after opening a closed period)',
)]
final class AccountingRetryCommand extends Command
{
    public function __construct(
        private readonly AccountingEntryRepositoryInterface $entries,
        private readonly PostingServiceInterface $postingService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'id',
            null,
            InputOption::VALUE_REQUIRED,
            'Retry a single accounting entry id',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $singleId = $input->getOption('id');
        if ($singleId !== null && $singleId !== '') {
            $entryId = (int) $singleId;
            if ($entryId < 1) {
                $output->writeln('<error>Invalid --id value. Expected a positive integer.</error>');

                return Command::FAILURE;
            }

            try {
                $entry = $this->postingService->post($entryId);
                $output->writeln(sprintf(
                    'Accounting entry %d posted (%s).',
                    $entryId,
                    $entry->getStatus()->value,
                ));

                return Command::SUCCESS;
            } catch (Throwable $exception) {
                $output->writeln(sprintf(
                    '<error>Accounting entry %d failed: %s</error>',
                    $entryId,
                    $exception->getMessage(),
                ));

                return Command::FAILURE;
            }
        }

        $posted = 0;
        $failed = 0;

        foreach ($this->entries->findFailed() as $entry) {
            $entryId = $entry->getId();
            if ($entryId === null) {
                continue;
            }

            try {
                $this->postingService->post($entryId);
                $posted++;
            } catch (Throwable $exception) {
                $failed++;
                $output->writeln(sprintf(
                    '<error>Accounting entry %d failed: %s</error>',
                    $entryId,
                    $exception->getMessage(),
                ));
            }
        }

        $output->writeln(sprintf(
            'Retried failed accounting entries: posted=%d failed=%d',
            $posted,
            $failed,
        ));

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
