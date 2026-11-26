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

namespace App\Module\Module\Console;

use App\Module\Module\Application\Service\ModuleDoctor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function count;
use function sprintf;

#[AsCommand(
    name: 'module:doctor',
    description: 'Check module registry, state and architecture boundaries',
)]
final class ModuleDoctorCommand extends Command
{
    public function __construct(
        private readonly ModuleDoctor $doctor,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('strict', null, InputOption::VALUE_NONE, 'Fail on warnings as well as errors');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $strict = (bool) $input->getOption('strict');
        $report = $this->doctor->diagnose();

        foreach ($report->issues as $issue) {
            $output->writeln(sprintf(
                '[%s] %s: %s',
                $issue->isError() ? 'ERROR' : 'WARN',
                $issue->code,
                $issue->message,
            ));
        }

        $errors = count($report->errors());
        $warnings = count($report->warnings());

        if ($errors === 0 && $warnings === 0) {
            $output->writeln('Modules are healthy.');
        } else {
            $output->writeln(sprintf('Summary: %d errors, %d warnings.', $errors, $warnings));
        }

        if ($report->hasErrors() || ($strict && $warnings > 0)) {
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
