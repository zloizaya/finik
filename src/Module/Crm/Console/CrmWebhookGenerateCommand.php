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

use App\Module\Crm\Application\Service\CrmProviderRegistry;
use App\Module\Crm\Domain\Enum\CrmProvider;
use App\Module\Crm\Domain\Exception\CrmProviderNotFoundException;
use App\Module\Crm\Domain\Service\CrmSettingsServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Генерация/просмотр/удаление секрета webhook'а CRM
 * (`crm.webhook_secret.{provider}`, шифруется SecretBox).
 */
#[AsCommand(
    name: 'crm:webhook:generate',
    description: 'Generate, show or clear the CRM webhook secret for a provider',
)]
final class CrmWebhookGenerateCommand extends Command
{
    public function __construct(
        private readonly CrmProviderRegistry $providers,
        private readonly CrmSettingsServiceInterface $settings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('provider', InputArgument::REQUIRED, 'Код провайдера (amocrm|bitrix24)')
            ->addArgument('secret', InputArgument::OPTIONAL, 'Задать свой секрет (по умолчанию — сгенерировать)')
            ->addOption('show', null, InputOption::VALUE_NONE, 'Показать текущий секрет')
            ->addOption('clear', null, InputOption::VALUE_NONE, 'Удалить сохранённый секрет');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $code = (string) $input->getArgument('provider');

        try {
            $this->providers->get($code);
        } catch (CrmProviderNotFoundException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $provider = CrmProvider::from($code);

        if ($input->getOption('clear')) {
            $this->settings->setWebhookSecret($provider, null);
            $output->writeln('Секрет webhook CRM ' . $code . ' удалён.');

            return Command::SUCCESS;
        }

        if ($input->getOption('show')) {
            $secret = $this->settings->getWebhookSecret($provider);
            if ($secret === null) {
                $output->writeln('Секрет не задан.');

                return Command::SUCCESS;
            }

            $output->writeln('Секрет webhook CRM ' . $code . ': ' . $secret);
            $output->writeln('Адрес webhook: <адрес Finik>/crm/webhook/' . $code . '/' . $secret);

            return Command::SUCCESS;
        }

        $given = $input->getArgument('secret');
        if ($given !== null) {
            $secret = (string) $given;
            $this->settings->setWebhookSecret($provider, $secret);
        } else {
            $secret = $this->settings->generateWebhookSecret($provider);
        }

        $output->writeln('Секрет webhook CRM ' . $code . ': ' . $secret);
        $output->writeln('Адрес webhook: <адрес Finik>/crm/webhook/' . $code . '/' . $secret);

        return Command::SUCCESS;
    }
}
