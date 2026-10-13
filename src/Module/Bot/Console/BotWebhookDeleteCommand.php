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

namespace App\Module\Bot\Console;

use App\Module\Bot\Application\Service\BotProviderRegistry;
use App\Module\Bot\Domain\Exception\BotProviderNotSupportedException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Снятие webhook'а мессенджера и выключение бота.
 */
#[AsCommand(
    name: 'bot:webhook:delete',
    description: 'Remove bot webhook for Telegram/MAX and disable the bot',
)]
final class BotWebhookDeleteCommand extends Command
{
    public function __construct(
        private BotProviderRegistry $providers,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('provider', InputArgument::REQUIRED, 'telegram или max');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $providerCode = (string) $input->getArgument('provider');
        if (!$this->providers->has($providerCode)) {
            $output->writeln(BotProviderNotSupportedException::forCode($providerCode)->getMessage());

            return Command::FAILURE;
        }

        try {
            $this->providers->get($providerCode)->deleteWebhook();
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln('Webhook удалён.');

        return Command::SUCCESS;
    }
}