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

namespace App\Module\Crm\Console;

use App\Module\Crm\Application\Service\AmoImportVerificationService;
use App\Module\Crm\Domain\Exception\AmoConnectionException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'crm:amocrm:verify',
    description: 'Сверить сырой архив amoCRM с перенесёнными сущностями Finik',
)]
final class AmoVerifyCommand extends Command
{
    public function __construct(private readonly AmoImportVerificationService $verifier)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('fail-on-gap', null, InputOption::VALUE_NONE, 'Вернуть ошибку при расхождениях');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $rows = $this->verifier->verify();
        } catch (AmoConnectionException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $table = new Table($output);
        $table->setHeaders(['Сущность', 'Сырых', 'Перенесено', 'Не хватает', 'Статус']);
        $gap = false;
        foreach ($rows as $row) {
            $status = match ($row['status']) {
                'ok' => '<info>ok</info>',
                'gap' => '<error>gap</error>',
                'archive' => '<comment>archive</comment>',
                default => 'reference',
            };
            if ($row['status'] === 'gap') {
                $gap = true;
            }
            $table->addRow([
                $row['label'] . ' (' . $row['entity'] . ')',
                (string) $row['raw'],
                $row['loaded'] === null ? '—' : (string) $row['loaded'],
                $row['missing'] === null ? '—' : (string) $row['missing'],
                $status,
            ]);
        }
        $table->render();

        if ($gap && $input->getOption('fail-on-gap')) {
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
