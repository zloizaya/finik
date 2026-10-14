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

namespace App\Module\PaymentExecution\Console;

use App\Module\PaymentExecution\Domain\Service\BankWebhookSecretServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Генерация/просмотр/удаление секрета webhook'а банка
 * (`bank.webhook_secret.{provider}`, шифруется SecretBox).
 */
#[AsCommand(
    name: 'bank:webhook:secret',
    description: 'Generate, show or clear the bank webhook secret for a provider',
)]
final class BankWebhookSecretCommand extends Command
{
    public function __construct(
        private readonly BankWebhookSecretServiceInterface $secrets,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('provider', InputArgument::REQUIRED, 'Код провайдера (например modulbank)')
            ->addOption('show', null, InputOption::VALUE_NONE, 'Показать текущий секрет')
            ->addOption('clear', null, InputOption::VALUE_NONE, 'Удалить сохранённый секрет')
            ->addOption('secret', null, InputOption::VALUE_REQUIRED, 'Задать свой секрет (по умолчанию — сгенерировать)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $provider = (string) $input->getArgument('provider');

        if ($input->getOption('clear')) {
            $this->secrets->clear($provider);
            $output->writeln('Секрет webhook банка удалён.');

            return Command::SUCCESS;
        }

        if ($input->getOption('show')) {
            $secret = $this->secrets->reveal($provider);
            if ($secret === null) {
                $output->writeln('Секрет не задан.');

                return Command::SUCCESS;
            }

            $output->writeln('Секрет webhook банка ' . $provider . ': ' . $secret);
            $output->writeln('Адрес webhook: <адрес Finik>/bank/webhook/' . $provider . '/' . $secret);

            return Command::SUCCESS;
        }

        $given = $input->getOption('secret');
        $secret = $this->secrets->generate($provider, $given === null ? null : (string) $given);

        $output->writeln('Секрет webhook банка ' . $provider . ': ' . $secret);
        $output->writeln('Адрес webhook: <адрес Finik>/bank/webhook/' . $provider . '/' . $secret);

        return Command::SUCCESS;
    }
}
