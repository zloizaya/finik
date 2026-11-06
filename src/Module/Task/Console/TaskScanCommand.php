<?php

declare(strict_types=1);

namespace App\Module\Task\Console;

use App\Module\Task\Domain\Service\TaskControlServiceInterface;
use App\Shared\Event\BusinessEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

#[AsCommand(name: 'task:scan', description: 'Emit overdue and due-soon task events')]
final class TaskScanCommand extends Command
{
    public function __construct(
        private readonly TaskControlServiceInterface $controls,
        private readonly EventDispatcherInterface $events,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('as-of', null, InputOption::VALUE_REQUIRED, 'Reference date (Y-m-d)');
        $this->addOption('due-days', null, InputOption::VALUE_REQUIRED, 'Due-soon horizon in days (default: 3)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $asOf = $input->getOption('as-of');
        $asOf = $asOf !== null && $asOf !== '' ? (string) $asOf : null;
        $overdue = $this->controls->overdueReport($asOf);
        foreach ($overdue['items'] as $item) {
            $this->events->dispatch(new BusinessEvent('task.overdue', ['taskId' => $item['id'], 'title' => $item['title'], 'dueDate' => $item['dueDate']], 'task:' . (string) $item['id'] . ':overdue'));
        }
        $soon = $this->controls->dueSoon((int) ($input->getOption('due-days') ?: 3), $asOf);
        foreach ($soon['items'] as $item) {
            $this->events->dispatch(new BusinessEvent('task.due_soon', ['taskId' => $item['id'], 'title' => $item['title'], 'dueDate' => $item['dueDate']], 'task:' . (string) $item['id'] . ':due_soon'));
        }
        $output->writeln(sprintf('Task scan: %d overdue, %d due soon.', $overdue['total'], $soon['total']));

        return Command::SUCCESS;
    }
}
