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

namespace App\Module\Job\Console;

use App\Module\Job\Domain\Enum\JobStatus;
use App\Module\Job\Domain\Exception\JobNotFoundException;
use App\Module\Job\Domain\Service\JobServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function is_numeric;
use function sprintf;

/**
 * Выполнить конкретную задачу очереди немедленно: `php ./yii queue:run <id>`.
 *
 * Работает и для retry-сценария (задача снова в pending), но не для
 * завершённых (done/failed) — они игнорируются.
 */
#[AsCommand(
    name: 'queue:run',
    description: 'Run a single queued job by id',
)]
final class QueueRunCommand extends Command
{
    public function __construct(
        private readonly JobServiceInterface $jobService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Job id');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rawId = $input->getArgument('id');

        if (!is_numeric($rawId) || (int) $rawId < 1) {
            $output->writeln('<error>Invalid job id.</error>');
            return Command::FAILURE;
        }

        try {
            $job = $this->jobService->run((int) $rawId);
        } catch (JobNotFoundException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');
            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            'Job %d (%s): status=%s attempts=%d',
            $job->getId() ?? 0,
            $job->getType()->value,
            $job->getStatus()->value,
            $job->getAttempts(),
        ));

        if ($job->getStatus() === JobStatus::Done) {
            return Command::SUCCESS;
        }

        $output->writeln('<comment>' . ($job->getError() ?? 'Job failed.') . '</comment>');

        return Command::FAILURE;
    }
}
